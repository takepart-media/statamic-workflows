<?php

use Illuminate\Support\Facades\Route;
use TakepartMedia\Workflows\Http\Controllers\EntryPreviewController;
use TakepartMedia\Workflows\Http\Controllers\WorkflowController;
use TakepartMedia\Workflows\Http\Controllers\WorkflowSettingsController;

// Auto-mounted by Statamic under the CP prefix (config('statamic.cp.route'),
// default /cp) with CP auth + Inertia middleware. Route names get the
// `statamic.cp.` prefix, so reference them via cp_route('workflows.*').

// Inertia pages (full-page Vue, wrapped in the CP chrome).
Route::get('workflows', [WorkflowController::class, 'queue'])->name('workflows.queue');

// Instance summary. The canonical form nests under the manager's own slug, so
// an instance URL reads as part of its workflow (`workflows/<slug>/instances/<id>`,
// built by InstanceUrl from the workflow's `metadata.nav.slug`). The nesting used
// to be load-bearing for CP nav highlighting too (Statamic derives a nav item's
// active state purely from its URL); with the per-workflow nav items gone that
// no longer applies, but the URL structure stays.
//
// The id-only form stays for bookmarks and older stored links; it resolves the
// workflow and redirects to the canonical URL.
Route::get('workflows/{slug}/instances/{id}', [WorkflowController::class, 'showInWorkflow'])
    ->where('slug', '(?!(?:instances|api|settings)\b)[a-z0-9-]+')
    ->name('workflows.workflow.show');
Route::get('workflows/instances/{id}', [WorkflowController::class, 'show'])->name('workflows.show');

// Per-workflow queue, filtered to a single definition. The {slug} maps to a
// workflow's `metadata.nav.slug` (see DefinitionLoader). Constrained so it never
// shadows the `instances`/`api`/`settings` sub-paths above/below.
Route::get('workflows/{slug}', [WorkflowController::class, 'workflow'])
    ->where('slug', '(?!(?:instances|api|settings)\b)[a-z0-9-]+')
    ->name('workflows.workflow');

// Super-admin-only settings index: one card per workflow, linking to its
// settings editor. Landing page for "Settings > Workflows" in the CP nav.
Route::get('workflows/settings', [WorkflowSettingsController::class, 'settingsIndex'])
    ->name('workflows.settings.index');

// Create a new workflow: blank, from a shipped example, or as a copy of an
// existing one (WorkflowScaffolder — the same code `workflows:make` uses). The
// new workflow starts inactive. Registered before the `{workflow}` routes, and
// those exclude `create`/`install` anyway, so the verb can never be read as a
// workflow handle (the scaffolder reserves both as handles, too — `install`
// from the CP install endpoint this modal replaced, kept so a handle never
// collides should a verb route come back).
Route::post('workflows/api/settings/create', [WorkflowSettingsController::class, 'createWorkflow'])
    ->name('workflows.settings.create');

// Switch an installed workflow on/off, or remove its definition. Keyed by the
// workflow HANDLE (the YAML basename), not the nav slug: an inactive workflow
// has no manager page, and a workflow without `metadata.nav` has no slug at all.
Route::post('workflows/api/settings/{workflow}/active', [WorkflowSettingsController::class, 'setWorkflowActive'])
    ->where('workflow', '(?!(?:install|create)\b)[A-Za-z0-9_-]+')
    ->name('workflows.settings.active');

// CP-side "workflows:seed-states" for one workflow — backfill the state rows of
// entries that predate it. Idempotent, so it needs no confirmation. The `--redo`
// variant of the command stays CLI-only: re-deriving states that already exist
// is the repair case, not the everyday one.
Route::post('workflows/api/settings/{workflow}/seed', [WorkflowSettingsController::class, 'seedWorkflowStates'])
    ->where('workflow', '(?!(?:install|create)\b)[A-Za-z0-9_-]+')
    ->name('workflows.settings.seed');
// Empty every user's watchlist, in one workflow or (second route) in all of
// them. Destructive — the settings index confirms first. The global one sits
// outside `settings/{workflow}` so no workflow handle can ever shadow it.
Route::delete('workflows/api/settings/{workflow}/watches', [WorkflowSettingsController::class, 'clearWorkflowWatches'])
    ->where('workflow', '(?!(?:install|create)\b)[A-Za-z0-9_-]+')
    ->name('workflows.settings.watches.clear');
Route::delete('workflows/api/watches', [WorkflowSettingsController::class, 'clearAllWatches'])
    ->name('workflows.settings.watches.clear-all');
// The graph editor's save: the whole definition plus the `version` it was
// loaded with (409 on a stale version unless `force`). Keyed by handle.
Route::post('workflows/api/settings/{workflow}/definition', [WorkflowSettingsController::class, 'saveDefinition'])
    ->where('workflow', '(?!(?:install|create)\b)[A-Za-z0-9_-]+')
    ->name('workflows.settings.save');
// Dry run of the same payload: {valid, version, errors, warnings, removals}.
Route::post('workflows/api/settings/{workflow}/validate', [WorkflowSettingsController::class, 'validateDefinition'])
    ->where('workflow', '(?!(?:install|create)\b)[A-Za-z0-9_-]+')
    ->name('workflows.settings.validate');
// Entries per place + current version, for the editor's usage badges.
Route::get('workflows/api/settings/{workflow}/usage', [WorkflowSettingsController::class, 'usage'])
    ->where('workflow', '(?!(?:install|create)\b)[A-Za-z0-9_-]+')
    ->name('workflows.settings.usage');
Route::delete('workflows/api/settings/{workflow}', [WorkflowSettingsController::class, 'destroyWorkflow'])
    ->where('workflow', '(?!(?:install|create)\b)[A-Za-z0-9_-]+')
    ->name('workflows.settings.destroy');

// Super-admin-only graph editor for a workflow's places, transitions and
// metadata (saves through `workflows.settings.save` above). Nested under `workflows/settings`, NOT under `workflows/{slug}` —
// the queue route above shares that nesting trick for its own nav item (see the
// comment there), and Statamic derives active state purely from a nav item's
// URL prefix. Nesting the editor under the queue's own slug would make the
// QUEUE's nav item (under the manager's own section) match this URL too, since
// its auto-generated pattern is `<slug>(/(.*)?|$)` — exactly the bug this
// avoids: the editor should only ever activate "Settings > Workflows".
//
// Keyed by the workflow HANDLE, so a workflow without `metadata.nav` (no slug)
// is editable too. A nav slug in this position still resolves: the controller
// answers it with a 301 to the handle URL.
Route::get('workflows/settings/{workflow}', [WorkflowSettingsController::class, 'editSettings'])
    ->where('workflow', '(?!(?:instances|api|settings)\b)[a-z0-9_-]+')
    ->name('workflows.settings.edit');

// JSON API.
Route::get('workflows/api/listing', [WorkflowController::class, 'listing'])->name('workflows.listing');
Route::get('workflows/api/instances/{id}/actions', [WorkflowController::class, 'actionsJson'])->name('workflows.api.actions');
// Cheap fingerprint (current place + the entry's own last-modified timestamp) —
// what a PlaceActions::REFRESH_INTERVAL timer polls instead of the whole payload.
Route::get('workflows/api/instances/{id}/status', [WorkflowController::class, 'instanceStatus'])->name('workflows.api.instance.status');
// The "Live preview" button: tokenises the entry (working copy first) with
// Statamic's own live-preview mechanism and redirects to the frontend URL, so a
// plain window.open on this route lands on the rendered page. A GET on purpose —
// the button is navigation, and nothing here needs a request body; core's own
// popout route is a GET too. Under `api/` so the `{slug}` routes above never
// match it. See EntryPreviewController for why this is not core's popout.
Route::get('workflows/api/instances/{id}/preview', EntryPreviewController::class)->name('workflows.api.preview');
Route::get('workflows/api/instances/{id}/history/{event}/diff', [WorkflowController::class, 'historyDiff'])->name('workflows.api.history.diff');
// Dry run for a `needs_site_pick` translation start: the source content, split
// into translatable segments with the paths they get written back to. Read-only
// — it creates nothing, so it can be inspected before any content is touched.
Route::get('workflows/api/instances/{id}/translation-payload', [WorkflowController::class, 'translationPayload'])->name('workflows.api.translation.payload');
Route::post('workflows/api/instances/{id}/transitions/{name}', [WorkflowController::class, 'applyTransition'])->name('workflows.api.apply');
Route::post('workflows/api/instances/{id}/assignees', [WorkflowController::class, 'setAssignees'])->name('workflows.api.assignees');
Route::post('workflows/api/instances/{id}/transfer', [WorkflowController::class, 'transfer'])->name('workflows.api.transfer');
Route::post('workflows/api/instances/{id}/state', [WorkflowController::class, 'setState'])->name('workflows.api.state');
Route::post('workflows/api/posts', [WorkflowController::class, 'storePost'])->name('workflows.api.posts');
// The comment panel in the entry editor loads through here (the detail pages
// get the same payload as Inertia props — WorkflowController::commentProps()).
Route::get('workflows/api/instances/{id}/comments', [WorkflowController::class, 'comments'])->name('workflows.api.comments.index');
Route::post('workflows/api/instances/{id}/comments', [WorkflowController::class, 'storeComment'])->name('workflows.api.comments');
Route::post('workflows/api/instances/{id}/comments/read', [WorkflowController::class, 'markCommentsRead'])->name('workflows.api.comments.read');
Route::delete('workflows/api/instances/{id}/comments/{comment}', [WorkflowController::class, 'deleteComment'])->name('workflows.api.comments.destroy');
// Threads: edit (author only), resolve / reopen a ROOT (whole thread). Same
// `?workflow=` handling as the routes above; the URLs reach the client as
// `__COMMENT__` templates, never glued onto `commentUrl`.
Route::patch('workflows/api/instances/{id}/comments/{comment}', [WorkflowController::class, 'updateComment'])->name('workflows.api.comments.update');
Route::post('workflows/api/instances/{id}/comments/{comment}/resolve', [WorkflowController::class, 'resolveComment'])->name('workflows.api.comments.resolve');
Route::post('workflows/api/instances/{id}/comments/{comment}/reopen', [WorkflowController::class, 'reopenComment'])->name('workflows.api.comments.reopen');
// Watching: a personal bookmark for the "Watched" dashboard card. One URL, the
// verb says which way.
Route::post('workflows/api/instances/{id}/watch', [WorkflowController::class, 'watch'])->name('workflows.api.watch');
Route::delete('workflows/api/instances/{id}/watch', [WorkflowController::class, 'unwatch'])->name('workflows.api.unwatch');
Route::get('workflows/api/definitions', [WorkflowController::class, 'definitions'])->name('workflows.api.definitions');

// The dashboard's one write: restart every parked failed translation the caller
// may restart (QueueStats card 3). Takes no subject — the set IS "everything
// that failed", which is why it hangs off `stats` rather than off an instance.
// Per-subject permission is the ordinary transition gate, applied inside.
Route::post('workflows/api/stats/retry-failed', [WorkflowController::class, 'retryFailedTranslations'])
    ->name('workflows.api.stats.retry');

// The posts in one (workflow, state) pair — what a segment of the status row's
// doughnut opens (WorkflowStatus). Lazy on purpose: shipping every state's posts
// with the dashboard payload would be hundreds of entry lookups per load for a
// list nobody may click. Read-only, `?workflow=&state=`, both validated against
// the definitions server-side.
Route::get('workflows/api/stats/state-subjects', [WorkflowController::class, 'stateSubjects'])
    ->name('workflows.api.stats.state-subjects');
