import { expect, test, vi } from 'vite-plus/test';
import type { BlockInstance, BlockType } from '@/components/blocks/tree';
import {
    fitting,
    hold,
    pasteSpot,
    separate,
    styleOf,
    withStyle,
} from '@/components/builder/clipboard';
import { movesOf } from '@/components/builder/document';
import { aimInRows } from '@/components/builder/drag/rows';
import { commandOf } from '@/components/builder/keys';

const block = (
    id: string,
    type: string,
    children: BlockInstance[] = [],
): BlockInstance => ({
    id,
    type: `core/${type}`,
    version: 1,
    props: {},
    children,
});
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
    type('row', { children: ['core/button'] }),
    type('text'),
    type('button'),
];
const blocks = [
    block('s', 'section', [
        block('a', 'text'),
        block('empty', 'box'),
        block('r', 'row', [block('b', 'button')]),
    ]),
    block('t', 'section'),
];

test('a copy goes after the selection, into an empty container, and never where it is refused', () => {
    const spot = (selected: string | null, copied: string) =>
        pasteSpot(blocks, selected, block('new', copied), catalogue);

    expect(spot('a', 'text')).toEqual({ parentId: 's', index: 1 });
    expect(spot('empty', 'text')).toEqual({ parentId: 'empty', index: 0 });
    expect(spot('a', 'section')).toEqual({ parentId: undefined, index: 1 });
    expect(spot(null, 'text')).toEqual({ parentId: undefined, index: 2 });
    expect(spot('b', 'text')).toBeUndefined();
    expect(
        pasteSpot(blocks, null, block('new', 'text'), catalogue, 'header'),
    ).toEqual({ parentId: 't', index: 0 });
});

test('a copy goes into the selected column, and a box beside it', () => {
    const columns = [
        block('g', 'grid', [
            block('one', 'box', [block('a', 'text')]),
            block('two', 'box'),
        ]),
    ];
    const types = [...catalogue, type('grid', { children: ['*'] })];
    const spot = (copied: string) =>
        pasteSpot(columns, 'one', block('new', copied), types);

    expect(spot('text')).toEqual({ parentId: 'one', index: 1 });
    expect(spot('box')).toEqual({ parentId: 'g', index: 1 });
});

test('a copied style takes only the choices that the other block has', () => {
    const look = (tones: string[]): BlockType =>
        type('text', {
            props: {
                type: 'object',
                required: ['level'],
                properties: {
                    level: { type: 'integer', enum: [1, 2] },
                    tone: { type: 'string', enum: tones },
                    size: { type: 'string', enum: ['s', 'l'] },
                },
            },
        });
    const from = {
        ...block('a', 'text'),
        props: { level: 1, tone: 'muted' },
    };
    const style = styleOf(from, look(['muted']));

    expect(style).toEqual({ tone: 'muted', size: undefined });
    expect(fitting(style, look(['loud']))).toEqual(['size']);
    expect(withStyle({ level: 2, size: 'l' }, style, look(['muted']))).toEqual({
        level: 2,
        tone: 'muted',
    });
});

test('a block moves with the keys only to where it is taken', () => {
    const of = (id: string) => movesOf(blocks, id, catalogue)!;

    expect(of('a').up).toBeUndefined();
    expect(of('a').into).toBeUndefined();
    expect(of('a').down![0].children.map(({ id }) => id)).toEqual([
        'empty',
        'a',
        'r',
    ]);
    expect(of('b').out![0].children.map(({ id }) => id)).toEqual([
        'a',
        'empty',
        'r',
        'b',
    ]);
});

test('a row of the navigator has a place above, one inside and one below', () => {
    const rows = ['s', 'a', 'empty', 'r', 'b', 't'].map((id, index) => ({
        id,
        depth: 0,
        top: index * 10,
        height: 10,
        isOpen: ['s', 'r'].includes(id),
    }));
    const aim = (y: number, id: string, name: string) =>
        aimInRows(
            rows,
            y,
            {
                id,
                type: `core/${name}`,
                title: name,
                isSection: name === 'section',
            },
            blocks,
            catalogue,
        );

    expect(aim(21, 'a', 'text')).toMatchObject({
        spot: { parentId: 's', index: 1 },
    });
    expect(aim(25, 'a', 'text')).toMatchObject({
        spot: { parentId: 'empty', index: 0 },
        mark: { side: 'in' },
    });
    expect(aim(9, 'b', 'button')).toMatchObject({
        spot: { parentId: 's', index: 0 },
    });
    expect(aim(35, 'a', 'text')).toHaveProperty('refusal');
    expect(aim(15, 's', 'section')).toHaveProperty('refusal');
    expect(aim(99, 'a', 'text')).toMatchObject({
        spot: { parentId: undefined, index: 2 },
    });
});

test('a row between two columns says that the block goes beside them', () => {
    const page = [
        block('s', 'section', [
            block('g', 'grid', [block('one', 'box'), block('two', 'box')]),
        ]),
    ];
    const types = [...catalogue, type('grid', { children: ['*'] })];
    const rows = ['s', 'g', 'one', 'two'].map((id, index) => ({
        id,
        depth: index,
        top: index * 10,
        height: 10,
        isOpen: true,
    }));
    const drop = (name: string) =>
        aimInRows(
            rows,
            31,
            {
                id: undefined,
                type: `core/${name}`,
                title: name,
                isSection: false,
            },
            page,
            types,
        );

    expect(drop('text')).toMatchObject({
        spot: { parentId: 'g', index: 1 },
        where: 'In grid, beside its columns, between box and box',
    });
    expect(drop('box')).toMatchObject({
        where: 'In grid, between box and box',
    });
});

test('a key with another one held down is another command, or none', () => {
    const none = {
        altKey: false,
        shiftKey: false,
        ctrlKey: false,
        metaKey: false,
    };
    const command = (key: string, held = {}) =>
        commandOf({ ...none, key, ...held });

    expect(command('z', { metaKey: true })).toBe('undo');
    expect(command('Z', { ctrlKey: true, shiftKey: true })).toBe('redo');
    // Ctrl, Shift and C open the tools of the browser.
    expect(command('C', { ctrlKey: true, shiftKey: true })).toBeUndefined();
    expect(command('ArrowLeft', { altKey: true })).toBe('out');
    expect(command('F10', { shiftKey: true })).toBe('menu');
    expect(command('F10')).toBeUndefined();
    expect(command('d')).toBeUndefined();
});

test('a copied block is there after the page is loaded again', async () => {
    const kept = new Map<string, string>();
    vi.stubGlobal('sessionStorage', {
        getItem: (key: string) => kept.get(key) ?? null,
        setItem: (key: string, value: string) => kept.set(key, value),
    });
    hold({ block: blocks[0] });

    vi.resetModules();
    const again = await import('@/components/builder/clipboard');
    expect(again.copied().block).toEqual(blocks[0]);
});

test('a composite that is taken apart stays in its place, and each part in that of the tree', () => {
    const drawing = { nodes: [], style: '', slots: ['menu', ''] };
    const types = [
        ...catalogue,
        type('places', { kind: 'markup', children: ['*'], drawing }),
        type('pair', {
            kind: 'composite',
            tree: {
                type: 'core/places',
                props: {},
                children: [
                    {
                        type: 'core/text',
                        slot: 'menu',
                        props: {},
                        children: [],
                    },
                ],
            },
        }),
    ];
    const pair = { ...block('p', 'pair'), slot: 'menu' };
    const made = separate(
        [block('s', 'section', [block('around', 'places', [pair])])],
        'p',
        types,
    )!;
    const [parts] = made.blocks[0].children[0].children;

    expect([parts.type, parts.slot]).toEqual(['core/places', 'menu']);
    expect(parts.children[0].slot).toBe('menu');

    const [section] = separate(
        [block('p', 'pair')],
        'p',
        types,
        'page',
        true,
    )!.blocks;
    expect(section.props).toEqual({ width: 'bleed' });
});
