<template>
    <!-- The comments of an entry inside Statamic's entry editor (WorkflowActions
         fieldtype). The same threads and API as the detail page, as a plain
         list in a Stack: the editor has no read-only passages to anchor cards
         to, so every thread names its passage, and "view in the text" leads to
         the detail page. New comments from here are general ones; comments on
         a passage are written in the detail page's text.

         Mounted as soon as the comments are loaded, not only while the Stack is
         open: it also feeds the marks in the editor's Bard fields
         (editorMarks.js → bardCommentMarks.js). -->
    <Stack
        :open="open"
        @update:open="(v) => emit('update:open', v)"
        :title="__('workflows::messages.comments')"
        icon="mail-chat-bubble-text"
        size="narrow"
    >
        <div class="flex flex-col gap-3 p-4">
            <div class="flex flex-wrap items-center gap-2">
                <Button
                    size="sm"
                    icon="mail-chat-bubble-text"
                    :text="__('workflows::messages.comments_panel_new_general')"
                    :disabled="!!store.composer.value"
                    @click="startGeneral"
                />
                <a
                    v-if="viewUrl"
                    :href="viewUrl"
                    class="ms-auto inline-flex items-center gap-1 text-xs text-blue-600 hover:underline dark:text-blue-400!"
                >
                    <Icon name="text-formatting-quotation" class="size-3" />
                    {{ __('workflows::messages.comments_panel_view_in_text') }}
                </a>
            </div>

            <!-- A comment about text that was changed since the last save: the
                 server quotes and hashes against the saved text. -->
            <Alert v-if="unsavedHint" variant="warning">
                <p class="text-sm">{{ __('workflows::messages.comment_editor_unsaved') }}</p>
            </Alert>

            <!-- Never floating: matches no media, so the margin renders its list. -->
            <CommentsMargin :comments="store" float-from="not all" />
        </div>
    </Stack>
</template>

<script setup>
import { computed, onUnmounted, ref, watch } from 'vue';
import { Alert, Button, Icon, Stack } from '@statamic/cms/ui';
import CommentsMargin from './CommentsMargin.vue';
import { useComments } from './useComments.js';
import { panelBadge, unreadPassages } from './comments.js';
import { publishMarks } from './editorMarks.js';

const props = defineProps({
    // WorkflowController::comments() response.
    payload: { type: Object, required: true },
    open: { type: Boolean, default: false },
    axios: { type: [Object, Function], default: null },
    // Only the main entry editor marks its Bard fields — not an inline publish
    // form in a Stack, whose Bard fields belong to another entry.
    marks: { type: Boolean, default: true },
    // A new comment asked for in the editor (bardCommentMarks.js):
    // { uuid, handle, quote, offset, unsaved, nonce } — a fresh nonce each time.
    compose: { type: Object, default: null },
    // Open at one comment: { id, nonce } (a `?comment=` link).
    focus: { type: Object, default: null },
});

const emit = defineEmits(['badge', 'update:open']);

const store = useComments({
    comments: props.payload.comments,
    blocks: () => props.payload.blocks,
    urls: {
        create: props.payload.commentUrl,
        read: props.payload.commentReadUrl,
        deleteTemplate: props.payload.commentDeleteUrlTemplate,
        updateTemplate: props.payload.commentUpdateUrlTemplate,
        resolveTemplate: props.payload.commentResolveUrlTemplate,
        reopenTemplate: props.payload.commentReopenUrlTemplate,
    },
    currentUser: props.payload.currentUser,
    mentionableUsers: props.payload.mentionableUsers,
    axios: props.axios,
    // No margin beside any content here — and the detail page's remembered
    // margin preference stays untouched.
    margin: false,
});

// The active thread opens there at that very comment (`?comment=`, see
// useComments → openFromQuery); otherwise just the page.
const viewUrl = computed(() => {
    const base = props.payload.instanceUrl;
    if (!base) return null;
    const id = store.activeThreadId.value;
    if (id == null) return base;

    return `${base}${base.includes('?') ? '&' : '?'}comment=${encodeURIComponent(id)}`;
});

function startGeneral() {
    store.composer.value = { uuid: null, handle: null, quote: null, offset: null };
}

/** A mark's chip in a Bard field: open the panel at its thread. */
function openThread(id) {
    emit('update:open', true);
    store.activateThread(id, { scrollPage: false });
}

// The passage whose new comment refers to unsaved text (the hint above).
const unsavedPassage = ref(null);
const unsavedHint = computed(() => !!unsavedPassage.value && store.composer.value?.uuid === unsavedPassage.value);

watch(
    () => props.compose,
    (target) => {
        if (!target?.uuid) return;
        // The passage's open threads and a composer for it — as the gutter
        // button does on the detail page.
        store.openForPassage({ uuid: target.uuid, handle: target.handle ?? null });
        if (target.quote) {
            store.composer.value = { ...store.composer.value, quote: target.quote, offset: target.offset ?? null };
        }
        unsavedPassage.value = target.unsaved ? target.uuid : null;
    },
    { immediate: true },
);

watch(
    () => props.focus,
    (focus) => {
        if (focus?.id == null) return;
        // Not openAtComment(): without a margin that opens a popover at the
        // passage, which the editor does not have.
        const thread = store.threads.value.find((t) => t.comments.some((c) => String(c.id) === String(focus.id)));
        if (!thread) return;
        if (thread.resolved) store.setFilter('all');
        store.activateThread(thread.id, { scrollPage: false });
    },
    { immediate: true },
);

watch(() => panelBadge(store.threads.value), (badge) => emit('badge', badge), { immediate: true });

watch(
    () => store.threads.value,
    (threads) => {
        if (props.marks) publishMarks({ threads, blocks: props.payload.blocks, open: openThread });
    },
    { immediate: true },
);
onUnmounted(() => {
    if (props.marks) publishMarks(null);
});

// Every thread is in view at once, so opening the panel reads them all.
watch(
    () => props.open,
    (open) => {
        if (open) unreadPassages(store.threads.value).forEach((uuid) => store.markRead(uuid));
    },
    { immediate: true },
);
</script>
