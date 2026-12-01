<?php

namespace TakepartMedia\Workflows\Widgets\Concerns;

use TakepartMedia\Workflows\Workflow\DefinitionLoader;
use TakepartMedia\Workflows\Workflow\Views\WorkflowViews;

/**
 * The config plumbing the cross-workflow dashboard widgets (MyQueue, Watched,
 * CreatedByMe, QueueStats, WorkflowsOverview) share on top of
 * PersonalWorkItems. A trait rather than a base class: the widgets already
 * extend Statamic's Widget, and the only thing they have in common besides it
 * is exactly this.
 */
trait PresentsPersonalEntries
{
    /**
     * The `workflows` widget config as a clean list of names, or null for
     * "all active". Unknown names are dropped later by the row builder.
     *
     * @return array<int, string>|null
     */
    private function workflowsConfig(): ?array
    {
        $raw = $this->config('workflows');
        $loader = app(DefinitionLoader::class);

        // Workflows that opted out of the widgets (`metadata.views.widgets: false`).
        $hidden = collect($loader->all())
            ->reject(fn (string $name) => WorkflowViews::widgets($loader->raw($name)))
            ->values()
            ->all();

        if (! is_array($raw)) {
            if ($hidden === []) {
                return null;
            }

            $raw = $loader->all();
        }

        $names = collect($raw)
            ->filter(fn ($name) => is_string($name) && $name !== '' && ! in_array($name, $hidden, true))
            ->values()
            ->all();

        // An empty list would read as "no filter" further down; this name
        // matches nothing, so nothing is shown.
        return $names === [] ? ['__none__'] : $names;
    }
}
