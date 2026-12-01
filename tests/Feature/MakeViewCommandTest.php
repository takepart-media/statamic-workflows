<?php

use Illuminate\Support\Facades\File;

/*
 * workflows:make-view scaffolds a project's detail view: the Vue page, the
 * props class, the cp.js registration and the config declaration.
 */

beforeEach(function () {
    $this->root = $this->tempPath('project');
    File::deleteDirectory($this->root);
    File::ensureDirectoryExists($this->root.'/resources/js');
    File::ensureDirectoryExists($this->root.'/config');
});

it('writes the page, the class, the registration and the declaration', function () {
    File::put($this->root.'/resources/js/cp.js', "import Foo from './foo';\n\nconsole.log(Foo);\n");
    File::put($this->root.'/config/workflows.php', "<?php\n\nreturn [\n\n    'views' => [\n    ],\n\n];\n");

    $this->artisan('workflows:make-view', ['name' => 'press', '--label' => 'Pressemitteilung', '--workflow' => ['postmanager'], '--root' => $this->root])
        ->assertSuccessful();

    $vue = File::get($this->root.'/resources/js/workflows/PressWorkflowView.vue');
    $php = File::get($this->root.'/app/Workflows/Views/PressView.php');
    $cp = File::get($this->root.'/resources/js/cp.js');
    $config = File::get($this->root.'/config/workflows.php');

    expect($vue)->toContain('Statamic.$workflows')->toContain("default: 'press'")->not->toContain('{{ class }}')->not->toContain('{{ component }}')
        ->and($php)->toContain('class PressView implements InstanceView')->toContain('namespace App\Workflows\Views;')
        ->and($cp)->toContain("import Foo from './foo';\nimport PressWorkflowView from './workflows/PressWorkflowView.vue';")
        ->and($cp)->toContain("Statamic.\$inertia.register('PressWorkflowView', PressWorkflowView)")
        ->and($config)->toContain("'press' => [")->toContain("'component' => 'PressWorkflowView'")
        ->and($config)->toContain("'class' => \\App\\Workflows\\Views\\PressView::class")
        ->and($config)->toContain("'workflows' => ['postmanager']");

    // The declared config still parses.
    expect((require $this->root.'/config/workflows.php')['views']['press']['label'])->toBe('Pressemitteilung');
});

it('prints what it cannot write and refuses to overwrite', function () {
    $this->artisan('workflows:make-view', ['name' => 'press', '--root' => $this->root])
        ->expectsOutputToContain('No resources/js/cp.js')
        ->expectsOutputToContain('config/workflows.php is not published')
        ->assertSuccessful();

    $this->artisan('workflows:make-view', ['name' => 'press', '--root' => $this->root])->assertFailed();
    $this->artisan('workflows:make-view', ['name' => 'none', '--root' => $this->root])->assertExitCode(2);
});
