<?php

use TakepartMedia\Workflows\Contracts\WorkflowAction;
use TakepartMedia\Workflows\Mail\MailTypes;
use TakepartMedia\Workflows\Modules\Module;
use TakepartMedia\Workflows\Support\Modules;
use TakepartMedia\Workflows\Workflow\ActionContext;
use TakepartMedia\Workflows\Workflow\CustomActions;
use TakepartMedia\Workflows\Workflow\DefinitionValidationException;
use TakepartMedia\Workflows\Workflow\Views\InstanceViews;
use TakepartMedia\Workflows\Workflow\WorkflowDefinitionWriter;

/*
 * A project's own module (Contracts\WorkflowModule): its actions, mail types,
 * views, editor section and checks join the addon's.
 */

class PressHandler implements WorkflowAction
{
    public function handle(ActionContext $context): void {}
}

class PressTestModule extends Module
{
    public static bool $booted = false;

    public function boot(): void
    {
        self::$booted = true;
    }

    public function actions(): array
    {
        return ['press_release' => ['label' => 'Pressemitteilung', 'scope' => 'transition', 'handler' => PressHandler::class]];
    }

    public function mailTypes(): array
    {
        return ['press_sent' => ['label' => 'Pressemitteilung verschickt']];
    }

    public function views(): array
    {
        return ['press' => ['label' => 'Presse', 'component' => 'PressWorkflowView']];
    }

    public function metadataKeys(): array
    {
        return ['press_channel'];
    }

    public function editorSection(): ?array
    {
        return ['component' => 'PressSettings', 'icon' => 'megaphone'];
    }

    public function validate(array $definition): array
    {
        $channel = $definition['metadata']['press_channel'] ?? null;

        return $channel !== null && ! in_array($channel, ['mail', 'wire'], true)
            ? ['metadata.press_channel' => 'Unknown channel.']
            : [];
    }
}

beforeEach(function () {
    config()->set('workflows.modules', ['localization' => true, 'plain_language' => true, 'press' => PressTestModule::class]);
    Modules::flush();
    InstanceViews::flush();
    $this->makeCollection('pages', ['body' => ['type' => 'textarea']]);
    $this->writeWorkflow('simple', $this->minimalWorkflow());
});

it('finds the module and merges what it declares', function () {
    expect(array_keys(Modules::custom()))->toBe(['press'])
        ->and(CustomActions::find('press_release'))->not->toBeNull()
        ->and(MailTypes::exists('press_sent'))->toBeTrue()
        ->and(InstanceViews::find('press')['component'])->toBe('PressWorkflowView')
        ->and(Modules::editorSections())->toBe([[
            'handle' => 'press', 'label' => 'Press Test', 'component' => 'PressSettings', 'icon' => 'megaphone', 'keys' => ['press_channel'],
        ]]);
});

it('lets the project config win on a handle both declare', function () {
    config()->set('workflows.actions', ['press_release' => ['label' => 'From config', 'scope' => 'transition', 'handler' => PressHandler::class]]);

    expect(CustomActions::find('press_release')['label'])->toBe('From config');
});

it('runs the module checks on save', function () {
    $writer = app(WorkflowDefinitionWriter::class);

    try {
        $writer->save('simple', $this->minimalWorkflow('simple', ['metadata' => ['press_channel' => 'fax']]));
        $this->fail('expected a validation error');
    } catch (DefinitionValidationException $e) {
        expect($e->path)->toBe('metadata.press_channel')
            ->and($e->errorCode)->toBe('module_press')
            ->and($e->getMessage())->toBe('Unknown channel.');
    }

    $writer->save('simple', $this->minimalWorkflow('simple', ['metadata' => ['press_channel' => 'wire']]));
    expect(app(TakepartMedia\Workflows\Workflow\DefinitionLoader::class)->raw('simple')['metadata']['press_channel'])->toBe('wire');
});

it('ignores entries that are not modules', function () {
    config()->set('workflows.modules', ['press' => PressTestModule::class, 'junk' => stdClass::class, 'off' => false]);
    Modules::flush();

    expect(array_keys(Modules::custom()))->toBe(['press']);
});
