import WorkflowQueue from './pages/WorkflowQueue.vue'
import WorkflowInstanceDetail from './pages/WorkflowInstanceDetail.vue'
import TranslationInstanceDetail from './pages/TranslationInstanceDetail.vue'
import WorkflowEditorPage from './pages/WorkflowEditorPage.vue'
import WorkflowsSettingsIndex from './pages/WorkflowsSettingsIndex.vue'
import RevisionStatusIndex from './fieldtypes/RevisionStatusIndex.vue'
import RevisionStatusFieldtype from './fieldtypes/RevisionStatusFieldtype.vue'
import WorkflowActionsFieldtype from './fieldtypes/WorkflowActionsFieldtype.vue'
import UserHeaderWidget from './components/UserHeaderWidget.vue'
import MyQueueWidget from './components/MyQueueWidget.vue'
import CreatedByMeWidget from './components/CreatedByMeWidget.vue'
import WatchedWidget from './components/WatchedWidget.vue'
import QueueStatsWidget from './components/QueueStatsWidget.vue'
import WorkflowStatusWidget from './components/WorkflowStatusWidget.vue'
import WorkflowsOverviewWidget from './components/WorkflowsOverviewWidget.vue'
import { bardCommentMarks, commentFromEditor } from './components/comments/bardCommentMarks.js'
import { entrySaved, hasComposer } from './components/comments/editorMarks.js'
import WorkflowProgress from './components/WorkflowProgress.vue'
import WorkflowHistory from './components/WorkflowHistory.vue'
import PersonalWidgetRow from './components/PersonalWidgetRow.vue'
import WidgetPagination from './components/WidgetPagination.vue'
import ContentBlocks from './components/ContentBlocks.vue'
import CommentsMargin from './components/comments/CommentsMargin.vue'
import CommentsPopover from './components/comments/CommentsPopover.vue'
import { useComments } from './components/comments/useComments.js'
import { humanize, registerStateColors, registerStateLabels, stateColor } from './support/states.js'
import { applyTransition, canApplyDirectly } from './support/applyTransition.js'
import { useClientPagination } from './support/pagination'

// The addon's building blocks for a project's own pages (a detail view from
// `php artisan workflows:make-view`, see docs/en/extending/views.md). Set
// before booting so a project's cp.js can read it in its own booting callback.
// A stable surface: what is in here is documented, everything else stays
// internal.
window.Statamic.$workflows = {
    components: { WorkflowProgress, WorkflowHistory, ContentBlocks, CommentsMargin, CommentsPopover, PersonalWidgetRow, WidgetPagination },
    pages: { Instance: WorkflowInstanceDetail, Queue: WorkflowQueue },
    useComments,
    useClientPagination,
    states: { humanize, registerStateColors, registerStateLabels, stateColor },
    applyTransition,
    canApplyDirectly,
}

Statamic.booting(() => {
    Statamic.$inertia.register('WorkflowsQueue', WorkflowQueue)
    Statamic.$inertia.register('WorkflowsInstance', WorkflowInstanceDetail)
    Statamic.$inertia.register('WorkflowsTranslationInstance', TranslationInstanceDetail)
    // The graph editor. The page is a thin shell; the editor itself (Vue Flow,
    // dagre) is a lazy chunk it imports on mount.
    Statamic.$inertia.register('WorkflowsSettings', WorkflowEditorPage)
    Statamic.$inertia.register('WorkflowsSettingsIndex', WorkflowsSettingsIndex)

    // `revision_status` fieldtype: listing-column cell + read-only editor display.
    Statamic.component('revision_status-fieldtype-index', RevisionStatusIndex)
    Statamic.component('revision_status-fieldtype', RevisionStatusFieldtype)

    // `workflow_actions` fieldtype: renders workflow transition buttons inside
    // the entry editor and hides the native publish button for non-privileged
    // users. Panel lives in a blueprint section, driven by preProcess payload.
    Statamic.component('workflow_actions-fieldtype', WorkflowActionsFieldtype)

    // Comment marks inside Bard fields of the entry editor: which passages carry
    // open comments, fed by the comment panel of that fieldtype (editorMarks.js).
    // Decorations only — nothing reaches the saved value.
    Statamic.$bard?.addExtension(bardCommentMarks)
    // …and the toolbar button that writes one: about the passage at the cursor,
    // or about the selected text. Returned as is, not through `button()`, so it
    // needs no entry in a field's `buttons` config; only offered while the entry
    // has a comment panel (a workflow collection, the main editor).
    Statamic.$bard?.buttons(() => ({
        name: 'workflowcomment',
        text: __('workflows::messages.comment_editor_button'),
        svg: 'mail-chat-bubble-text',
        condition: () => hasComposer(),
        command: (editor) => commentFromEditor(editor),
    }))
    // After a save the editor's structure is the saved one again — passages are
    // counted afresh and nothing is "unsaved" (bardCommentMarks.js).
    Statamic.$hooks?.on('entry.saved', (resolve, reject, payload) => {
        entrySaved(payload)
        resolve()
    })

    // Dashboard widget for `workflows_user_header`, so it can use the CP's own
    // `Avatar` component instead of a Blade-rendered initials circle.
    Statamic.component('workflows-user-header-widget', UserHeaderWidget)

    // The two cross-workflow list widgets. Component widgets so the queue can
    // filter by workflow without reloading the dashboard, and so both cards can
    // share one row component (`PersonalWidgetRow.vue`) — they sit side by side
    // and have to stay identical below the header.
    Statamic.component('workflows-my-queue-widget', MyQueueWidget)
    Statamic.component('workflows-created-by-me-widget', CreatedByMeWidget)
    // The bookmarks: same rows, plus a per-row button to stop watching.
    Statamic.component('workflows-watched-widget', WatchedWidget)

    // The stat row above them. A component widget for the CP's own `Card` /
    // `Heading` / `Description`, which have no Blade equivalent — everything it
    // shows is computed and translated in QueueStats::component().
    Statamic.component('workflows-queue-stats-widget', QueueStatsWidget)

    // The status row: one card per active workflow with a Chart.js doughnut of
    // its state distribution. A component widget because a canvas has to be
    // drawn after mount — there is no server-rendered form of it — and because
    // the card shell is the CP's own `Card`/`Heading`/`Subheading`.
    Statamic.component('workflows-status-widget', WorkflowStatusWidget)

    // "Alle Beiträge": the manager pages' pivot listing across every workflow,
    // as a dashboard card. A component widget because it IS the listing — the
    // same WorkflowListing, search, filters and paging included.
    Statamic.component('workflows-overview-widget', WorkflowsOverviewWidget)
})
