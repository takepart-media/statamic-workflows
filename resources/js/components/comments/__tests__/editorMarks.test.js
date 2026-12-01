import { describe, expect, it } from 'vitest';
import { bardPassages, charRange, compose, entrySaved, hasComposer, markTargets, onEntrySaved, publishMarks, selectionQuote, setComposer, subscribeMarks } from '../editorMarks.js';
import { buildThreads } from '../comments.js';

const p = (text = 'x') => ({ type: 'paragraph', text });
const set = (id, extra = {}) => ({ type: 'set', attrs: { id, ...extra } });

describe('bardPassages', () => {
    it('numbers text runs and sets like the augmented Bard value', () => {
        const nodes = [p(), p(), set('s1'), p(), set('s2'), set('s3'), p()];
        expect(bardPassages(nodes, { handle: 'content' })).toEqual([
            'content:0', 'content:0', 's1', 'content:2', 's2', 's3', 'content:5',
        ]);
    });

    it('starts with a set and falls back to the index for a set without id', () => {
        expect(bardPassages([set(null), p(), set('b')], { handle: 'c' })).toEqual(['c:0', 'c:1', 'b']);
    });

    it('ignores disabled sets for counting and joins the text around them', () => {
        const nodes = [p(), set('off', { enabled: false }), p(), set('on'), p()];
        expect(bardPassages(nodes, { handle: 'c' })).toEqual(['c:0', 'off', 'c:0', 'on', 'c:2']);
    });

    it('reads a Bard field without sets as one passage', () => {
        expect(bardPassages([p(), p()], { handle: 'intro', hasSets: false })).toEqual(['intro', 'intro']);
    });

    it('names only sets in a nested Bard field', () => {
        expect(bardPassages([p(), set('n1'), p()], { handle: 'text', topLevel: false })).toEqual([null, 'n1', null]);
    });

    it('copes with nothing', () => {
        expect(bardPassages(null, { handle: 'c' })).toEqual([]);
    });
});

describe('markTargets', () => {
    const c = (id, extra = {}) => ({ id, parent_id: null, at: '2026-11-30T10:00:00Z', body: '', mentions: [], ref: null, resolved: null, is_new: false, ...extra });
    const ref = (uuid, quote = null, offset = null) => ({ uuid, handle: 'h', quote, offset });

    const comments = [
        c(1, { ref: ref('c:0', 'Wort', 4), is_new: true }),
        c(2, { ref: ref('row1') }),
        c(3, { ref: ref('s1.text:0', 'nested', 0) }),
        c(4, { ref: ref('gone') }),
        c(5),
        c(6, { ref: ref('c:0'), resolved: { at: '2026-11-30T11:00:00Z' } }),
    ];
    const blocks = [
        { uuid: 'c:0', container: 'c' },
        { uuid: 's1', container: 'c' },
        { uuid: 'repl', container: 's1' },
        { uuid: 'row1', container: 'repl' },
        { uuid: 's1.text:0', container: 's1' },
    ];
    const threads = buildThreads(comments, blocks.map((b) => b.uuid));

    it('places open threads on their passage or the nearest one the editor has', () => {
        const targets = markTargets(threads, blocks, new Set(['c:0', 's1']));

        expect([...targets.keys()].sort()).toEqual(['c:0', 's1']);
        expect(targets.get('c:0')).toEqual([{ thread: 1, quote: 'Wort', offset: 4, exact: true, isNew: true }]);
        expect(targets.get('s1').map((t) => [t.thread, t.exact, t.quote])).toEqual([[2, false, null], [3, false, null]]);
    });

    it('drops general, resolved and unplaceable threads', () => {
        const targets = markTargets(threads, blocks, ['s1']);
        expect([...targets.values()].flat().map((t) => t.thread).sort()).toEqual([2, 3]);
        expect(markTargets(threads, blocks, []).size).toBe(0);
    });

    it('survives a container cycle', () => {
        const loop = [{ uuid: 'a', container: 'b' }, { uuid: 'b', container: 'a' }];
        expect(markTargets(buildThreads([c(9, { ref: ref('a') })], ['a']), loop, ['x']).size).toBe(0);
    });
});

describe('publishMarks', () => {
    it('hands the data to every subscriber until it unsubscribes', () => {
        const seen = [];
        const off = subscribeMarks((data) => seen.push(data.threads.length));
        publishMarks({ threads: [1, 2], blocks: [] });
        publishMarks(null);
        off();
        publishMarks({ threads: [1] });
        expect(seen).toEqual([2, 0]);
    });
});

describe('writing from the editor', () => {
    // "Hallo " at 1, "Welt" at 7 (a bold mark), then a new paragraph "Zwei" at 13.
    const pieces = [
        { at: 0, pos: 1, length: 6 },
        { at: 6, pos: 7, length: 4 },
        { at: 10, pos: 13, length: 4 },
    ];
    const text = 'Hallo WeltZwei';

    it('turns a document range into characters of the passage text', () => {
        expect(charRange(pieces, 7, 11)).toEqual([6, 10]);
        expect(charRange(pieces, 3, 15)).toEqual([2, 12]);
        expect(charRange(pieces, 11, 13)).toBeNull();
        expect(charRange([], 1, 5)).toBeNull();
    });

    it('trims the quote and moves the offset with it', () => {
        expect(selectionQuote(text, [5, 10])).toEqual({ quote: 'Welt', offset: 6 });
        expect(selectionQuote(text, [0, 5])).toEqual({ quote: 'Hallo', offset: 0 });
        expect(selectionQuote(text, [5, 6])).toBeNull();
        expect(selectionQuote(text, null)).toBeNull();
    });

    it('hands a target to the registered composer only while there is one', () => {
        const seen = [];
        const off = setComposer((t) => seen.push(t.uuid));
        expect(hasComposer()).toBe(true);
        compose({ uuid: 'a' });
        off();
        compose({ uuid: 'b' });
        expect(hasComposer()).toBe(false);
        expect(seen).toEqual(['a']);
    });

    it('tells every editor about a save', () => {
        let count = 0;
        const off = onEntrySaved(() => count++);
        entrySaved();
        off();
        entrySaved();
        expect(count).toBe(1);
    });
});
