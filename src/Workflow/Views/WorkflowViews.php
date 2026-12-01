<?php

namespace TakepartMedia\Workflows\Workflow\Views;

use TakepartMedia\Workflows\Support\Modules;
use TakepartMedia\Workflows\Workflow\WorkflowResolver;

/**
 * Which views a workflow has — `metadata.views` in its YAML:
 *
 *   metadata:
 *     views:
 *       detail: default   # default | translation | none | a project handle (InstanceViews)
 *       queue: true       # the manager page with the post listing
 *       widgets: true     # shows up in the dashboard widgets
 *
 * Every key is optional and defaults to what the addon did before the switch
 * existed: the translation page for a localization workflow, the default one
 * otherwise; a manager page wherever `metadata.nav.slug` gives it a URL; every
 * widget. A workflow without a page of its own still has the panel in the
 * entry editor — that is where every link then leads (InstanceUrl).
 *
 * Kept apart from `metadata.detail`, which is not a view choice but the marker
 * that makes a workflow a localization workflow.
 */
final class WorkflowViews
{
    public const NONE = 'none';

    /** @param  array<string, mixed>  $raw */
    public static function detail(array $raw): string
    {
        $stored = $raw['metadata']['views']['detail'] ?? null;

        if (is_string($stored) && $stored !== '' && InstanceViews::find($stored) !== null) {
            return $stored;
        }

        return self::defaultDetail($raw);
    }

    /** @param  array<string, mixed>  $raw */
    public static function defaultDetail(array $raw): string
    {
        return Modules::localization() && app(WorkflowResolver::class)->isLocalizationWorkflow($raw)
            ? InstanceViews::TRANSLATION
            : InstanceViews::DEFAULT;
    }

    /** @param  array<string, mixed>  $raw */
    public static function hasDetail(array $raw): bool
    {
        return self::detail($raw) !== self::NONE;
    }

    /** @param  array<string, mixed>  $raw */
    public static function queue(array $raw): bool
    {
        return self::queueView($raw) !== self::NONE;
    }

    /**
     * The listing page: `default`, `none` or a project handle. `true` and
     * `false` — the first form of the switch — read as `default` and `none`.
     *
     * @param  array<string, mixed>  $raw
     */
    public static function queueView(array $raw): string
    {
        $stored = $raw['metadata']['views']['queue'] ?? true;

        if ($stored === false) {
            return self::NONE;
        }

        if (is_string($stored) && $stored !== '' && isset(InstanceViews::ofType(InstanceViews::TYPE_QUEUE)[$stored])) {
            return $stored;
        }

        return InstanceViews::DEFAULT;
    }

    /** @param  array<string, mixed>  $raw */
    public static function widgets(array $raw): bool
    {
        return ($raw['metadata']['views']['widgets'] ?? true) !== false;
    }
}
