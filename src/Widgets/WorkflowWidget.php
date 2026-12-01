<?php

namespace TakepartMedia\Workflows\Widgets;

use Illuminate\Support\Collection;
use Statamic\Facades\User;
use Statamic\Widgets\Widget;
use TakepartMedia\Workflows\Widgets\Concerns\PresentsPersonalEntries;
use TakepartMedia\Workflows\Workflow\PersonalWorkItems;

/**
 * The base of a project's own dashboard widget about workflow posts
 * (`php artisan workflows:make-widget`). It brings the rows the addon's own
 * cards are made of — for the current user, filtered to the widget's
 * `workflows` config and to the workflows that show up in widgets at all
 * (`metadata.views.widgets`).
 *
 * A row: title, url (detail page, or the entry editor without one),
 * workflow, workflow_label, workflow_color, state, state_label, state_color,
 * site_code, manager_url … — render it with
 * Statamic.$workflows.components.PersonalWidgetRow.
 */
abstract class WorkflowWidget extends Widget
{
    use PresentsPersonalEntries;

    /** @return Collection<int, array<string, mixed>> */
    protected function assignedToMe(): Collection
    {
        return $this->rows(fn (PersonalWorkItems $items, string $id, ?array $only) => $items->assignedTo($id, $only));
    }

    /** @return Collection<int, array<string, mixed>> */
    protected function createdByMe(): Collection
    {
        return $this->rows(fn (PersonalWorkItems $items, string $id, ?array $only) => $items->authoredBy($id, $only));
    }

    /** @return Collection<int, array<string, mixed>> */
    protected function watchedByMe(): Collection
    {
        return $this->rows(fn (PersonalWorkItems $items, string $id, ?array $only) => $items->watchedBy($id, $only));
    }

    /**
     * The workflows this widget covers: its `workflows` config minus those
     * that opted out of widgets. Null = every active one.
     *
     * @return array<int, string>|null
     */
    protected function workflows(): ?array
    {
        return $this->workflowsConfig();
    }

    /** @return Collection<int, array<string, mixed>> */
    private function rows(callable $query): Collection
    {
        $user = User::current();

        return $user === null
            ? collect()
            : collect($query(app(PersonalWorkItems::class), (string) $user->id(), $this->workflowsConfig()))->values();
    }
}
