import { expect, test } from 'vite-plus/test';
import { placeBlockBar } from '@/components/builder/overlay';

const bar = { width: 200, height: 32 };
const view = { left: 0, top: 0, width: 1000, height: 800 };
const box = (left: number, top: number, width: number, height: number) => ({
    left,
    top,
    width,
    height,
});
const line = (...sides: Parameters<typeof box>) => ({
    ...box(...sides),
    weight: 1,
});
const place = (
    block: ReturnType<typeof box>,
    others: ReturnType<typeof box>[] = [],
    texts: ReturnType<typeof line>[] = [],
    seen = view,
) => placeBlockBar(bar, block, seen, 1000, others, texts);

test('the bar is over the block when nothing else is there', () => {
    const block = box(100, 200, 800, 120);

    expect(place(block)).toEqual({ left: 100, top: 162, isCorner: false });
    // Something on the left only.
    expect(place(block, [box(100, 100, 300, 90)])).toMatchObject({
        left: 700,
        top: 162,
    });
});

test('it goes inside its own block and never on the one above or below', () => {
    const block = box(100, 200, 800, 120);
    const others = [box(100, 100, 800, 90), box(100, 330, 800, 90)];

    expect(place(block, others)).toEqual({
        left: 692,
        top: 208,
        isCorner: true,
    });
    // At the top of the canvas.
    expect(place(box(100, 0, 800, 120), [others[1]])).toMatchObject({ top: 8 });
    // Where it hides less of what the block says.
    expect(place(block, others, [line(600, 210, 300, 24)])).toMatchObject({
        left: 108,
    });
});

test('it stays on a block that is lower or narrower than it', () => {
    const text = box(100, 200, 800, 24);

    expect(
        place(text, [box(100, 140, 800, 48), box(100, 240, 800, 24)]),
    ).toMatchObject({ left: 692, top: 196 });

    const narrow = box(300, 200, 150, 300);
    expect(place(narrow, [box(100, 140, 800, 48)])).toMatchObject({
        left: 300,
        top: 208,
    });
});

test('it is beside a small block that it would cover', () => {
    const button = box(100, 200, 120, 36);
    const above = box(100, 140, 800, 48);

    expect(place(button, [above])).toMatchObject({ left: 228, top: 202 });
    // Another button is there.
    const next = box(240, 200, 120, 36);
    expect(place(button, [above, next])).toEqual({
        left: 100,
        top: 242,
        isCorner: false,
    });
    // And something under it: then it starts on its own block.
    expect(place(button, [above, next, box(100, 244, 800, 48)])).toMatchObject({
        left: 100,
        top: 202,
        isCorner: true,
    });
});

test('it goes under a narrow column when inside it would run over the next one', () => {
    const column = box(100, 200, 150, 300);
    const above = box(100, 140, 800, 48);

    expect(place(column, [above, box(274, 200, 150, 300)])).toMatchObject({
        left: 100,
        top: 506,
    });
});

test('it goes along with the window over a tall block, to its end', () => {
    const block = box(0, 0, 1000, 2000);

    expect(place(block, [], [], { ...view, top: 500 })).toMatchObject({
        top: 508,
    });
    expect(place(block, [], [], { ...view, top: 1990 })).toMatchObject({
        top: 1960,
    });
});
