<?php

use Illuminate\Support\Facades\File;
use TakepartMedia\Workflows\Support\Modules;
use TakepartMedia\Workflows\Workflow\CustomActions;

/*
 * workflows:make-module scaffolds a working project module.
 */

beforeEach(function () {
    $this->root = $this->tempPath('module-project');
    File::deleteDirectory($this->root);
    File::ensureDirectoryExists($this->root.'/resources/js');
    File::ensureDirectoryExists($this->root.'/config');
});

it('writes a module that loads, offers its action and checks its settings', function () {
    File::put($this->root.'/resources/js/cp.js', "import './bootstrap';\n");
    File::put($this->root.'/config/workflows.php', "<?php\n\nreturn [\n\n    'modules' => [\n        'localization' => true,\n    ],\n\n];\n");

    $this->artisan('workflows:make-module', ['name' => 'review_board', '--label' => "Editors' board", '--root' => $this->root])
        ->assertSuccessful();

    $module = $this->root.'/app/Workflows/Modules/ReviewBoardModule.php';
    $action = $this->root.'/app/Workflows/Modules/ReviewBoardAction.php';
    expect(File::get($this->root.'/resources/js/workflows/ReviewBoardSettings.vue'))->toContain("props.setMeta('review_board'")
        ->and(File::get($this->root.'/resources/js/cp.js'))->toContain("Statamic.component('ReviewBoardSettings', ReviewBoardSettings)")
        ->and(File::get($this->root.'/config/workflows.php'))->toContain("'review_board' => \\App\\Workflows\\Modules\\ReviewBoardModule::class,");

    // The generated classes are valid and do what they say.
    require_once $action;
    require_once $module;
    config()->set('workflows.modules', (require $this->root.'/config/workflows.php')['modules']);
    Modules::flush();

    $instance = Modules::custom()['review_board'];
    expect($instance->label())->toBe("Editors' board")
        ->and(CustomActions::find('review_board_action'))->not->toBeNull()
        ->and($instance->validate(['metadata' => ['review_board' => 'x']]))->toHaveKey('metadata.review_board')
        ->and($instance->validate(['metadata' => ['review_board' => ['enabled' => true]]]))->toBe([])
        ->and(Modules::editorSections()[0]['component'])->toBe('ReviewBoardSettings');
});

it('refuses a built-in handle', function () {
    $this->artisan('workflows:make-module', ['name' => 'localization', '--root' => $this->root])->assertExitCode(2);
});
