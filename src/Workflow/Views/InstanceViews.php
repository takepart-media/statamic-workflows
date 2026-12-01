<?php

namespace TakepartMedia\Workflows\Workflow\Views;

use TakepartMedia\Workflows\Contracts\InstanceView;
use TakepartMedia\Workflows\Contracts\QueueView;
use TakepartMedia\Workflows\Support\Modules;

/**
 * The detail views a workflow can pick (`metadata.views.detail`).
 *
 * Built in:
 *
 *   default      the workflow summary (Inertia page `WorkflowsInstance`)
 *   translation  source and target side by side (`WorkflowsTranslationInstance`),
 *                only for a localization workflow and only with that module
 *   none         no page: links lead to the entry editor instead
 *
 * A project adds its own in config/workflows.php:
 *
 *   'views' => [
 *       'press' => [
 *           'label' => 'Pressemitteilung',         // plain text or a translation key
 *           'component' => 'PressInstanceView',    // the Inertia name its cp.js registers
 *           'class' => \App\Workflows\Views\PressView::class, // optional: Contracts\InstanceView
 *           'workflows' => ['postmanager'],        // optional: only offered there
 *       ],
 *   ],
 *
 * `php artisan workflows:make-view` writes all of that. A handle may not shadow
 * a built-in one; an entry without a component is dropped.
 */
final class InstanceViews
{
    public const DEFAULT = 'default';

    public const TRANSLATION = 'translation';

    public const NONE = WorkflowViews::NONE;

    /** @var array<string, array<string, array<string, mixed>>> */
    private static array $memo = [];

    /**
     * The detail views (declarations without `type`, or `type: detail`).
     *
     * @return array<string, array{handle: string, label: string, component: string|null, class: class-string|null, workflows: array<int, string>|null, built_in: bool}>
     */
    public static function all(): array
    {
        return self::ofType(self::TYPE_DETAIL);
    }

    public const TYPE_DETAIL = 'detail';

    public const TYPE_QUEUE = 'queue';

    /**
     * Every view of one type: built-in first, then the project modules', then
     * the project config's (which wins on a handle both declare).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function ofType(string $type): array
    {
        $config = [...Modules::declarations('views'), ...(array) config('workflows.views', [])];
        $key = md5(serialize([$config, Modules::localization(), $type]));

        return self::$memo[$key] ??= self::resolve($config, $type);
    }

    public static function find(string $handle): ?array
    {
        return self::all()[$handle] ?? null;
    }

    /**
     * The views a workflow may pick, for the editor's select and the writer.
     * `translation` only for a localization workflow; a project view only for
     * the workflows it names (all without a list).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function forWorkflow(string $workflow, bool $localization, string $type = self::TYPE_DETAIL): array
    {
        return array_filter(self::ofType($type), function (array $view) use ($workflow, $localization) {
            if ($view['handle'] === self::TRANSLATION) {
                return $localization;
            }

            return $view['workflows'] === null || in_array($workflow, $view['workflows'], true);
        });
    }

    public static function component(string $handle): ?string
    {
        return self::find($handle)['component'] ?? null;
    }

    public static function instance(string $handle): ?InstanceView
    {
        $class = self::find($handle)['class'] ?? null;

        return $class && is_subclass_of($class, InstanceView::class) ? app($class) : null;
    }

    /** A project listing page's props class, if it has one. */
    public static function queueInstance(string $handle): ?QueueView
    {
        $class = self::ofType(self::TYPE_QUEUE)[$handle]['class'] ?? null;

        return $class && is_subclass_of($class, QueueView::class) ? app($class) : null;
    }

    public static function flush(): void
    {
        self::$memo = [];
    }

    /**
     * @param  array<mixed>  $config
     * @return array<string, array<string, mixed>>
     */
    private static function resolve(array $config, string $type): array
    {
        if ($type === self::TYPE_QUEUE) {
            $views = [
                self::DEFAULT => self::entry(self::DEFAULT, __('workflows::messages.view_queue_default'), 'WorkflowsQueue'),
                self::NONE => self::entry(self::NONE, __('workflows::messages.view_queue_none'), null),
            ];
        } else {
            $views = [
                self::DEFAULT => self::entry(self::DEFAULT, __('workflows::messages.view_detail_default'), 'WorkflowsInstance'),
            ];

            if (Modules::localization()) {
                $views[self::TRANSLATION] = self::entry(self::TRANSLATION, __('workflows::messages.view_detail_translation'), 'WorkflowsTranslationInstance');
            }

            $views[self::NONE] = self::entry(self::NONE, __('workflows::messages.view_detail_none'), null);
        }

        foreach ($config as $handle => $declaration) {
            if (! is_string($handle) || $handle === '' || isset($views[$handle])
                || in_array($handle, [self::DEFAULT, self::TRANSLATION, self::NONE], true)
                || ! is_array($declaration)
                || ($declaration['type'] ?? self::TYPE_DETAIL) !== $type) {
                continue;
            }

            $component = $declaration['component'] ?? null;
            if (! is_string($component) || $component === '') {
                continue;
            }

            $class = $declaration['class'] ?? null;
            $contract = $type === self::TYPE_QUEUE ? QueueView::class : InstanceView::class;
            if ($class !== null && (! is_string($class) || ! class_exists($class) || ! is_subclass_of($class, $contract))) {
                $class = null;
            }

            $workflows = $declaration['workflows'] ?? null;

            $views[$handle] = self::entry(
                $handle,
                is_string($declaration['label'] ?? null) && $declaration['label'] !== '' ? (string) __($declaration['label']) : $handle,
                $component,
                $class,
                is_array($workflows) ? array_values(array_filter($workflows, 'is_string')) : null,
                false,
            );
        }

        return $views;
    }

    private static function entry(string $handle, string $label, ?string $component, ?string $class = null, ?array $workflows = null, bool $builtIn = true): array
    {
        return [
            'handle' => $handle,
            'label' => $label,
            'component' => $component,
            'class' => $class,
            'workflows' => $workflows,
            'built_in' => $builtIn,
        ];
    }
}
