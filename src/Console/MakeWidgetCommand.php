<?php

namespace TakepartMedia\Workflows\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Str;
use TakepartMedia\Workflows\Console\Concerns\ScaffoldsIntoProject;

/**
 * Scaffold a project's own dashboard widget about workflow posts:
 *
 *   app/Widgets/<Name>Widget.php              extends Widgets\WorkflowWidget (Statamic finds it)
 *   resources/js/workflows/<Name>Widget.vue   the card, from the addon's row and pager
 *   resources/js/cp.js                        the component registration (when the file exists)
 *
 * Putting it on the dashboard (config/statamic/cp.php → widgets) is printed.
 */
class MakeWidgetCommand extends Command
{
    use ScaffoldsIntoProject;

    protected $signature = 'workflows:make-widget
                            {name : Widget handle (e.g. press_queue)}
                            {--label= : Title of the card (defaults to the handle)}
                            {--force : Overwrite existing files}
                            {--root= : Project root (defaults to the app base path)}';

    protected $description = 'Scaffold a dashboard widget about workflow posts.';

    public function handle(): int
    {
        // Statamic cuts a trailing `_widget` off every widget handle
        // (Widget::handle()), so the dashboard config would never find it.
        $handle = Str::of(trim((string) $this->argument('name')))->snake()->replaceMatches('/_widget$/', '')->value();
        if ($handle === '' || ! preg_match('/^[a-z][a-z0-9_]*$/', $handle)) {
            $this->error("Invalid widget handle [{$handle}]: snake_case, starting with a letter.");

            return self::INVALID;
        }

        $root = rtrim((string) ($this->option('root') ?: base_path()), '/');
        $label = (string) ($this->option('label') ?: Str::headline($handle));
        $class = Str::studly($handle).'Widget';
        $tag = Str::kebab(Str::studly($handle)).'-widget';

        $files = [
            'widget/Widget.php.stub' => "{$root}/app/Widgets/{$class}.php",
            'widget/Widget.vue.stub' => "{$root}/resources/js/workflows/{$class}.vue",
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
            '{{ class }}' => $class,
            '{{ component_tag }}' => $tag,
        ];

        foreach ($files as $stub => $path) {
            $this->writeStub($stub, $path, $replace);
            $this->line("Created {$this->relative($path, $root)}");
        }

        $this->registerInCpJs("{$root}/resources/js/cp.js", $class, "Statamic.booting(() => Statamic.component('{$tag}', {$class}));", $root);

        $this->newLine();
        $this->info('Done. Rebuild the CP assets (npm run build) and put the widget on the dashboard in config/statamic/cp.php → widgets:');
        $this->line("    ['type' => '{$handle}', 'width' => 50],");

        return self::SUCCESS;
    }
}
