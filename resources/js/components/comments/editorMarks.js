/**
 * Comment marks inside Statamic's entry editor: which part of a Bard field a
 * comment is about, and the hand-over between the comment panel
 * (CommentsPanel, which owns the threads) and the Bard extension
 * (bardCommentMarks.js, one per Bard editor on the page).
 *
 * The pure parts — bardPassages(), markTargets() — are unit-tested in
 * __tests__/editorMarks.test.js.
 */

/**
 * The passage uuid of every top-level node of a Bard document, as the server
 * names them (ContentWalker over Statamic's Bard augmentation):
 *
 *   - a set: its `attrs.id`, else "<handle>:<i>"
 *   - the text between two sets (any run of non-set nodes): "<handle>:<i>"
 *   - a Bard field without sets configured: the whole field is "<handle>"
 *
 * `<i>` counts the augmented items — text runs and sets alike. Disabled sets
 * are dropped before augmenting, so they count for nothing and the text on
 * both sides of one is ONE run.
 *
 * A Bard field nested in a set (`topLevel: false`) names its text runs after
 * the enclosing set, which the editor does not know here; only its sets (by
 * id) get a uuid then.
 *
 * nodes:  [{ type, attrs }] — the document's top-level nodes, in order
 * Returns an array of the same length: uuid or null.
 */
export function bardPassages(nodes, { handle, hasSets = true, topLevel = true } = {}) {
    const list = Array.from(nodes || []);
    const isSet = (node) => node?.type === 'set';
    const disabled = (node) => isSet(node) && node?.attrs?.enabled === false;

    if (!topLevel) return list.map((node) => (isSet(node) && node.attrs?.id ? String(node.attrs.id) : null));
    if (!hasSets) return list.map(() => (handle ? String(handle) : null));

    const out = [];
    let index = 0;
    let run = null; // uuid of the text run being collected

    for (const node of list) {
        if (disabled(node)) {
            // Invisible to the server: its comments (if any) are orphans. Keeps
            // its id, so a comment from before it was disabled still finds it.
            out.push(node.attrs?.id ? String(node.attrs.id) : null);
            continue;
        }

        if (isSet(node)) {
            if (run !== null) {
                run = null;
                index++;
            }
            out.push(node.attrs?.id ? String(node.attrs.id) : `${handle}:${index}`);
            index++;
            continue;
        }

        if (run === null) run = `${handle}:${index}`;
        out.push(run);
    }

    return out;
}

/**
 * Where each open thread shows in the editor: its own passage when the editor
 * has it, else the nearest enclosing passage that it has (a Replicator row or a
 * nested Bard inside a set → that set). Threads without a passage (general
 * ones) and passages the editor cannot place are left out.
 *
 * threads:  buildThreads() output
 * blocks:   [{ uuid, container }] — the passages the server knows
 * present:  Set (or array) of the uuids the editor can mark
 *
 * Returns Map uuid → [{ thread, quote, offset, exact, isNew }], quote/offset
 * only when the thread sits on its own passage (a quote elsewhere is meaningless).
 */
export function markTargets(threads, blocks, present) {
    const has = present instanceof Set ? present : new Set(present || []);
    const parent = new Map((blocks || []).filter((b) => b?.uuid).map((b) => [String(b.uuid), b.container != null ? String(b.container) : null]));
    const out = new Map();

    for (const thread of threads || []) {
        if (!thread || thread.resolved || !thread.uuid) continue;

        let target = String(thread.uuid);
        const seen = new Set();
        while (target && !has.has(target) && !seen.has(target)) {
            seen.add(target);
            target = parent.get(target) ?? null;
        }
        if (!target || !has.has(target)) continue;

        const exact = target === String(thread.uuid);
        const list = out.get(target) || [];
        list.push({
            thread: thread.id,
            quote: exact ? thread.root?.ref?.quote ?? null : null,
            offset: exact ? thread.root?.ref?.offset ?? null : null,
            exact,
            isNew: !!thread.isNew,
        });
        out.set(target, list);
    }

    return out;
}

// ---------------------------------------------------------------------------
// Hand-over between the panel and the Bard editors
// ---------------------------------------------------------------------------

// One entry editor per page: the panel of the MAIN editor publishes here (not
// the one of an inline publish form in a Stack, see WorkflowActionsFieldtype).
let current = { threads: [], blocks: [], open: null };
const listeners = new Set();

/** The panel's threads changed (or it went away: `null`). */
export function publishMarks(data) {
    current = data ? { threads: data.threads || [], blocks: data.blocks || [], open: data.open || null } : { threads: [], blocks: [], open: null };
    listeners.forEach((fn) => {
        try {
            fn(current);
        } catch (e) {
            // One broken editor must not keep the others from updating.
        }
    });
}

export function currentMarks() {
    return current;
}

/** Returns the unsubscribe function. */
export function subscribeMarks(fn) {
    listeners.add(fn);

    return () => listeners.delete(fn);
}

// ---------------------------------------------------------------------------
// Writing a comment from the editor
// ---------------------------------------------------------------------------

/**
 * Characters `[start, end)` of the document range `[from, to)` in a text made
 * of `pieces` ([{ at, pos, length }]: `length` characters at document position
 * `pos` are characters `at…` of the text). Null when the range touches no text.
 */
export function charRange(pieces, from, to) {
    let start = null;
    let end = null;

    for (const p of pieces || []) {
        const s = Math.max(from, p.pos);
        const e = Math.min(to, p.pos + p.length);
        if (s >= e) continue;
        if (start === null) start = p.at + (s - p.pos);
        end = p.at + (e - p.pos);
    }

    return start === null ? null : [start, end];
}

/**
 * The quote a selection makes inside its passage's text: { quote, offset }, or
 * null for a selection without text (then the comment is about the passage).
 * Leading/trailing whitespace is trimmed off, the offset moved along with it.
 */
export function selectionQuote(text, range) {
    if (!range) return null;
    const raw = String(text ?? '').slice(range[0], range[1]);
    const quote = raw.trim();
    if (!quote) return null;

    return { quote, offset: range[0] + (raw.length - raw.trimStart().length) };
}

// The comment panel of the main editor takes new comments from here (the
// toolbar button, the `+` on a set). Null while there is none — a collection
// without a workflow, an inline publish form.
let composer = null;

/** Returns the function that removes it again (only if it is still this one). */
export function setComposer(fn) {
    composer = fn;
    // The `+` on the sets comes and goes with it.
    publishMarks(current);

    return () => {
        if (composer !== fn) return;
        composer = null;
        publishMarks(current);
    };
}

export function hasComposer() {
    return composer !== null;
}

export function compose(target) {
    composer?.(target);
}

// After a save the saved structure is the editor's again: passages are counted
// afresh and nothing is "unsaved" any more (Statamic's `entry.saved` hook,
// registered once in addon.js).
const savedListeners = new Set();

export function onEntrySaved(fn) {
    savedListeners.add(fn);

    return () => savedListeners.delete(fn);
}

export function entrySaved() {
    savedListeners.forEach((fn) => {
        try {
            fn();
        } catch (e) {
            // see publishMarks()
        }
    });
}
