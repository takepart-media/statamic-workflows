<?php

use Statamic\Facades\Role;
use Statamic\Facades\User;
use TakepartMedia\Workflows\Workflow\WorkflowWatch;
use TakepartMedia\Workflows\Workflow\WorkflowWatchStore;

/*
 * "Clear watchlists" in Settings > Workflows and `workflows:clear-watches`:
 * every user's watches go, in one workflow or in all of them. Super admins only.
 */

function watchesUser(string $name, bool $super = false)
{
    $user = User::make()->email(str($name)->slug().'@example.com')->set('name', $name);
    $super ? $user->makeSuper() : $user->assignRole('editor');
    $user->save();

    return User::find($user->id());
}

beforeEach(function () {
    config()->set('statamic.users.repositories.file.paths.roles', $this->tempPath('users/roles.yaml'));
    Role::make('editor')->title('Editor')->permissions(['access cp'])->save();

    $this->writeWorkflow('simple', $this->minimalWorkflow('simple'));
    $this->writeWorkflow('other', $this->minimalWorkflow('other'));

    $this->admin = watchesUser('Ada Admin', super: true);
    $this->editor = watchesUser('Eddie Editor');

    $this->watches = app(WorkflowWatchStore::class);
    $this->watches->watch('a', 'post-1', 'simple');
    $this->watches->watch('b', 'post-2', 'simple');
    $this->watches->watch('a', 'post-1', 'other');
    // Left behind by a workflow whose YAML is gone.
    $this->watches->watch('c', 'post-3', 'deleted');
});

it('refuses both endpoints to anyone but super admins', function () {
    $this->actingAs($this->editor)
        ->deleteJson(cp_route('workflows.settings.watches.clear', ['workflow' => 'simple']))
        ->assertForbidden();
    $this->actingAs($this->editor)
        ->deleteJson(cp_route('workflows.settings.watches.clear-all'))
        ->assertForbidden();

    expect(WorkflowWatch::query()->count())->toBe(4);
});

it('clears every user\'s watches in one workflow only', function () {
    $this->actingAs($this->admin)
        ->deleteJson(cp_route('workflows.settings.watches.clear', ['workflow' => 'simple']))
        ->assertOk()
        ->assertJsonPath('data.workflow', 'simple')
        ->assertJsonPath('data.deleted', 2);

    expect($this->watches->countsByWorkflow())->toBe(['deleted' => 1, 'other' => 1])
        ->and($this->watches->userIdsFor('post-1', 'simple'))->toBe([]);
});

it('404s for a workflow that does not exist', function () {
    $this->actingAs($this->admin)
        ->deleteJson(cp_route('workflows.settings.watches.clear', ['workflow' => 'nope']))
        ->assertNotFound();
});

it('clears every watch in every workflow, deleted workflows included', function () {
    $this->actingAs($this->admin)
        ->deleteJson(cp_route('workflows.settings.watches.clear-all'))
        ->assertOk()
        ->assertJsonPath('data.deleted', 4);

    expect(WorkflowWatch::query()->count())->toBe(0);
});

it('hands the settings index the counts behind both actions', function () {
    $page = $this->actingAs($this->admin)
        ->get(cp_route('workflows.settings.index'))
        ->assertOk()
        ->viewData('page');

    $rows = collect($page['props']['workflows'])->keyBy('handle');

    expect($page['props']['watches']['count'])->toBe(4)
        ->and($rows['simple']['watch_count'])->toBe(2)
        ->and($rows['other']['watch_count'])->toBe(1);
});

it('clears from the command, per workflow or everything', function () {
    $this->artisan('workflows:clear-watches', ['--workflow' => 'other', '--force' => true])
        ->expectsOutputToContain('Removed 1 watches')
        ->assertSuccessful();

    expect(WorkflowWatch::query()->count())->toBe(3);

    $this->artisan('workflows:clear-watches')
        ->expectsConfirmation('Remove 3 watches of all users in all workflows? This cannot be undone.', 'yes')
        ->assertSuccessful();

    expect(WorkflowWatch::query()->count())->toBe(0);
});

it('changes nothing when the command is not confirmed', function () {
    $this->artisan('workflows:clear-watches')
        ->expectsConfirmation('Remove 4 watches of all users in all workflows? This cannot be undone.', 'no')
        ->assertSuccessful();

    expect(WorkflowWatch::query()->count())->toBe(4);
});
