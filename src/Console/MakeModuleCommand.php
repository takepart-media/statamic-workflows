<?php

namespace TakepartMedia\Workflows\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Str;
use TakepartMedia\Workflows\Console\Concerns\ScaffoldsIntoProject;
use TakepartMedia\Workflows\Support\Modules;

/**
 * Scaffold a project module for the workflows addon (Contracts\WorkflowModule):
 *
 *   app/Workflows/Modules/<Name>Module.php     the module: actions, editor section, checks
 *   app/Workflows/Modules/<Name>Action.php     an example action handler
 *   resources/js/workflows/<Name>Settings.vue  its section in the graph editor's settings
 *   resources/js/cp.js                         the component registration (when the file exists)
 *   config/workflows.php → modules             the registration (when the config is published)
 *
 * See docs/en/extending/modules.md.
 */
class MakeModuleCommand extends Command
{
    use ScaffoldsIntoProject;

    protected $signature = 'workflows:make-module
                            {name : Module handle (e.g. press)}
                            {--label= : Name shown in the editor (defaults to the handle)}
                            {--force : Overwrite existing files}
                            {--root= : Project root (defaults to the app base path)}';

    protected $description = 'Scaffold a project module for the workflows addon.';

    public function handle(): int
    {
        $handle = Str::snake(trim((string) $this->argument('name')));
        if ($handle === '' || ! preg_match('/^[a-z][a-z0-9_]*$/', $handle) || in_array($handle, Modules::BUILT_IN, true)) {
            $this->error("Invalid module handle [{$handle}]: snake_case, starting with a letter, not a built-in module.");

            return self::INVALID;
        }

        $root = rtrim((string) ($this->option('root') ?: base_path()), '/');
        $label = (string) ($this->option('label') ?: Str::headline($handle));
        $studly = Str::studly($handle);
        $namespace = 'App\\Workflows\\Modules';
        $class = $studly.'Module';
        $actionClass = $studly.'Action';
        $component = $studly.'Settings';

        $files = [
            'module/Module.php.stub' => "{$root}/app/Workflows/Modules/{$class}.php",
            'module/Action.php.stub' => "{$root}/app/Workflows/Modules/{$actionClass}.php",
            'module/Settings.vue.stub' => "{$root}/resources/js/workflows/{$component}.vue",
        ];

        foreach ($files as $path) {
            if (is_file($path) && ! $this->option('force')) {
                $this->error("{$this->relative($path, $root)} exists already. Use --force to overwrite it.");

                return self::FAILURE;
            }
        }

        $replace = [
            '{{ handle }}' => $handle,
            '{{ label }}' => str_replace("'", "\\'", $label),
            '{{ namespace }}' => $namespace,
            '{{ class }}' => $class,
            '{{ action_class }}' => $actionClass,
            '{{ component }}' => $component,
        ];

        foreach ($files as $stub => $path) {
            $this->writeStub($stub, $path, $replace);
            $this->line("Created {$this->relative($path, $root)}");
        }

        $this->registerInCpJs("{$root}/resources/js/cp.js", $component, "Statamic.booting(() => Statamic.component('{$component}', {$component}));", $root);
        $this->insertIntoConfig("{$root}/config/workflows.php", 'modules', $handle, "        '{$handle}' => \\{$namespace}\\{$class}::class,\n", $root);

        $this->newLine();
        $this->info("Done. Rebuild the CP assets (npm run build): \"{$label}\" then has its own section in every workflow's settings, and its action is offered on transitions.");

        return self::SUCCESS;
    }
}
