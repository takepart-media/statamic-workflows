<?php

namespace TakepartMedia\Workflows\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Scaffold a project's own detail view for workflow posts:
 *
 *   resources/js/workflows/<Component>.vue    the page, from the addon's building blocks
 *   app/Workflows/Views/<Name>View.php        Contracts\InstanceView for extra props
 *   resources/js/cp.js                        the Inertia registration (when the file exists)
 *   config/workflows.php → views              the declaration (when the config is published)
 *
 * Whatever it cannot write itself it prints, so the last steps are never a
 * guess. Afterwards the view is offered in the graph editor (Settings › General
 * › Detail view). See docs/en/extending/views.md.
 */
class MakeViewCommand extends Command
{
    protected $signature = 'workflows:make-view
                            {name : View handle (e.g. press)}
                            {--label= : Name shown in the graph editor (defaults to the handle)}
                            {--workflow=* : Only offer it for these workflows}
                            {--force : Overwrite existing files}
                            {--root= : Project root (defaults to the app base path)}';

    protected $description = 'Scaffold a custom detail view for workflow posts.';

    public function handle(): int
    {
        $handle = Str::snake(trim((string) $this->argument('name')));
        if ($handle === '' || ! preg_match('/^[a-z][a-z0-9_]*$/', $handle) || in_array($handle, ['default', 'translation', 'none'], true)) {
            $this->error("Invalid view handle [{$handle}]: snake_case, starting with a letter, not default/translation/none.");

            return self::INVALID;
        }

        $root = rtrim((string) ($this->option('root') ?: base_path()), '/');
        $label = (string) ($this->option('label') ?: Str::headline($handle));
        $workflows = array_values(array_filter((array) $this->option('workflow')));
        $studly = Str::studly($handle);
        $class = $studly.'View';
        $component = $studly.'WorkflowView';
        $namespace = 'App\\Workflows\\Views';

        $vuePath = "{$root}/resources/js/workflows/{$component}.vue";
        $phpPath = "{$root}/app/Workflows/Views/{$class}.php";

        foreach ([$vuePath, $phpPath] as $path) {
            if (is_file($path) && ! $this->option('force')) {
                $this->error("{$this->relative($path, $root)} exists already. Use --force to overwrite it.");

                return self::FAILURE;
            }
        }

        $replace = [
            '{{ handle }}' => $handle,
            '{{ label }}' => $label,
            '{{ component }}' => $component,
            '{{ class }}' => $class,
            '{{ namespace }}' => $namespace,
        ];

        $this->writeStub('View.vue.stub', $vuePath, $replace);
        $this->writeStub('View.php.stub', $phpPath, $replace);
        $this->line("Created {$this->relative($vuePath, $root)}");
        $this->line("Created {$this->relative($phpPath, $root)}");

        $this->registerInCpJs("{$root}/resources/js/cp.js", $component, $root);
        $this->declareInConfig("{$root}/config/workflows.php", $handle, $label, $component, "{$namespace}\\{$class}", $workflows, $root);

        $this->newLine();
        $this->info("Done. Rebuild the CP assets (npm run build), then pick \"{$label}\" in the graph editor under Settings › General › Detail view.");

        return self::SUCCESS;
    }

    /** @param  array<string, string>  $replace */
    private function writeStub(string $stub, string $path, array $replace): void
    {
        File::ensureDirectoryExists(dirname($path));
        File::put($path, strtr((string) File::get(__DIR__.'/../../resources/stubs/view/'.$stub), $replace));
    }

    private function registerInCpJs(string $path, string $component, string $root): void
    {
        $import = "import {$component} from './workflows/{$component}.vue';";
        $register = "Statamic.booting(() => Statamic.\$inertia.register('{$component}', {$component}));";

        if (! is_file($path)) {
            $this->warn('No resources/js/cp.js — register the page in your CP script yourself:');
            $this->line("    {$import}");
            $this->line("    {$register}");
            $this->line('  (Statamic::vite() in a service provider loads that script; see docs/en/extending/views.md.)');

            return;
        }

        $js = (string) File::get($path);
        if (str_contains($js, "register('{$component}'")) {
            $this->line("{$this->relative($path, $root)} registers {$component} already.");

            return;
        }

        // Imports go on top of the file (after any existing ones), the
        // registration at the end.
        $lines = preg_split('/\R/', $js);
        $lastImport = -1;
        foreach ($lines as $i => $line) {
            if (str_starts_with(ltrim($line), 'import ')) {
                $lastImport = $i;
            }
        }
        array_splice($lines, $lastImport + 1, 0, [$import]);

        File::put($path, rtrim(implode("\n", $lines))."\n\n{$register}\n");
        $this->line("Registered {$component} in {$this->relative($path, $root)}");
    }

    /** @param  array<int, string>  $workflows */
    private function declareInConfig(string $path, string $handle, string $label, string $component, string $class, array $workflows, string $root): void
    {
        $entry = "        '{$handle}' => [\n"
            ."            'label' => ".var_export($label, true).",\n"
            ."            'component' => '{$component}',\n"
            ."            'class' => \\{$class}::class,\n"
            .($workflows !== [] ? "            'workflows' => ['".implode("', '", $workflows)."'],\n" : '')
            ."        ],\n";

        $php = is_file($path) ? (string) File::get($path) : null;

        if ($php === null || ! preg_match("/^    'views' => \\[\\n/m", $php)) {
            $this->warn($php === null
                ? 'config/workflows.php is not published — declare the view there (php artisan vendor:publish --tag=workflows-config):'
                : "config/workflows.php has no 'views' key yet — add it:");
            $this->line("    'views' => [\n".$entry.'    ],');

            return;
        }

        if (preg_match("/^        '".preg_quote($handle, '/')."' => \\[/m", $php)) {
            $this->line("config/workflows.php declares '{$handle}' already.");

            return;
        }

        File::put($path, preg_replace("/^    'views' => \\[\\n/m", "    'views' => [\n".$entry, $php, 1));
        $this->line("Declared '{$handle}' in {$this->relative($path, $root)}");
    }

    private function relative(string $path, string $root): string
    {
        return ltrim(Str::after($path, $root), '/');
    }
}
