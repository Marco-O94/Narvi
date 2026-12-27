import { expect, test } from 'vite-plus/test';
import { locate } from '@/components/blocks/tree';
import type { BlockInstance, BlockType } from '@/components/blocks/tree';
import {
    arrange,
    changedPath,
    insideOf,
    losesContent,
    losesSection,
    moveTo,
    movesOf,
    place,
    placeOf,
    setProps,
    spotFor,
    startBlock,
} from '@/components/builder/document';
import type { PageDocument } from '@/components/builder/document';
import { reduce, startState } from '@/components/builder/use-builder';
import type { BuilderAction } from '@/components/builder/use-builder';

const block = (
    id: string,
    type: string,
    children: BlockInstance[] = [],
    props = {},
): BlockInstance => ({ id, type: `core/${type}`, version: 1, props, children });

const type = (name: string, more: Partial<BlockType> = {}): BlockType => ({
    type: `core/${name}`,
    version: 1,
    kind: 'primitive',
    title: name,
    description: '',
    props: { type: 'object', properties: {} },
    children: [],
    ...more,
});

const catalogue = [
    type('section', { children: ['*'] }),
    type('box', { children: ['*'] }),
    type('text'),
    type('hero', {
        kind: 'composite',
        tree: { type: 'core/section', props: {}, children: [] },
    }),
];

const page = (blocks: BlockInstance[]): PageDocument => ({
    title: 'A',
    path: '/a',
    description: '',
    seo_title: '',
    share_image: '',
    noindex: false,
    layout: 'template',
    appearance: 'auto',
    theme: null,
    blocks,
});

const write =
    (id: string, text: string) =>
    (doc: PageDocument): PageDocument => ({
        ...doc,
        blocks: setProps(doc.blocks, id, (props) => ({ ...props, text })),
    });

const start = startState(
    page([block('s', 'section', [block('a', 'text'), block('b', 'text')])]),
);

const run = (...actions: BuilderAction[]) => actions.reduce(reduce, start);

const change = (text: string, at: number, key?: string): BuilderAction => ({
    type: 'change',
    label: 'Write',
    edit: write('a', text),
    key,
    at,
});

test('letters that follow each other are one step, and a pause starts another', () => {
    const typed = run(
        change('a', 0, 'a/text'),
        change('ab', 1000, 'a/text'),
        change('abc', 2100, 'a/text'),
    );

    expect(typed.past).toHaveLength(1);
    expect(reduce(typed, change('abcd', 9000, 'a/text')).past).toHaveLength(2);
    expect(reduce(typed, change('abcd', 2200, 'a/other')).past).toHaveLength(2);
    expect(reduce(typed, change('abcd', 2200)).past).toHaveLength(2);
});

test('undo and redo bring back the page and what was selected', () => {
    const removed = run(
        { type: 'select', id: 'a' },
        {
            type: 'change',
            label: 'Delete',
            edit: (doc) => ({ ...doc, blocks: [] }),
            at: 0,
        },
    );

    expect(removed.selected).toBeNull();

    const undone = reduce(removed, { type: 'undo' });

    expect(undone.doc).toBe(start.doc);
    expect(undone.selected).toBe('a');
    expect(reduce(undone, { type: 'redo' }).doc.blocks).toEqual([]);
    expect(reduce(undone, change('new', 1)).future).toEqual([]);
    expect(reduce(start, { type: 'undo' })).toBe(start);
});

test('a jump goes many steps at once, and no further than there are', () => {
    const steps = [change('a', 0), change('b', 9000), change('c', 18000)];
    const text = (state: ReturnType<typeof run>) =>
        state.doc.blocks[0].children[0].props.text;

    expect(text(run(...steps, { type: 'jump', by: -2 }))).toBe('a');
    expect(
        text(run(...steps, { type: 'jump', by: -3 }, { type: 'jump', by: 2 })),
    ).toBe('b');
    expect(run(...steps, { type: 'jump', by: -9 }).doc).toBe(start.doc);
});

test('a change that changes nothing is no step, and the oldest steps go', () => {
    expect(
        run({
            type: 'change',
            label: 'None',
            edit: (doc) => ({ ...doc }),
            at: 0,
        }).past,
    ).toEqual([]);

    const many = run(
        ...Array.from({ length: 40 }, (_, index) => change(`${index}`, index)),
    );

    expect(many.past).toHaveLength(30);
    expect(many.past[0].label).toBe('Write');
});

test('a change copies only the way to its block', () => {
    const other = block('t', 'section', [block('c', 'text')]);
    const doc = page([start.doc.blocks[0], other]);
    const next = write('a', 'x')(doc);

    expect(next.blocks[1]).toBe(other);
    expect(next.blocks[0].children[1]).toBe(doc.blocks[0].children[1]);
    expect(next.blocks[0].children[0]).not.toBe(doc.blocks[0].children[0]);
});

test('a block that comes to the page gets a section, and a section or a hero does not', () => {
    const put = (name: string) =>
        place(
            [],
            block('x', name),
            { parentId: undefined, index: 0 },
            catalogue,
        );

    expect(put('text')).toMatchObject([
        { id: 'section-x', type: 'core/section', children: [{ id: 'x' }] },
    ]);
    expect(put('hero')).toMatchObject([{ id: 'x' }]);
    expect(put('section')).toMatchObject([{ id: 'x' }]);
});

test('a new block between the sections of a header gets one, and beside a bare block it does not', () => {
    const put = (blocks: BlockInstance[], parentId?: string) =>
        place(
            blocks,
            block('x', 'text'),
            { parentId, index: 0 },
            catalogue,
            'header',
        );
    const wrapped = {
        id: 'section-x',
        type: 'core/section',
        children: [{ id: 'x' }],
    };
    const section = block('s', 'section');

    expect(put([])).toMatchObject([wrapped]);
    expect(put([section])).toMatchObject([wrapped, { id: 's' }]);
    expect(put([section], 's')).toMatchObject([
        { id: 's', children: [{ id: 'x' }] },
    ]);
    expect(put([block('a', 'text')])).toMatchObject([{ id: 'x' }, { id: 'a' }]);
});

test('a move takes the block to where the page shows it', () => {
    const blocks = [
        block('s', 'section', [
            block('a', 'text'),
            block('b', 'text'),
            block('c', 'text'),
        ]),
        block('t', 'section', [block('d', 'text')]),
    ];
    const ids = (list: BlockInstance[]): unknown =>
        list.map(({ id, children }) =>
            children.length ? [id, ids(children)] : id,
        );
    const to = (id: string, parentId: string | undefined, index: number) =>
        moveTo(blocks, id, { parentId, index }, catalogue);

    expect(ids(to('a', 's', 3))).toEqual([
        ['s', ['b', 'c', 'a']],
        ['t', ['d']],
    ]);
    expect(ids(to('c', 's', 0))).toEqual([
        ['s', ['c', 'a', 'b']],
        ['t', ['d']],
    ]);
    // The plain section that it leaves empty goes with it.
    expect(ids(to('d', 's', 1))).toEqual([['s', ['a', 'd', 'b', 'c']]]);
    // The only block of a section takes its section along.
    expect(ids(to('d', undefined, 0))).toEqual([
        ['t', ['d']],
        ['s', ['a', 'b', 'c']],
    ]);
    expect(ids(to('a', undefined, 2))).toEqual([
        ['s', ['b', 'c']],
        ['t', ['d']],
        ['section-a', ['a']],
    ]);
    // Its own place, and inside itself.
    expect(to('a', 's', 1)).toBe(blocks);
    expect(to('s', 's', 0)).toBe(blocks);
});

test('a block goes in the same place of a markup block as the one before it', () => {
    const at = (id: string, slot?: string): BlockInstance => ({
        ...block(id, 'text'),
        ...(slot && { slot }),
    });
    const blocks = [
        block('r', 'section', [
            block('d', 'box', [at('a', 'menu'), at('b', 'menu'), at('c')]),
        ]),
        block('s', 'section', [at('e')]),
    ];
    const slots = (list: BlockInstance[]) =>
        list[0].children[0].children.map(({ id, slot }) => [id, slot]);
    const to = (id: string, parentId: string, index: number) =>
        moveTo(blocks, id, { parentId, index }, catalogue);

    expect(slots(to('c', 'd', 1))).toEqual([
        ['a', 'menu'],
        ['c', 'menu'],
        ['b', 'menu'],
    ]);
    expect(slots(to('e', 'd', 0))[0]).toEqual(['e', 'menu']);
    expect(slots(to('a', 'd', 3))[2]).toEqual(['a', undefined]);
    // What it leaves has no such place.
    expect(locate(to('a', 's', 1), 'a')!.block).not.toHaveProperty('slot');
});

test('a section that a move takes away is noticed, and one that stays is not', () => {
    const blocks = [
        block('s', 'section', [block('a', 'text')]),
        block('t', 'section', [block('b', 'text'), block('c', 'text')]),
    ];
    const isLost = (id: string, parentId: string | undefined, index = 0) =>
        losesSection(
            blocks,
            moveTo(blocks, id, { parentId, index }, catalogue),
        );

    expect(isLost('a', 't')).toBe(true);
    expect(isLost('b', 's')).toBe(false);
    // The section itself goes there, with its block.
    expect(isLost('a', undefined, 2)).toBe(false);
});

test('each container has a place of its own in words', () => {
    const types = [...catalogue, type('grid', { children: ['*'] })];
    const names = (
        siblings: BlockInstance[],
        parent?: Parameters<typeof placeOf>[3],
    ): (string | undefined)[] =>
        siblings.flatMap((block, index) => {
            const place = placeOf(siblings, index, types, parent);

            return [
                place,
                ...names(block.children, { type: block.type, place }),
            ];
        });

    expect(
        names([
            block('s', 'section', [
                block('g', 'grid', [block('x', 'box'), block('a', 'text')]),
                block('h', 'grid'),
            ]),
            block('t', 'section', [block('y', 'box')]),
        ]),
    ).toEqual([
        'section 1 of 2',
        'grid 1 of 2, section 1 of 2',
        'column 1 of 2, grid 1 of 2, section 1 of 2',
        undefined,
        'grid 2 of 2, section 1 of 2',
        'section 2 of 2',
        'box, section 2 of 2',
    ]);
});

test('a click in the library adds beside the selection, or inside a container', () => {
    const blocks = [
        block('s', 'section', [block('x', 'box', [block('a', 'text')])]),
        block('t', 'section'),
    ];
    const spot = (selected: string | null, name: string) =>
        spotFor(blocks, selected, `core/${name}`, catalogue);

    expect(spot(null, 'text')).toEqual({ parentId: undefined, index: 2 });
    expect(spot('a', 'text')).toEqual({ parentId: 'x', index: 1 });
    expect(spot('x', 'text')).toEqual({ parentId: 'x', index: 1 });
    expect(spot('a', 'hero')).toEqual({ parentId: undefined, index: 1 });
    expect(spot('gone', 'text')).toEqual({ parentId: undefined, index: 2 });
});

test('a block that comes to a grid with columns goes into one of them, and out of one it leaves the grid', () => {
    const types = [...catalogue, type('grid', { children: ['*'] })];
    const page = (...columns: BlockInstance[]) => [
        block('s', 'section', [
            block('g', 'grid', columns),
            block('t', 'text'),
        ]),
    ];
    const full = (id: string) => block(id, 'box', [block(`in-${id}`, 'text')]);
    const click = (blocks: BlockInstance[], name: string) =>
        spotFor(blocks, 'g', `core/${name}`, types);

    // The first that is empty, or the last.
    expect(click(page(full('x'), block('y', 'box')), 'text')).toEqual({
        parentId: 'y',
        index: 0,
    });
    expect(click(page(full('x'), full('y')), 'text')).toEqual({
        parentId: 'y',
        index: 1,
    });
    // One more column, and a grid of other blocks.
    expect(click(page(full('x'), full('y')), 'box')).toEqual({
        parentId: 'g',
        index: 2,
    });
    expect(click(page(full('x'), block('a', 'text')), 'text')).toEqual({
        parentId: 'g',
        index: 2,
    });

    const blocks = page(full('x'), full('y'));
    const ids = (id: string, blocks: BlockInstance[] | undefined) =>
        locate(blocks!, id)!.block.children.map(({ id }) => id);
    const { into } = movesOf(blocks, 't', types);
    expect(ids('g', into)).toEqual(['x', 'y']);
    expect(ids('y', into)).toEqual(['in-y', 't']);
    const { out } = movesOf(blocks, 'in-x', types);
    expect(ids('g', out)).toEqual(['x', 'y']);
    expect(ids('s', out)).toEqual(['g', 'in-x', 't']);
});

test('with nothing selected a block goes into the last section of a header, and under the ones of a page', () => {
    const more = [...catalogue, type('stack', { children: ['*'] })];
    const spot = (
        blocks: BlockInstance[],
        name = 'text',
        root: 'page' | 'header' = 'header',
    ) => spotFor(blocks, null, `core/${name}`, more, root);
    const end = (index: number) => ({ parentId: undefined, index });
    const bar = block('s', 'section', [
        block('x', 'box', [block('a', 'text')]),
    ]);

    expect(spot([bar])).toEqual({ parentId: 's', index: 1 });
    expect(spot([bar], 'hero')).toEqual(end(1));
    expect(spot([bar], 'text', 'page')).toEqual(end(1));
    // The last one that takes it.
    expect(spot([bar, block('t', 'text')])).toEqual({
        parentId: 's',
        index: 1,
    });
    expect(spot([block('t', 'text')])).toEqual(end(1));
    expect(spot([])).toEqual(end(0));
    // A stack that is all a section holds is its row.
    expect(
        spot([
            block('s', 'section', [block('r', 'stack', [block('a', 'text')])]),
        ]),
    ).toEqual({ parentId: 'r', index: 1 });
});

test('the content of a tab goes with its label', () => {
    const more = [...catalogue, type('stack', { children: ['*'] })];
    const tabs = (...children: BlockInstance[]) =>
        block('t', 'tabs', children, { labels: ['A', 'B', 'C'] });
    const after = (from: BlockInstance, order: number[], name = 'labels') =>
        arrange([from], 't', { name, order }, {}, more)[0].children.map(
            ({ id, type, children }) =>
                ['a', 'b', 'c', 'd'].includes(id)
                    ? id
                    : `${type}(${children.map(({ id }) => id).join('')})`,
        );
    const [a, b, c, d] = ['a', 'b', 'c', 'd'].map((id) => block(id, 'text'));

    expect(after(tabs(a, b, c), [1, 2, 0])).toEqual(['b', 'c', 'a']);
    expect(after(tabs(a, b, c), [0, 2])).toEqual(['a', 'c']);
    expect(after(tabs(a, b, c), [0, -1, 1, 2])).toEqual([
        'a',
        'core/stack()',
        'b',
        'c',
    ]);
    // The last label shows what is left over: it stays with it.
    expect(after(tabs(a, b, c, d), [1, 0, 2])).toEqual(['b', 'a', 'c', 'd']);
    expect(after(tabs(a, b, c, d), [2, 0, 1])).toEqual([
        'core/stack(cd)',
        'a',
        'b',
    ]);
    // A label without a content gets an empty one, or the next ones would move to it.
    expect(after(tabs(a), [2, 1, 0])).toEqual([
        'core/stack()',
        'core/stack()',
        'a',
    ]);
    // Another list, and another block.
    expect(after(tabs(a, b), [1, 0], 'items')).toEqual(['a', 'b']);
    expect(after({ ...tabs(a, b), type: 'core/box' }, [1, 0])).toEqual([
        'a',
        'b',
    ]);

    const empty = tabs(a, block('e', 'stack'));
    expect(insideOf(empty)).toEqual({ parentId: 'e', index: 0 });
    expect(insideOf(tabs(a, b))).toEqual({ parentId: 't', index: 2 });
    expect(losesContent(empty, tabs(a))).toBe(false);
    expect(losesContent(empty, tabs())).toBe(true);
});

test('a new block has something to write in', () => {
    const list = type('list', {
        props: {
            type: 'object',
            required: ['items'],
            properties: {
                items: {
                    type: 'array',
                    items: { type: 'string' },
                    minItems: 2,
                },
            },
        },
    });
    const heading = type('heading', {
        props: {
            type: 'object',
            required: ['text', 'level'],
            properties: {
                text: { type: 'string' },
                level: { type: 'integer', enum: [1, 2, 3] },
            },
        },
    });

    expect(startBlock(list, []).props).toEqual({ items: ['', ''] });
    expect(startBlock(heading, []).props).toMatchObject({ level: 2 });

    const tabs = type('tabs', {
        children: ['*'],
        props: {
            type: 'object',
            required: ['labels'],
            properties: {
                labels: {
                    type: 'array',
                    items: { type: 'string' },
                    minItems: 2,
                },
            },
        },
    });
    expect(
        startBlock(tabs, [type('stack')]).children.map(({ type }) => type),
    ).toEqual(['core/stack', 'core/stack']);
});

test('a section never goes into the one above', () => {
    const blocks = [block('s', 'section'), block('t', 'section')];

    expect(movesOf(blocks, 't', catalogue).into).toBeUndefined();
    expect(movesOf(blocks, 't', catalogue).up).toBeDefined();
});

test('the place of a change in the props is known only when it is one', () => {
    const one = { text: 'a' };
    const two = { text: 'b' };
    const props = { items: [one, two], style: 'dash' };

    expect(changedPath(props, { ...props, style: 'dot' })).toBe('style');
    expect(changedPath(props, { items: props.items })).toBe('style');
    expect(changedPath(props, { ...props, items: [one, { text: 'c' }] })).toBe(
        'items/1/text',
    );

    // Added, removed and moved.
    for (const items of [[one, two, one], [two], [one], [two, one]]) {
        expect(changedPath(props, { ...props, items })).toBeUndefined();
    }
});

test('on a blank page a drawing that goes to the page keeps its edges', () => {
    const types = [...catalogue, type('drawing', { kind: 'markup' })];
    const bleed = block(
        's',
        'section',
        [block('a', 'drawing'), block('b', 'drawing')],
        { width: 'bleed' },
    );
    const spot = { parentId: undefined, index: 1 };

    expect(moveTo([bleed], 'b', spot, types, 'page', true)[1]).toMatchObject({
        props: { width: 'bleed' },
        children: [{ id: 'b' }],
    });
    expect(moveTo([bleed], 'b', spot, types)[1].props).toEqual({});
    expect(
        movesOf([bleed], 'b', types, 'page', true).out!.at(-1)!.props,
    ).toEqual({ width: 'bleed' });
});
