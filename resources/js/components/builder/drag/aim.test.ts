import { expect, test } from 'vite-plus/test';
import { aimAt } from '@/components/builder/drag/aim';
import type { ChartItem, Holder } from '@/components/builder/drag/aim';

const box = (left: number, top: number, width: number, height: number) => ({
    left,
    top,
    width,
    height,
});

const leaf = (
    index: number,
    name: string,
    place: ReturnType<typeof box>,
    more: Partial<ChartItem> = {},
): ChartItem => ({
    id: name,
    index,
    name,
    title: name,
    box: place,
    inside: null,
    isComposite: false,
    ...more,
});

const holder = (
    id: string | undefined,
    place: ReturnType<typeof box>,
    items: ChartItem[],
    more: Partial<Holder> = {},
): Holder => ({
    id,
    title: id ?? 'Page',
    takes: ['*'],
    box: place,
    content: place,
    isRow: false,
    items,
    ...more,
});

const container = (index: number, inside: Holder) =>
    leaf(index, inside.title, inside.box, { inside });

// A section with a title and a grid of two rows, a hero, and an empty section.
const grid = holder(
    'Grid',
    box(100, 100, 600, 220),
    [
        leaf(0, 'A', box(100, 100, 290, 100)),
        leaf(1, 'B', box(410, 100, 290, 100)),
        // One is missing on the chart: it is the one that moves.
        leaf(3, 'D', box(100, 220, 290, 100)),
    ],
    { isRow: true, takes: ['core/text', 'core/card'] },
);
const page = holder(undefined, box(0, 0, 800, 1000), [
    container(
        0,
        holder('Section', box(0, 0, 800, 400), [
            leaf(0, 'Title', box(100, 40, 600, 40)),
            container(1, grid),
        ]),
    ),
    leaf(1, 'Hero', box(0, 400, 800, 300), { isComposite: true }),
    container(2, holder('Empty', box(0, 700, 800, 300), [])),
]);

const text = { type: 'core/text', title: 'Text', isSection: false };
const at = (x: number, y: number, dragged = text) =>
    aimAt(page, { x, y }, dragged);

test('a block goes to the nearest gap of the container under it', () => {
    expect(at(400, 88)).toMatchObject({
        spot: { parentId: 'Section', index: 1 },
        where: 'In Section, between Title and Grid',
        line: { left: 0, top: 88, width: 800, height: 4 },
    });
    expect(at(400, 45)).toMatchObject({
        spot: { parentId: 'Section', index: 0 },
        where: 'In Section, before Title',
    });
});

test('blocks beside each other are aimed at from the side, in the row under it', () => {
    expect(at(380, 150)).toMatchObject({
        spot: { parentId: 'Grid', index: 1 },
        line: { left: 398, top: 100, width: 4, height: 100, isUpright: true },
    });
    // The position counts the block that is not on the chart.
    expect(at(690, 150)).toMatchObject({ at: 2, spot: { index: 3 } });
    expect(at(120, 260)).toMatchObject({ spot: { index: 3 } });
    expect(at(600, 260)).toMatchObject({
        spot: { index: 4 },
        where: 'In Grid, after D',
    });
});

test('the edge of a container is the place beside it', () => {
    expect(at(400, 105)).toMatchObject({
        spot: { parentId: 'Section', index: 1 },
    });
    expect(at(400, 315)).toMatchObject({
        spot: { parentId: 'Section', index: 2 },
    });
    expect(at(400, 5)).toMatchObject({
        spot: { parentId: undefined, index: 0 },
        where: 'In a new section of the page',
    });
});

test('a block outside a section stays there in a header', () => {
    const text = {
        type: 'core/text',
        title: 'Text',
        isSection: false,
        root: 'header' as const,
    };

    expect(at(400, 5, text)).toMatchObject({
        spot: { parentId: undefined, index: 0 },
        where: 'In the header, before Section',
    });
    expect(at(900, 100, text)).toEqual({ refusal: 'Drop it in the header' });
});

test('between two columns a block goes into the nearest, and a new column between them', () => {
    const columns = holder(
        'Columns',
        box(100, 100, 600, 100),
        [
            container(0, holder('Left', box(100, 100, 290, 100), [])),
            container(
                1,
                holder('Right', box(410, 100, 290, 100), [
                    leaf(0, 'Text', box(410, 100, 290, 40)),
                ]),
            ),
        ],
        { isRow: true, isColumns: true },
    );
    const page = holder(undefined, box(0, 0, 800, 400), [
        container(
            0,
            holder('Section', box(0, 0, 800, 400), [container(0, columns)]),
        ),
    ]);
    const drop = (x: number, type = 'core/text') =>
        aimAt(page, { x, y: 170 }, { type, title: 'It', isSection: false });

    expect(drop(395)).toMatchObject({ spot: { parentId: 'Left', index: 0 } });
    expect(drop(405)).toMatchObject({ spot: { parentId: 'Right', index: 1 } });
    // Its edge is no way out of the column either.
    expect(drop(412)).toMatchObject({ spot: { parentId: 'Right' } });
    expect(drop(400, 'core/box')).toMatchObject({
        spot: { parentId: 'Columns', index: 1 },
        where: 'In Columns, between Left and Right',
    });
    // Above them it is beside the grid.
    expect(
        aimAt(page, { x: 400, y: 105 }, { ...text, isSection: false }),
    ).toMatchObject({ spot: { parentId: 'Section', index: 0 } });
});

test('an empty container takes the first block', () => {
    expect(at(400, 850)).toMatchObject({
        spot: { parentId: 'Empty', index: 0 },
        line: null,
        where: 'In Empty',
    });
});

test('a section goes between the sections, wherever it is held', () => {
    const hero = { type: 'core/hero', title: 'Hero', isSection: true };

    expect(at(380, 150, hero)).toMatchObject({
        spot: { parentId: undefined, index: 0 },
        where: 'On the page, before Section',
    });
    expect(at(380, 380, hero)).toMatchObject({
        spot: { parentId: undefined, index: 1 },
        where: 'On the page, between Section and Hero',
    });
});

test('a refusal says why', () => {
    expect(at(400, 550)).toMatchObject({
        refusal: 'Hero is ready-made: nothing goes inside',
    });
    expect(at(400, 420)).toMatchObject({
        spot: { parentId: undefined, index: 1 },
    });
    expect(
        at(200, 150, { type: 'core/box', title: 'Box', isSection: false }),
    ).toMatchObject({ refusal: 'Grid does not take Box' });
    expect(at(900, 100)).toEqual({ refusal: 'Drop it on the page' });
});
