<?php

use Statamic\Facades\User;
use TakepartMedia\Workflows\Mail\MailTypes;
use TakepartMedia\Workflows\Support\Modules;
use TakepartMedia\Workflows\Workflow\DefinitionLoader;
use TakepartMedia\Workflows\Workflow\DefinitionValidationException;
use TakepartMedia\Workflows\Workflow\PlaceActions;
use TakepartMedia\Workflows\Workflow\TransitionActions;
use TakepartMedia\Workflows\Workflow\WorkflowDefinitionWriter;
use TakepartMedia\Workflows\Workflow\WorkflowInstaller;

/*
 * Optional modules (config/workflows.php → modules): a slim setup switches off
 * localization and plain language; everything of theirs disappears, the core
 * stays.
 */

beforeEach(function () {
    $this->makeCollection('pages', ['body' => ['type' => 'textarea']]);
    $this->writeWorkflow('simple', $this->minimalWorkflow());
    $this->writeWorkflow('localize', $this->minimalWorkflow('localize', ['metadata' => ['detail' => 'translation']]));
    $this->writeWorkflow('plain', $this->minimalWorkflow('plain', ['metadata' => ['detail' => 'translation', 'plain_language_site' => 'default']]));
});

function setModules(array $modules): void
{
    config()->set('workflows.modules', $modules);
    DefinitionLoader::flush();
}

it('keeps everything with the default config', function () {
    expect(Modules::localization())->toBeTrue()
        ->and(Modules::plainLanguage())->toBeTrue()
        ->and(app(DefinitionLoader::class)->all())->toEqual(['localize', 'plain', 'simple'])
        ->and(TransitionActions::types())->toBe(TransitionActions::TYPES)
        ->and(PlaceActions::types())->toBe(PlaceActions::TYPES)
        ->and(MailTypes::exists(MailTypes::PLAIN_LANGUAGE_READY))->toBeTrue();
});

it('drops the workflows, types and mail of a switched-off module', function () {
    setModules(['localization' => false, 'plain_language' => true]);
    $loader = app(DefinitionLoader::class);

    // Plain language needs localization, so it goes too.
    expect(Modules::plainLanguage())->toBeFalse()
        ->and($loader->all())->toBe(['simple'])
        ->and($loader->allIncludingInactive())->toEqual(['localize', 'plain', 'simple'])
        ->and($loader->blockedByModule('localize'))->toBe(Modules::LOCALIZATION)
        ->and($loader->blockedByModule('plain'))->toBe(Modules::PLAIN_LANGUAGE)
        ->and($loader->blockedByModule('simple'))->toBeNull()
        ->and(TransitionActions::types())->not->toContain(TransitionActions::START_LOCALIZATION, TransitionActions::PLAIN_LANGUAGE_RESUBMIT)
        ->and(PlaceActions::types())->not->toContain(PlaceActions::PENDING_REWRITE_SPINNER)
        ->and(MailTypes::exists(MailTypes::PLAIN_LANGUAGE_READY))->toBeFalse()
        // Still reserved: a project action may not take the handle.
        ->and(TransitionActions::TYPES)->toContain(TransitionActions::START_LOCALIZATION);
});

it('switches plain language off on its own', function () {
    setModules(['localization' => true, 'plain_language' => false]);

    expect(app(DefinitionLoader::class)->all())->toEqual(['localize', 'simple'])
        ->and(TransitionActions::types())->toContain(TransitionActions::START_LOCALIZATION)
        ->and(TransitionActions::types())->not->toContain(TransitionActions::PLAIN_LANGUAGE_RESUBMIT);
});

it('refuses to save a definition of a switched-off module', function () {
    setModules(['localization' => false]);
    $raw = $this->minimalWorkflow('localize', ['metadata' => ['detail' => 'translation']]);

    expect(fn () => app(WorkflowDefinitionWriter::class)->save('localize', $raw))
        ->toThrow(DefinitionValidationException::class);

    // The core workflow saves as before.
    app(WorkflowDefinitionWriter::class)->save('simple', $this->minimalWorkflow());
});

it('hides the module examples from the create modal', function () {
    $all = app(WorkflowInstaller::class)->availableTypes();
    setModules(['localization' => false]);
    $slim = app(WorkflowInstaller::class)->availableTypes();

    expect($all)->toContain('translation', 'plainlanguage')
        ->and($slim)->not->toContain('translation')
        ->and($slim)->not->toContain('plainlanguage')
        ->and($slim)->not->toBeEmpty();
});

it('answers the module routes with 404 and refuses to activate a blocked workflow', function () {
    setModules(['localization' => false]);
    $admin = User::make()->email('admin@example.com')->makeSuper();
    $admin->save();
    $entry = $this->makeEntry('pages', ['title' => 'Hello']);

    $this->actingAs($admin)
        ->postJson(cp_route('workflows.api.transfer', ['id' => $entry->id(), 'workflow' => 'simple']), ['site' => 'default'])
        ->assertNotFound();
    $this->actingAs($admin)
        ->postJson(cp_route('workflows.api.stats.retry'))
        ->assertNotFound();

    $this->actingAs($admin)
        ->postJson(cp_route('workflows.settings.active', ['workflow' => 'localize']), ['active' => true])
        ->assertStatus(422)
        ->assertJsonValidationErrors('active');
});
