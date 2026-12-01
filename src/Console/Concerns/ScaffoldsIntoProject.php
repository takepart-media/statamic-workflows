<?php

namespace TakepartMedia\Workflows\Console\Concerns;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * File writing shared by the make-view and make-module commands: stubs into
 * the project, a registration line into resources/js/cp.js, an entry into an
 * array of the published config/workflows.php. Whatever cannot be written is
 * printed instead, so the last steps are never a guess.
 */
trait ScaffoldsIntoProject
{
    /** @param  array<string, string>  $replace */
    protected function writeStub(string $stub, string $path, array $replace): void
    {
        File::ensureDirectoryExists(dirname($path));
        File::put($path, strtr((string) File::get(__DIR__.'/../../../resources/stubs/'.$stub), $replace));
    }

    /**
     * Add `import X from './workflows/X.vue';` and a registration line to the
     * project's cp.js — the import after the existing ones, the registration
     * at the end. Skipped when the registration is there already.
     */
    protected function registerInCpJs(string $path, string $component, string $register, string $root): void
    {
        $import = "import {$component} from './workflows/{$component}.vue';";

        if (! is_file($path)) {
            $this->warn('No resources/js/cp.js — add these lines to your CP script yourself:');
            $this->line("    {$import}");
            $this->line("    {$register}");
            $this->line('  (Statamic::vite() in a service provider loads that script; see docs/en/extending/views.md.)');

            return;
        }

        $js = (string) File::get($path);
        if (str_contains($js, $register)) {
            $this->line("{$this->relative($path, $root)} registers {$component} already.");

            return;
        }

        $lines = preg_split('/\R/', $js);
        $lastImport = -1;
        foreach ($lines as $i => $line) {
            if (str_starts_with(ltrim($line), 'import ')) {
                $lastImport = $i;
            }
        }
        if (! str_contains($js, $import)) {
            array_splice($lines, $lastImport + 1, 0, [$import]);
        }

        File::put($path, rtrim(implode("\n", $lines))."\n\n{$register}\n");
        $this->line("Registered {$component} in {$this->relative($path, $root)}");
    }

    /**
     * Put `$entry` (complete lines, 8 spaces deep) first into the top-level
     * array `$key` of the published config/workflows.php.
     */
    protected function insertIntoConfig(string $path, string $key, string $handle, string $entry, string $root): void
    {
        $php = is_file($path) ? (string) File::get($path) : null;
        $open = "/^    '".preg_quote($key, '/')."' => \\[\\n/m";

        if ($php === null || ! preg_match($open, $php)) {
            $this->warn($php === null
                ? "config/workflows.php is not published — add this to '{$key}' there (php artisan vendor:publish --tag=workflows-config):"
                : "config/workflows.php has no '{$key}' key yet — add it:");
            $this->line("    '{$key}' => [\n".$entry.'    ],');

            return;
        }

        if (preg_match("/^        '".preg_quote($handle, '/')."' => /m", $php)) {
            $this->line("config/workflows.php declares '{$handle}' already.");

            return;
        }

        File::put($path, preg_replace($open, "    '{$key}' => [\n".$entry, $php, 1));
        $this->line("Declared '{$handle}' under '{$key}' in {$this->relative($path, $root)}");
    }

    protected function relative(string $path, string $root): string
    {
        return ltrim(Str::after($path, $root), '/');
    }
}
