<?php

namespace TakepartMedia\Workflows\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Str;
use TakepartMedia\Workflows\Console\Concerns\ScaffoldsIntoProject;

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
    use ScaffoldsIntoProject;

    protected $signature = 'workflows:make-view
                            {name : View handle (e.g. press)}
                            {--label= : Name shown in the graph editor (defaults to the handle)}
                            {--type=detail : detail (the page of one post) or queue (the listing page)}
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

        $type = (string) ($this->option('type') ?: 'detail');
        if (! in_array($type, ['detail', 'queue'], true)) {
            $this->error("Unknown view type [{$type}]: detail or queue.");

            return self::INVALID;
        }
        $queue = $type === 'queue';

        $root = rtrim((string) ($this->option('root') ?: base_path()), '/');
        $label = (string) ($this->option('label') ?: Str::headline($handle));
        $workflows = array_values(array_filter((array) $this->option('workflow')));
        $studly = Str::studly($handle);
        $class = $studly.($queue ? 'ListView' : 'View');
        $component = $studly.($queue ? 'WorkflowListView' : 'WorkflowView');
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

        $this->writeStub($queue ? 'queue/QueueView.vue.stub' : 'view/View.vue.stub', $vuePath, $replace);
        $this->writeStub($queue ? 'queue/QueueView.php.stub' : 'view/View.php.stub', $phpPath, $replace);
        $this->line("Created {$this->relative($vuePath, $root)}");
        $this->line("Created {$this->relative($phpPath, $root)}");

        $this->registerInCpJs("{$root}/resources/js/cp.js", $component, "Statamic.booting(() => Statamic.\$inertia.register('{$component}', {$component}));", $root);
        $this->insertIntoConfig("{$root}/config/workflows.php", 'views', $handle,
            "        '{$handle}' => [\n"
            .($queue ? "            'type' => 'queue',\n" : '')
            ."            'label' => ".var_export($label, true).",\n"
            ."            'component' => '{$component}',\n"
            ."            'class' => \\{$namespace}\\{$class}::class,\n"
            .($workflows !== [] ? "            'workflows' => ['".implode("', '", $workflows)."'],\n" : '')
            ."        ],\n",
            $root,
        );

        $this->newLine();
        $where = $queue ? 'Listing page' : 'Detail view';
        $this->info("Done. Rebuild the CP assets (npm run build), then pick \"{$label}\" in the graph editor under Settings › General › {$where}.");

        return self::SUCCESS;
    }
}
