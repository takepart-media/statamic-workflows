<?php

namespace TakepartMedia\Workflows\Workflow;

use Statamic\Contracts\Entries\Entry as EntryContract;
use TakepartMedia\Workflows\Subjects\EloquentSubject;

/**
 * `transitions.<handle>.metadata.four_eyes` — a transition's refusal to hand a
 * post to the person who ran one of its source steps.
 *
 *   transitions:
 *     approve:
 *       metadata:
 *         four_eyes:
 *           source: [submit]       # the steps whose actor is left out
 *           by: group              # group | role | user
 *           handles: [chefredaktion]
 *           hint: ''               # optional; empty = the default text
 *
 * A runs a source step, B later fires a transition carrying this block: A is
 * never a candidate of that transition's `user_assignment`, in either mode. "A"
 * is the actor of the NEWEST hand-made run of any source step
 * (WorkflowEventStore) — whoever ran it before them is no longer excluded.
 *
 * A block without `source` (an old workflow-wide one, or one not yet given its
 * sources) falls back to the newest hand-made transition of any kind — what the
 * rule meant before sources existed. The writer refuses saving it that way.
 *
 * When A is the WHOLE candidate set, the picker opens with the audience named
 * here instead (minus A) and explains why with `hint` — the same shape as
 * SelfAssignmentGuard. Both are combined in AssignmentGuard, which is what the
 * callers ask.
 *
 * Older definitions carry the block workflow-wide (`metadata.four_eyes`). Until
 * the editor saves them — which moves it onto every transition with a
 * `user_assignment` — it still applies to exactly those transitions.
 */
final class FourEyesGuard
{
    public const KEY = 'four_eyes';

    /**
     * The transition's block, cleaned — or null when it is absent or unusable
     * (feature off for this transition).
     *
     * @param  array<string, mixed>  $raw
     * @param  array<string, mixed>  $transition
     * @return array{by: string, handles: array<int, string>, hint: string|null, source: array<int, string>}|null
     */
    public static function settings(array $raw, array $transition): ?array
    {
        $block = $transition['metadata'][self::KEY] ?? null;

        if ($block === null && TransitionActions::userAssignment($transition) !== null) {
            $block = $raw['metadata'][self::KEY] ?? null;
        }

        if (! is_array($block)) {
            return null;
        }

        $audience = SlaSettings::audience($block);

        if ($audience === null) {
            return null;
        }

        $hint = $block['hint'] ?? null;

        return $audience + [
            'hint' => is_string($hint) && trim($hint) !== '' ? trim($hint) : null,
            'source' => self::sources($block['source'] ?? null),
        ];
    }

    /**
     * The source handles, cleaned: strings, non-empty, each once.
     *
     * @return array<int, string>
     */
    public static function sources(mixed $source): array
    {
        return array_values(array_unique(array_filter(
            (array) $source,
            fn ($handle) => is_string($handle) && $handle !== '',
        )));
    }

    /**
     * Person A — who ran a source step last — when the transition forbids
     * handing the subject to them. Null when the feature is off, for an unsaved
     * subject (the "New post" stub) and for a subject nobody has moved yet.
     *
     * @param  array<string, mixed>  $raw
     * @param  array<string, mixed>  $transition
     */
    public static function previousActorId(array $raw, array $transition, EntryContract|EloquentSubject|null $entry, ?string $workflow): ?string
    {
        $settings = self::settings($raw, $transition);

        if ($settings === null || $workflow === null || $entry?->id() === null) {
            return null;
        }

        return app(WorkflowEventStore::class)->latestTransitionActorId((string) $entry->id(), $workflow, $settings['source']);
    }

    /**
     * @param  array<string, mixed>  $raw
     * @param  array<string, mixed>  $transition
     */
    public static function hint(array $raw, array $transition): string
    {
        return self::settings($raw, $transition)['hint'] ?? __('workflows::messages.four_eyes_hint_default');
    }
}
