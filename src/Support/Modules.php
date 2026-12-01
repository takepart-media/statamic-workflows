<?php

namespace TakepartMedia\Workflows\Support;

use TakepartMedia\Workflows\Contracts\WorkflowModule;

/**
 * The optional parts of the addon, switched in `config/workflows.php → modules`.
 *
 *   localization    versions per site: the localization workflow
 *                   (`metadata.detail: translation`), transfer, source/target
 *                   pages, DeepL
 *   plain_language  the plain-language manager (`metadata.plain_language_site`)
 *                   and its rewrite service; needs `localization`
 *
 * Both default to on, so an existing project keeps everything. The core —
 * graph editor, places and transitions, the editor panel, assignments, mails,
 * history and comments — is always there.
 *
 * A workflow that belongs to a switched-off module is not loaded at all
 * (DefinitionLoader::isActive()), which takes it out of the nav, the routes,
 * the entry editor and the commands in one move. The settings area still lists
 * it, with the module named as the reason.
 */
final class Modules
{
    public const LOCALIZATION = 'localization';

    public const PLAIN_LANGUAGE = 'plain_language';

    public const BUILT_IN = [self::LOCALIZATION, self::PLAIN_LANGUAGE];

    public static function enabled(string $module): bool
    {
        $value = config("workflows.modules.{$module}", true);

        // A class name (a project module, see Contracts\WorkflowModule) is on.
        $on = is_string($value) && class_exists($value)
            ? true
            : (bool) filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        if ($module === self::PLAIN_LANGUAGE) {
            return $on && self::enabled(self::LOCALIZATION);
        }

        return $on;
    }

    public static function localization(): bool
    {
        return self::enabled(self::LOCALIZATION);
    }

    public static function plainLanguage(): bool
    {
        return self::enabled(self::PLAIN_LANGUAGE);
    }

    /**
     * The built-in module a definition needs, or null for a core workflow —
     * read from the raw YAML, so it also works for a workflow that is not loaded.
     *
     * @param  array<string, mixed>  $raw
     */
    public static function requiredBy(array $raw): ?string
    {
        $meta = (array) ($raw['metadata'] ?? []);

        $plain = $meta['plain_language_site'] ?? null;
        if (is_string($plain) && $plain !== '') {
            return self::PLAIN_LANGUAGE;
        }

        if (($meta['detail'] ?? null) === 'translation') {
            return self::LOCALIZATION;
        }

        return null;
    }

    /**
     * The switched-off module that keeps this definition from loading, if any.
     *
     * @param  array<string, mixed>  $raw
     */
    public static function blocking(array $raw): ?string
    {
        $module = self::requiredBy($raw);

        return $module !== null && ! self::enabled($module) ? $module : null;
    }

    /** @var array<string, array<string, WorkflowModule>> */
    private static array $memo = [];

    /**
     * The project's own modules (Contracts\WorkflowModule): every entry of
     * config/workflows.php → modules whose value is a class implementing it.
     * Anything else there is a built-in switch or ignored.
     *
     * @return array<string, WorkflowModule> handle => instance
     */
    public static function custom(): array
    {
        $config = (array) config('workflows.modules', []);

        return self::$memo[md5(serialize($config))] ??= collect($config)
            ->filter(fn ($value, $handle) => is_string($handle) && ! in_array($handle, self::BUILT_IN, true)
                && is_string($value) && class_exists($value) && is_subclass_of($value, WorkflowModule::class))
            ->map(fn (string $class) => app($class))
            ->all();
    }

    /**
     * One kind of declaration from every project module, merged in module
     * order — what CustomActions, MailTypes and InstanceViews add to the
     * project config (which wins on a handle both declare).
     *
     * @param  'actions'|'mailTypes'|'views'  $kind
     * @return array<string, array<string, mixed>>
     */
    public static function declarations(string $kind): array
    {
        $out = [];
        foreach (self::custom() as $module) {
            foreach ((array) $module->{$kind}() as $handle => $declaration) {
                if (is_string($handle) && is_array($declaration) && ! isset($out[$handle])) {
                    $out[$handle] = $declaration;
                }
            }
        }

        return $out;
    }

    /**
     * The settings sections the project modules bring to the graph editor.
     *
     * @return array<int, array{handle: string, label: string, component: string, icon: string, keys: array<int, string>}>
     */
    public static function editorSections(): array
    {
        $sections = [];
        foreach (self::custom() as $handle => $module) {
            $section = $module->editorSection();
            if (! is_array($section) || ! is_string($section['component'] ?? null) || $section['component'] === '') {
                continue;
            }

            $sections[] = [
                'handle' => $handle,
                'label' => $module->label(),
                'component' => $section['component'],
                'icon' => is_string($section['icon'] ?? null) ? $section['icon'] : 'puzzle',
                'keys' => array_values(array_filter($module->metadataKeys(), 'is_string')),
            ];
        }

        return $sections;
    }

    public static function flush(): void
    {
        self::$memo = [];
    }

    /** Every built-in module with its state — for the settings area and the editor. */
    public static function states(): array
    {
        return array_combine(self::BUILT_IN, array_map(fn ($m) => self::enabled($m), self::BUILT_IN));
    }
}
