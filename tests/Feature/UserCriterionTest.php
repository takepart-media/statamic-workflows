<?php

use Statamic\Facades\User;
use Statamic\Facades\UserGroup;
use TakepartMedia\Workflows\Workflow\AssignmentCandidates;
use TakepartMedia\Workflows\Workflow\AssignmentCriteria;
use TakepartMedia\Workflows\Workflow\DefinitionLoader;
use TakepartMedia\Workflows\Workflow\DefinitionValidationException;
use TakepartMedia\Workflows\Workflow\WorkflowAssigneeStore;
use TakepartMedia\Workflows\Workflow\WorkflowDefinitionWriter;
use TakepartMedia\Workflows\Workflow\WorkflowStateStore;

/*
 * The built-in `user` criterion: a user_assignment (and an SLA `by: criteria`
 * block) can name single people by id.
 */

function criterionUser(string $id, array $groups = [], bool $super = false)
{
    $user = User::make()->id($id)->email("{$id}@example.com")->set('name', ucfirst($id));

    if ($super) {
        $user->makeSuper();
    }

    foreach ($groups as $group) {
        $user->addToGroup($group);
    }

    $user->save();

    return User::find($id);
}

function userCriteriaWorkflow(array $base, array $criteria, string $mode = 'manual', string $match = 'all'): array
{
    return array_replace_recursive($base, [
        'transitions' => ['submit' => ['metadata' => ['actions' => [[
            'type' => 'user_assignment',
            'mode' => $mode,
            'match' => $match,
            'criteria' => $criteria,
        ]]]]],
    ]);
}

function userIs(string $id, string $operator = 'is'): array
{
    return ['field' => 'user', 'operator' => $operator, 'value' => $id];
}

beforeEach(function () {
    config()->set('statamic.users.repositories.file.paths.groups', $this->tempPath('users/groups.yaml'));
    config()->set('workflows.mail_delivery', 'sync');
    AssignmentCriteria::flush();

    UserGroup::make()->handle('desk')->title('Desk')->save();

    $this->makeCollection('pages');
    $this->entry = $this->makeEntry('pages', ['title' => 'Post']);

    $this->actor = criterionUser('actor', super: true);
    $this->anna = criterionUser('anna', ['desk']);
    $this->ben = criterionUser('ben', ['desk']);
    $this->carl = criterionUser('carl');
});

it('ships `user` as a built-in criterion that narrows people', function () {
    $definition = AssignmentCriteria::find('user');

    expect($definition)->not->toBeNull()
        ->and(AssignmentCriteria::narrowsUsers($definition))->toBeTrue()
        ->and(AssignmentCriteria::isStrict($definition))->toBeTrue()
        ->and(AssignmentCriteria::operatorsFor($definition))->toBe(['is', 'is_not'])
        ->and(collect(AssignmentCriteria::options($definition))->pluck('value')->all())
        ->toContain('actor', 'anna', 'ben', 'carl');
});

it('matches a user by id with is and is_not', function () {
    expect(AssignmentCriteria::matches($this->anna, $this->entry, userIs('anna')))->toBeTrue()
        ->and(AssignmentCriteria::matches($this->ben, $this->entry, userIs('anna')))->toBeFalse()
        ->and(AssignmentCriteria::matches($this->anna, $this->entry, userIs('anna', 'is_not')))->toBeFalse()
        ->and(AssignmentCriteria::matches($this->ben, $this->entry, userIs('anna', 'is_not')))->toBeTrue()
        // No value narrows to nobody, under either operator.
        ->and(AssignmentCriteria::matches($this->anna, $this->entry, ['field' => 'user', 'operator' => 'is_not', 'value' => null]))->toBeFalse();
});

it('resolves candidates from several users under `any`', function () {
    $action = ['mode' => 'manual', 'match' => 'any', 'criteria' => [userIs('anna'), userIs('carl')]];

    expect(app(AssignmentCandidates::class)->ids($action, $this->entry))->toBe(['anna', 'carl']);
});

it('combines a user with a group under `all`', function () {
    $except = ['mode' => 'automatic', 'match' => 'all', 'criteria' => [
        ['field' => 'group', 'operator' => 'is', 'value' => 'desk'],
        userIs('ben', 'is_not'),
    ]];
    $either = ['mode' => 'manual', 'match' => 'all', 'criteria' => [
        ['field' => 'group', 'operator' => 'is', 'value' => 'desk'],
        ['match' => 'any', 'criteria' => [userIs('ben'), userIs('carl')]],
    ]];

    expect(app(AssignmentCandidates::class)->ids($except, $this->entry))->toBe(['anna'])
        ->and(app(AssignmentCandidates::class)->ids($either, $this->entry))->toBe(['ben']);
});

it('assigns the named user automatically on a transition', function () {
    $this->writeWorkflow('simple', userCriteriaWorkflow($this->minimalWorkflow(), [userIs('anna')], 'automatic'));
    app(WorkflowStateStore::class)->set($this->entry->id(), 'simple', 'draft');

    $url = cp_route('workflows.api.apply', ['id' => $this->entry->id(), 'name' => 'submit']).'?workflow=simple';
    $this->actingAs($this->actor)->postJson($url)->assertOk();

    expect(app(WorkflowAssigneeStore::class)->idsFor($this->entry->id(), 'simple'))->toBe(['anna']);
});

it('accepts only the named users in a manual pick', function () {
    $this->writeWorkflow('simple', userCriteriaWorkflow($this->minimalWorkflow(), [userIs('anna'), userIs('carl')], 'manual', 'any'));
    app(WorkflowStateStore::class)->set($this->entry->id(), 'simple', 'draft');

    $url = cp_route('workflows.api.apply', ['id' => $this->entry->id(), 'name' => 'submit']).'?workflow=simple';

    $this->actingAs($this->actor)->postJson($url, ['assignees' => ['ben']])->assertStatus(422);
    $this->actingAs($this->actor)->postJson($url, ['assignees' => ['carl']])->assertOk();

    expect(app(WorkflowAssigneeStore::class)->idsFor($this->entry->id(), 'simple'))->toBe(['carl']);
});

it('saves user criteria through the writer', function () {
    $this->writeWorkflow('simple', $this->minimalWorkflow());
    $raw = userCriteriaWorkflow(app(DefinitionLoader::class)->raw('simple'), [
        userIs('anna'),
        ['match' => 'any', 'criteria' => [userIs('ben'), userIs('carl', 'is_not')]],
    ], 'automatic');
    $raw['metadata']['sla'] = [
        'needs_update_days' => 30,
        'needs_update_place' => 'draft',
        'needs_update_assign' => ['by' => 'criteria', 'match' => 'all', 'criteria' => [userIs('anna')]],
    ];

    app(WorkflowDefinitionWriter::class)->save('simple', $raw);

    $saved = app(DefinitionLoader::class)->raw('simple');
    expect($saved['transitions']['submit']['metadata']['actions'][0]['criteria'][0])->toBe(userIs('anna'))
        ->and($saved['metadata']['sla']['needs_update_assign']['criteria'][0])->toBe(userIs('anna'));
});

it('refuses an unknown or empty user in the writer', function (array $criteria, string $code) {
    $this->writeWorkflow('simple', $this->minimalWorkflow());
    $raw = userCriteriaWorkflow(app(DefinitionLoader::class)->raw('simple'), $criteria);

    try {
        app(WorkflowDefinitionWriter::class)->save('simple', $raw);
        $this->fail('expected the writer to refuse the definition');
    } catch (DefinitionValidationException $e) {
        expect($e->getMessage())->toBe((string) __("workflows::messages.writer_{$code}", match ($code) {
            'assignment_criterion_user_unknown' => ['handle' => 'submit', 'criterion' => 'user', 'user' => 'ghost'],
            default => ['handle' => 'submit', 'criterion' => 'user'],
        }));
    }
})->with([
    'unknown id' => [[userIs('ghost')], 'assignment_criterion_user_unknown'],
    'unknown id, is_not' => [[userIs('ghost', 'is_not')], 'assignment_criterion_user_unknown'],
    'unknown id in a group' => [[['match' => 'any', 'criteria' => [userIs('anna'), userIs('ghost')]]], 'assignment_criterion_user_unknown'],
    'empty value' => [[['field' => 'user', 'operator' => 'is', 'value' => '']], 'assignment_criterion_no_value'],
    'no value' => [[['field' => 'user', 'operator' => 'is']], 'assignment_criterion_no_value'],
]);

it('refuses an unknown user in an SLA criteria block', function () {
    $this->writeWorkflow('simple', $this->minimalWorkflow());
    $raw = app(DefinitionLoader::class)->raw('simple');
    $raw['metadata']['sla'] = [
        'needs_update_days' => 30,
        'needs_update_place' => 'draft',
        'needs_update_assign' => ['by' => 'criteria', 'criteria' => [userIs('ghost')]],
    ];

    expect(fn () => app(WorkflowDefinitionWriter::class)->save('simple', $raw))
        ->toThrow(DefinitionValidationException::class);
});

it('leaves a project criterion overriding `user` tolerant', function () {
    config()->set('workflows.assignment_criteria', [
        'user' => ['label' => 'Person', 'user_field' => AssignmentCriteria::USER_ID],
    ]);
    AssignmentCriteria::flush();

    expect(AssignmentCriteria::isStrict(AssignmentCriteria::find('user')))->toBeFalse();
});
