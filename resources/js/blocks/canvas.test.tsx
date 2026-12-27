// @vitest-environment jsdom
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import type { Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, test, vi } from 'vite-plus/test';
import { Canvas } from '@/blocks/canvas';
import type { Pen } from '@/blocks/canvas';
import { MovementScope } from '@/blocks/movement';

vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);

let resized: () => void;
let seen: (entries: { target: Element; isIntersecting: boolean }[]) => void;
vi.stubGlobal(
    'ResizeObserver',
    class {
        constructor(callback: typeof resized) {
            resized = callback;
        }
        observe() {}
        disconnect() {}
    },
);
vi.stubGlobal(
    'IntersectionObserver',
    class {
        constructor(callback: typeof seen) {
            seen = callback;
        }
        observe() {}
        unobserve() {}
    },
);

/** The context of a canvas, where every method is there and does nothing. */
const context = new Proxy({} as Record<string, unknown>, {
    get: (known, name: string) => (known[name] ??= vi.fn()),
});
HTMLCanvasElement.prototype.getContext = () => context as never;

let root: Root;
beforeEach(() => {
    vi.useFakeTimers();
    root = createRoot(document.body.appendChild(document.createElement('div')));
});
afterEach(() => {
    act(() => root.unmount());
    vi.useRealTimers();
    document.body.innerHTML = '';
});

const show = (draw: Parameters<typeof Canvas>[0]['draw'], isStill = false) =>
    act(() =>
        root.render(
            <MovementScope isStill={isStill}>
                <Canvas draw={draw} label="A bar" className="h-64" />
            </MovementScope>,
        ),
    );
const isInView = (isIntersecting: boolean) =>
    act(() =>
        seen([{ target: document.querySelector('canvas')!, isIntersecting }]),
    );
const wait = (time: number) => act(() => vi.advanceTimersByTime(time));

test('the time goes on only while the canvas is in view, and stops with the block', () => {
    const draw = vi.fn();
    show(draw);
    act(resized);
    expect(draw).toHaveBeenLastCalledWith(
        expect.anything(),
        expect.objectContaining({ time: 0 }),
    );

    isInView(true);
    void wait(1000);
    const { time } = draw.mock.lastCall![1];
    expect(time).toBeGreaterThan(0.9);

    isInView(false);
    void wait(1000);
    expect(draw.mock.lastCall![1].time).toBe(time);

    isInView(true);
    void wait(100);
    expect(draw.mock.lastCall![1].time).toBeLessThan(time + 0.2);

    act(() => root.render(null));
    draw.mockClear();
    void wait(1000);
    expect(draw).not.toHaveBeenCalled();
});

test('a page that stands still has one picture', () => {
    const draw = vi.fn();
    show(draw, true);
    act(resized);
    void wait(1000);
    expect(draw).toHaveBeenCalledOnce();
});

test('a block draws with a pen that does not lead to the page', () => {
    let pen: Pen;
    show((given) => (pen = given));
    act(resized);

    pen!.set({
        fillStyle: 'red',
        ...({ filter: 'url(//a.example)' } as object),
    });
    pen!.fillRect(1, 2, 3, 4);

    expect(context.fillStyle).toBe('red');
    expect(context.filter).not.toBe('url(//a.example)');
    expect(context.fillRect).toHaveBeenLastCalledWith(1, 2, 3, 4);
    expect(pen!).not.toHaveProperty('canvas');
    expect(pen!).not.toHaveProperty('drawImage');
});

test('an error in a picture is one of the block', () => {
    const quiet = vi.spyOn(console, 'error').mockImplementation(() => {});
    const draw = vi.fn(() => {
        throw new Error('No picture');
    });
    show(draw);

    expect(() => act(resized)).toThrow('No picture');
    void wait(1000);
    expect(draw).toHaveBeenCalledOnce();
    quiet.mockRestore();
});
