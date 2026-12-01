import {
    bardPassages,
    charRange,
    compose,
    currentMarks,
    hasComposer,
    markTargets,
    onEntrySaved,
    selectionQuote,
    subscribeMarks,
} from './editorMarks.js';
import { locateQuote } from './anchors.js';

/**
 * Bard extension (Statamic.$bard.addExtension) for comments in the entry
 * editor:
 *
 *   - marks which passages carry open comments: a bar beside a commented text
 *     run or set, a small chip with the count that opens the comment panel at
 *     the thread, and the marked text of a comment on a selection;
 *   - a `+` on every set to comment on it, and the toolbar button
 *     (commentFromEditor(), registered in addon.js) for a text passage or a
 *     selection in one.
 *
 * Only decorations — nothing reaches the document or the saved value. Passages
 * are placed once per document (the saved structure the server counted them
 * on, see bardPassages()) and then follow every edit through the transaction
 * mapping, so typing above a passage does not move its mark elsewhere. After a
 * save (`entry.saved`) they are counted afresh, like the server does.
 *
 * The threads come from the comment panel of the main entry editor
 * (editorMarks.js). A Bard inside an inline publish form (a Stack) belongs to
 * another entry and shows nothing.
 */

// Bard editor view → (state) => what a comment written right now would be about.
const resolvers = new WeakMap();

function t(key, replace = {}, fallback = '') {
    return typeof window.__ === 'function' ? window.__(`workflows::messages.${key}`, replace) : fallback;
}

/** The toolbar button's command: a comment on the passage at the cursor, or on the selected text. */
export function commentFromEditor(editor) {
    const resolve = resolvers.get(editor?.view);
    if (!resolve || !hasComposer()) return;

    const target = resolve(editor.state);
    if (!target || target.status !== 'ok') {
        window.Statamic?.$toast?.info?.(t(target?.status === 'nested' ? 'comment_editor_nested' : 'comment_editor_save_first'));

        return;
    }

    compose(target);
}

export function bardCommentMarks({ bard, tiptap }) {
    const { Extension } = tiptap.core;
    const { Plugin, PluginKey } = tiptap.pm.state;
    const { Decoration, DecorationSet } = tiptap.pm.view;

    const key = new PluginKey('workflowCommentMarks');
    let skip = true; // until the view is attached and known to be the main editor

    function context() {
        const sets = bard?.config?.sets;
        const hasSets = Array.isArray(sets) ? sets.length > 0 : !!sets && Object.keys(sets).length > 0;

        return { handle: bard?.handle, hasSets, topLevel: !bard?.fieldPathPrefix };
    }

    /** [{ uuid, from, to, set, id, handle }] — a set, or a run of text nodes. */
    function anchorsOf(doc) {
        const nodes = [];
        const spans = [];
        doc.forEach((node, offset) => {
            nodes.push({ type: node.type.name, attrs: node.attrs });
            spans.push([offset, offset + node.nodeSize]);
        });

        const uuids = bardPassages(nodes, context());
        const list = [];
        uuids.forEach((uuid, i) => {
            if (!uuid) return;
            const set = nodes[i].type === 'set';
            const [from, to] = spans[i];
            const last = list[list.length - 1];
            if (!set && last && !last.set && last.uuid === uuid && last.to === from) {
                last.to = to;
            } else {
                list.push({
                    uuid,
                    from,
                    to,
                    set,
                    id: set ? nodes[i].attrs?.id ?? null : null,
                    // What the detail page stores as `passage_handle`: the set
                    // type for a set, the field for its text.
                    handle: set ? nodes[i].attrs?.values?.type ?? null : bard?.handle ?? null,
                });
            }
        });

        return list;
    }

    function mapAnchors(anchors, tr, doc) {
        // A set with an id is found again by its id — it may have been dragged.
        const setPos = new Map();
        doc.forEach((node, offset) => {
            if (node.type.name === 'set' && node.attrs?.id) setPos.set(String(node.attrs.id), [offset, offset + node.nodeSize]);
        });

        return anchors
            .map((a) => {
                if (a.set && a.id) {
                    const span = setPos.get(String(a.id));

                    return span ? { ...a, from: span[0], to: span[1] } : null;
                }

                return { ...a, from: tr.mapping.map(a.from, -1), to: tr.mapping.map(a.to, 1) };
            })
            .filter((a) => a && a.from < a.to);
    }

    // Statamic replacing the whole content (a reload of the value) is a new
    // document, not an edit of the old one.
    function replacesAll(tr) {
        const size = tr.before.content.size;

        return tr.steps.some((step) => step.from === 0 && step.to >= size);
    }

    /** The text of some ranges, with where each piece sits in the document. */
    function textOf(doc, ranges) {
        let text = '';
        const pieces = [];
        for (const r of ranges) {
            doc.nodesBetween(r.from, r.to, (node, pos) => {
                if (!node.isText) return;
                const start = Math.max(pos, r.from);
                const end = Math.min(pos + node.nodeSize, r.to);
                const piece = node.text.slice(start - pos, end - pos);
                if (!piece) return;
                pieces.push({ at: text.length, pos: start, length: piece.length });
                text += piece;
            });
        }

        return { text, pieces };
    }

    /** uuid → its text runs' text, to tell an edited passage from a saved one. */
    function baselineOf(doc, anchors) {
        const out = new Map();
        const byUuid = new Map();
        anchors.filter((a) => !a.set).forEach((a) => byUuid.set(a.uuid, [...(byUuid.get(a.uuid) || []), a]));
        byUuid.forEach((ranges, uuid) => out.set(uuid, textOf(doc, ranges).text));

        return out;
    }

    function quoteRanges(pieces, [a, b]) {
        const out = [];
        for (const p of pieces) {
            const s = Math.max(a, p.at);
            const e = Math.min(b, p.at + p.length);
            if (s < e) out.push([p.pos + (s - p.at), p.pos + (e - p.at)]);
        }

        return out;
    }

    function stopPointer(button) {
        // Keep the click away from ProseMirror's selection handling.
        button.addEventListener('mousedown', (e) => {
            e.preventDefault();
            e.stopPropagation();
        });
    }

    function chip(uuid, list, firstThread, onSet) {
        const count = list.length;
        const fresh = list.some((t) => t.isNew);
        const label = t('comments_editor_chip', { count }, String(count));

        const wrap = document.createElement('span');
        wrap.className = onSet ? 'fw-editor-chip-anchor fw-editor-chip-anchor--set' : 'fw-editor-chip-anchor';
        wrap.contentEditable = 'false';

        const button = document.createElement('button');
        button.type = 'button';
        button.className = fresh ? 'fw-editor-chip fw-editor-chip--new' : 'fw-editor-chip';
        button.title = label;
        button.setAttribute('aria-label', label);
        button.dataset.commentPassage = uuid;
        button.innerHTML =
            '<svg viewBox="0 0 16 16" aria-hidden="true"><path fill="currentColor" d="M2 3.5A1.5 1.5 0 0 1 3.5 2h9A1.5 1.5 0 0 1 14 3.5v6a1.5 1.5 0 0 1-1.5 1.5H7l-3 3v-3h-.5A1.5 1.5 0 0 1 2 9.5z"/></svg>';
        const number = document.createElement('span');
        number.textContent = String(count);
        button.appendChild(number);

        stopPointer(button);
        button.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            currentMarks().open?.(firstThread);
        });

        wrap.appendChild(button);

        return wrap;
    }

    /** The `+` on a set (sets have no text for the toolbar button to work on). */
    function addButton(anchor, nextToChip) {
        const label = t('comment_editor_add_set', {}, '+');

        const wrap = document.createElement('span');
        wrap.className = 'fw-editor-add-anchor';
        wrap.contentEditable = 'false';

        const button = document.createElement('button');
        button.type = 'button';
        button.className = nextToChip ? 'fw-editor-add fw-editor-add--beside' : 'fw-editor-add';
        button.title = label;
        button.setAttribute('aria-label', label);
        button.textContent = '+';

        stopPointer(button);
        button.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            compose({ status: 'ok', uuid: anchor.uuid, handle: anchor.handle, quote: null, offset: null, unsaved: false });
        });

        wrap.appendChild(button);

        return wrap;
    }

    function build(doc, anchors) {
        if (skip) return DecorationSet.empty;

        const { threads, blocks } = currentMarks();
        const byUuid = new Map();
        anchors.forEach((a) => byUuid.set(a.uuid, [...(byUuid.get(a.uuid) || []), a]));

        const targets = threads.length ? markTargets(threads, blocks, new Set(byUuid.keys())) : new Map();
        const decorations = [];

        targets.forEach((list, uuid) => {
            const ranges = byUuid.get(uuid) || [];
            const fresh = list.some((t) => t.isNew);
            let chipAt = null;
            let onSet = false;

            for (const r of ranges) {
                doc.forEach((node, offset) => {
                    const end = offset + node.nodeSize;
                    if (offset < r.from || end > r.to) return;
                    if ((node.type.name === 'set') !== r.set) return;
                    if (chipAt === null) {
                        chipAt = offset;
                        onSet = r.set;
                    }
                    decorations.push(Decoration.node(offset, end, {
                        class: ['fw-editor-commented', r.set ? 'fw-editor-commented--set' : '', fresh ? 'fw-editor-commented--new' : '']
                            .filter(Boolean)
                            .join(' '),
                    }));
                });
            }

            if (chipAt !== null) {
                decorations.push(Decoration.widget(chipAt, () => chip(uuid, list, list[0].thread, onSet), {
                    side: -1,
                    key: `fw-chip:${uuid}:${list.length}:${fresh ? 1 : 0}:${list[0].thread}:${onSet ? 1 : 0}`,
                    stopEvent: () => true,
                    ignoreSelection: true,
                }));
            }

            // Marked text: only inside text runs (a set's fields live in their
            // own Vue components, out of this document's reach).
            const textRanges = ranges.filter((r) => !r.set);
            if (!textRanges.length) return;
            const quoted = list.filter((t) => t.exact && t.quote);
            if (!quoted.length) return;

            const { text, pieces } = textOf(doc, textRanges);
            for (const t of quoted) {
                const found = locateQuote(text, t.quote, t.offset);
                if (!found) continue;
                for (const [from, to] of quoteRanges(pieces, found)) {
                    decorations.push(Decoration.inline(from, to, { class: 'fw-editor-quote', nodeName: 'mark' }));
                }
            }
        });

        // `+` on every set the server knows, while a panel takes new comments.
        if (hasComposer()) {
            anchors
                .filter((a) => a.set)
                .forEach((a) => {
                    const beside = targets.has(a.uuid);
                    decorations.push(Decoration.widget(a.from, () => addButton(a, beside), {
                        side: -1,
                        key: `fw-add:${a.uuid}:${beside ? 1 : 0}`,
                        stopEvent: () => true,
                        ignoreSelection: true,
                    }));
                });
        }

        return DecorationSet.create(doc, decorations);
    }

    /** What a comment written now is about — see commentFromEditor(). */
    function targetAt(state) {
        const value = key.getState(state);
        if (!value) return null;
        const { anchors, baseline } = value;
        const { from, to, empty } = state.selection;

        // The top-level node the selection starts in (a selected set: itself).
        const $from = state.doc.resolve(from);
        const top = $from.depth >= 1 ? $from.before(1) : from;
        const anchor = anchors.find((a) => a.from <= top && top < a.to);

        if (!anchor) return { status: context().topLevel ? 'new' : 'nested' };
        if (anchor.set) {
            return { status: 'ok', uuid: anchor.uuid, handle: anchor.handle, quote: null, offset: null, unsaved: false };
        }

        const ranges = anchors.filter((a) => a.uuid === anchor.uuid && !a.set);
        const { text, pieces } = textOf(state.doc, ranges);
        const inside = !empty && ranges.some((r) => r.from <= from && to <= r.to);
        const quoted = inside ? selectionQuote(text, charRange(pieces, from, to)) : null;

        return {
            status: 'ok',
            uuid: anchor.uuid,
            handle: anchor.handle,
            quote: quoted?.quote ?? null,
            offset: quoted?.offset ?? null,
            // The server hashes and quotes against the SAVED text.
            unsaved: baseline.has(anchor.uuid) && baseline.get(anchor.uuid) !== text,
        };
    }

    const plugin = new Plugin({
        key,
        state: {
            init: (_, state) => {
                const anchors = anchorsOf(state.doc);

                return { anchors, baseline: baselineOf(state.doc, anchors), decorations: DecorationSet.empty };
            },
            apply(tr, value, _old, state) {
                const meta = tr.getMeta(key);
                let { anchors, baseline } = value;

                if (meta === 'saved' || (tr.docChanged && replacesAll(tr))) {
                    anchors = anchorsOf(state.doc);
                    baseline = baselineOf(state.doc, anchors);
                } else if (tr.docChanged) {
                    anchors = mapAnchors(anchors, tr, state.doc);
                }
                if (!tr.docChanged && !meta) return value;

                return { anchors, baseline, decorations: build(state.doc, anchors) };
            },
        },
        props: {
            decorations: (state) => key.getState(state)?.decorations ?? DecorationSet.empty,
        },
        view(view) {
            let alive = true;
            const dispatch = (meta) => {
                if (!alive || view.isDestroyed) return;
                skip = !view.dom.isConnected || !!view.dom.closest('[data-ui-stack-content]');
                view.dispatch(view.state.tr.setMeta(key, meta).setMeta('addToHistory', false));
            };
            const unsubscribe = subscribeMarks(() => dispatch('refresh'));
            const unsaved = onEntrySaved(() => dispatch('saved'));
            resolvers.set(view, (state) => (skip ? null : targetAt(state)));
            // The view is not in the page yet while it is being created.
            setTimeout(() => dispatch('refresh'), 0);

            return {
                destroy() {
                    alive = false;
                    unsubscribe();
                    unsaved();
                    resolvers.delete(view);
                },
            };
        },
    });

    return Extension.create({
        name: 'workflowCommentMarks',
        addProseMirrorPlugins: () => [plugin],
    });
}
