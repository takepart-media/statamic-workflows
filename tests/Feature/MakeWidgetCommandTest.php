<?php

use Illuminate\Support\Facades\File;
use Statamic\Facades\User;
use TakepartMedia\Workflows\Workflow\WorkflowAssigneeStore;

/*
 * workflows:make-widget and the base class it extends; make-view --type=queue.
 */

beforeEach(function () {
    $this->root = $this->tempPath('widget-project');
    File::deleteDirectory($this->root);
    File::ensureDirectoryExists($this->root.'/resources/js');
    File::put($this->root.'/resources/js/cp.js', '');
});

it('writes a widget whose rows are the current user\'s posts', function () {
    $this->artisan('workflows:make-widget', ['name' => 'press_queue', '--label' => 'Presse', '--root' => $this->root])
        ->expectsOutputToContain("['type' => 'press_queue', 'width' => 50],")
        ->assertSuccessful();

    expect(File::get($this->root.'/resources/js/cp.js'))->toContain("Statamic.component('press-queue-widget', PressQueueWidget)")
        ->and(File::get($this->root.'/resources/js/workflows/PressQueueWidget.vue'))->toContain('useClientPagination');

    require_once $this->root.'/app/Widgets/PressQueueWidget.php';

    $this->makeCollection('pages', ['body' => ['type' => 'textarea']]);
    $this->writeWorkflow('simple', $this->minimalWorkflow());
    $entry = $this->makeEntry('pages', ['title' => 'Mine']);
    $user = User::make()->email('me@example.com')->makeSuper();
    $user->save();
    app(WorkflowAssigneeStore::class)->set($entry->id(), 'simple', [(string) $user->id()]);
    $this->actingAs($user);

    $component = (new App\Widgets\PressQueueWidget)->component();

    expect($component['name'])->toBe('press-queue-widget')
        ->and($component['props']['title'])->toBe('Presse')
        ->and(collect($component['props']['rows'])->pluck('title')->all())->toBe(['Mine']);
});

it('writes a listing page view with --type=queue', function () {
    File::ensureDirectoryExists($this->root.'/config');
    File::put($this->root.'/config/workflows.php', "<?php\n\nreturn [\n    'views' => [\n    ],\n];\n");

    $this->artisan('workflows:make-view', ['name' => 'press', '--type' => 'queue', '--root' => $this->root])->assertSuccessful();

    expect(File::get($this->root.'/app/Workflows/Views/PressListView.php'))->toContain('implements QueueView')
        ->and(File::get($this->root.'/resources/js/workflows/PressWorkflowListView.vue'))->toContain('pages.Queue')
        ->and((require $this->root.'/config/workflows.php')['views']['press']['type'])->toBe('queue');

    $this->artisan('workflows:make-view', ['name' => 'x', '--type' => 'other', '--root' => $this->root])->assertExitCode(2);
});

it('drops a trailing _widget, which Statamic cuts off the handle anyway', function () {
    $this->artisan('workflows:make-widget', ['name' => 'team_widget', '--root' => $this->root])
        ->expectsOutputToContain("['type' => 'team', 'width' => 50],")
        ->assertSuccessful();

    expect(File::exists($this->root.'/app/Widgets/TeamWidget.php'))->toBeTrue()
        ->and(File::get($this->root.'/app/Widgets/TeamWidget.php'))->toContain("protected static \$handle = 'team';");
});
