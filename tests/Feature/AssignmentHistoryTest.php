<?php

use Statamic\Facades\User;
use TakepartMedia\Workflows\Workflow\DefinitionLoader;
use TakepartMedia\Workflows\Workflow\WorkflowAssigneeStore;
use TakepartMedia\Workflows\Workflow\WorkflowEventStore;
use TakepartMedia\Workflows\Workflow\WorkflowStateStore;
use TakepartMedia\Workflows\Workflow\WorkflowTransitioner;

/*
 * Every change of the responsible people is kept in the event log, so the
 * History can say who was assigned when — workflow_assignees only holds now.
 */

function assignmentEvents(string $subjectId, string $workflow = 'simple')
{
    return app(WorkflowEventStore::class)->forSubject($subjectId, $workflow)
        ->where('type', WorkflowEventStore::ASSIGNEES_CHANGED)
        ->values();
}

beforeEach(function () {
    $this->assignees = app(WorkflowAssigneeStore::class);
});

it('logs who was added and removed', function () {
    $this->assignees->set('post-1', 'simple', ['a', 'b']);
    $this->assignees->set('post-1', 'simple', ['b', 'c']);

    $events = assignmentEvents('post-1');

    expect($events)->toHaveCount(2)
        ->and($events[0]->data_snapshot)->toBe(['added' => ['a', 'b'], 'removed' => [], 'assignees' => ['a', 'b']])
        ->and($events[1]->data_snapshot)->toBe(['added' => ['c'], 'removed' => ['a'], 'assignees' => ['b', 'c']]);
});

it('logs nothing when the set stays the same', function () {
    $this->assignees->set('post-1', 'simple', ['a']);
    $this->assignees->set('post-1', 'simple', ['a']);

    expect(assignmentEvents('post-1'))->toHaveCount(1);
});

it('records the acting user', function () {
    $actor = tap(User::make()->id('actor')->email('actor@example.com'))->save();
    $this->actingAs($actor);

    $this->assignees->set('post-1', 'simple', ['a']);

    expect(assignmentEvents('post-1')->first()->user_id)->toBe('actor');
});

it('is not used as an entry snapshot', function () {
    app(WorkflowEventStore::class)->log('post-1', 'simple', 'created', ['snapshot' => ['title' => 'Hello']]);
    $this->assignees->set('post-1', 'simple', ['a']);

    expect(app(WorkflowEventStore::class)->latestSnapshot('post-1', 'simple'))->toBe(['title' => 'Hello']);
});

it('logs the hand-over of a transition', function () {
    $this->makeCollection('pages');
    $this->writeWorkflow('simple', $this->minimalWorkflow());
    $entry = $this->makeEntry('pages', ['title' => 'Post']);
    app(WorkflowStateStore::class)->set($entry->id(), 'simple', 'draft');
    tap(User::make()->id('picked')->email('picked@example.com'))->save();

    $raw = app(DefinitionLoader::class)->raw('simple');
    app(WorkflowTransitioner::class)->apply($entry, 'simple', 'submit', $raw, null, ['picked']);

    expect(assignmentEvents($entry->id())->last()->data_snapshot['added'])->toBe(['picked']);
});
