// @vitest-environment jsdom
import { act } from 'react';
import { createRoot, hydrateRoot } from 'react-dom/client';
import type { Root } from 'react-dom/client';
import { renderToString } from 'react-dom/server';
import { afterEach, beforeEach, expect, test, vi } from 'vite-plus/test';
import '@/blocks/components';
import { Blocks, Frame } from '@/blocks/frame';
import type { BlockNode } from '@/blocks/render';

vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);
vi.mock('@inertiajs/react', () => ({
    usePage: () => ({ url: '/', props: { errors: {} }, flash: {} }),
}));

let seen: (entries: { target: Element; isIntersecting: boolean }[]) => void;
const watched = new Set<Element>();
const observers = vi.fn();
vi.stubGlobal(
    'IntersectionObserver',
    class {
        constructor(callback: typeof seen) {
            observers();
            seen = callback;
        }
        observe = (element: Element) => watched.add(element);
        unobserve = (element: Element) => watched.delete(element);
    },
);

let asksForLess = false;
let root: Root;
beforeEach(() => {
    asksForLess = false;
    vi.stubGlobal('matchMedia', () => ({
        matches: asksForLess,
        addEventListener: () => {},
        removeEventListener: () => {},
    }));
});
afterEach(() => {
    act(() => root.unmount());
    document.body.innerHTML = '';
});

const block = (
    type: string,
    props: Record<string, unknown>,
    children: BlockNode[] = [],
): BlockNode => ({ type: `core/${type}`, props, children });
const site = (isStill = false) => (
    <Frame
        header={[]}
        footer={[block('motion-toggle', { playLabel: 'Riprendi' })]}
        images={{}}
        isStill={isStill}
    >
        <Blocks
            blocks={[
                block('section', { reveal: 'rise' }, [
                    block('text', { text: 'Section' }),
                ]),
                block('box', { reveal: 'fade', anchor: 'tile' }, [
                    block('text', { text: 'Box' }),
                ]),
                block('box', {}, [block('text', { text: 'Plain' })]),
            ]}
        />
    </Frame>
);

function open(isStill = false) {
    const page = document.body.appendChild(document.createElement('div'));
    page.innerHTML = renderToString(site(isStill));
    expect(page.innerHTML).not.toMatch(/opacity-0|animate-in/);
    act(() => void (root = hydrateRoot(page, site(isStill))));
}

const box = () => document.getElementById('tile')!;
const button = () => document.querySelector('footer button')! as HTMLElement;
const show = (isIntersecting: boolean, target: Element = box()) =>
    act(() => seen([{ target, isIntersecting }]));

test('what is out of view appears when it comes into view, once, with one observer', () => {
    const wrong = vi.spyOn(console, 'error');
    open();
    expect(watched.size).toBe(2);
    expect(observers).toHaveBeenCalledTimes(1);
    expect(box().className).not.toMatch(/opacity-0|animate-in/);

    show(false);
    expect(box().className).toContain('opacity-0');
    show(true);
    expect(box().className).toContain('animate-in');
    expect(box().className).not.toContain('opacity-0');
    expect(watched.has(box())).toBe(false);

    // The name that React listens to in jsdom, which has no animations.
    act(
        () =>
            void box().dispatchEvent(
                new Event('webkitAnimationEnd', { bubbles: true }),
            ),
    );
    expect(box().className).not.toContain('animate-in');
    expect(wrong).not.toHaveBeenCalled();
});

test('what is in view when the page opens stays as it is', () => {
    open();
    show(true);

    expect(box().className).not.toMatch(/opacity-0|animate-in/);
    expect(watched.has(box())).toBe(false);
});

test('the button stops all movement and shows what waited, and starts it again', () => {
    open();
    show(false);
    expect(button().textContent).toBe('Pause animations');
    // Its name says what a press does, so it has no state of its own.
    expect(button().ariaPressed).toBeNull();
    expect(document.documentElement.dataset.movement).toBeUndefined();

    act(() => button().click());
    expect(button().textContent).toBe('Riprendi');
    expect(document.documentElement.dataset.movement).toBe('paused');
    expect(box().className).not.toContain('opacity-0');
    expect(watched.size).toBe(0);

    act(() => button().click());
    expect(document.documentElement.dataset.movement).toBe('playing');
    expect(box().className).not.toContain('opacity-0');
    expect(watched.size).toBe(2);
});

test('it starts paused for who asked the system for less movement', () => {
    asksForLess = true;
    open();
    expect(button().textContent).toBe('Riprendi');
    expect(watched.size).toBe(0);

    act(() => button().click());
    expect(button().textContent).toBe('Pause animations');
    expect(watched.size).toBe(2);
});

test('nothing moves by itself while the builder changes the page, or in an example', () => {
    open(true);
    expect(watched.size).toBe(0);
    act(() => root.unmount());

    const example = document.body.appendChild(document.createElement('div'));
    act(() => {
        root = createRoot(example);
        root.render(<Blocks blocks={[block('section', { reveal: 'rise' })]} />);
    });
    expect(watched.size).toBe(0);
});

test('a page glides after a press on a link to a part of it, and at no other time', () => {
    vi.useFakeTimers();
    const { documentElement } = document;
    const press = (href: string) => {
        const link = box().appendChild(document.createElement('a'));
        link.href = href;
        link.addEventListener('click', (event) => event.preventDefault());
        link.click();
    };
    open();

    expect(documentElement.dataset.gliding).toBeUndefined();
    press('/another#tile');
    press(location.pathname);
    expect(documentElement.dataset.gliding).toBeUndefined();

    press('#tile');
    expect(documentElement.dataset.gliding).toBe('');
    // Back is at its place at once.
    vi.advanceTimersByTime(1000);
    expect(documentElement.dataset.gliding).toBeUndefined();
    vi.useRealTimers();
});
