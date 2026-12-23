import { expect, test } from 'vite-plus/test';
import type { BlockInstance, BlockType } from '@/components/blocks/tree';
import {
    changedPath,
    moveTo,
    movesOf,
    place,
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
    share_image: '',
    noindex: false,
    layout: 'template',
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

    expect(startBlock(list).props).toEqual({ items: ['', ''] });
    expect(startBlock(heading).props).toMatchObject({ level: 2 });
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
