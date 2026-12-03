<?php

namespace TakepartMedia\Workflows\Listeners;

use TakepartMedia\Workflows\Events\AssigneesChanged;
use TakepartMedia\Workflows\Workflow\WorkflowEventStore;

/**
 * Writes an `assignees_changed` History row whenever the responsible people of
 * a subject change, so the event log answers "who was assigned when, and who
 * changed it" — `workflow_assignees` itself only holds the current set.
 *
 * AssigneesChanged fires from WorkflowAssigneeStore::set(), the one place every
 * assignment ends in (drawer, transition, new post, localization, SLA take-over
 * and its undo), so this listener sees all of them.
 *
 * The snapshot carries assignment metadata, not entry field values — see
 * WorkflowEventStore::NON_ENTRY_TYPES for why snapshot readers skip it. The
 * actor is the current CP user, or null (System) from the scheduler.
 */
class LogAssigneesChanged
{
    public function handle(AssigneesChanged $event): void
    {
        $current = array_values(array_map('strval', $event->userIds));
        $previous = array_values(array_map('strval', $event->previous));

        $added = array_values(array_diff($current, $previous));
        $removed = array_values(array_diff($previous, $current));

        // A re-save of the drawer with the same people is not a change.
        if ($added === [] && $removed === []) {
            return;
        }

        app(WorkflowEventStore::class)->log($event->subjectId, $event->workflow, WorkflowEventStore::ASSIGNEES_CHANGED, [
            'snapshot' => [
                'added' => $added,
                'removed' => $removed,
                'assignees' => $current,
            ],
        ]);
    }
}
