// @vitest-environment jsdom
import { act } from 'react';
import { createRoot, hydrateRoot } from 'react-dom/client';
import { renderToString } from 'react-dom/server';
import { afterEach, expect, test, vi } from 'vite-plus/test';
import '@/blocks/components';
import type { Action } from '@/blocks/actions';
import { Blocks } from '@/blocks/frame';
import type { BlockNode } from '@/blocks/render';

vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);
vi.stubGlobal(
    'ResizeObserver',
    class {
        observe() {}
        disconnect() {}
    },
);
vi.mock('@inertiajs/react', () => ({ usePage: () => ({}) }));
afterEach(() => (document.body.innerHTML = ''));

const block = (
    type: string,
    props: Record<string, unknown>,
    children: BlockNode[] = [],
    id?: string,
): BlockNode => ({ id, type: `core/${type}`, props, children });
const button = (label: string, action: Action) =>
    block('button', { label, action });
const image = (alt: string, action: Action) =>
    block('image', { src: '/a.png', alt, action });
const text = (words: string) => block('text', { text: words });
const people = ['Ada', 'Bob'].flatMap((name) => [
    image(name, { do: 'open', target: `${name}/more` }),
    block(
        'dialog',
        { title: `About ${name}` },
        [button('Done', { do: 'close', target: `${name}/more` })],
        `${name}/more`,
    ),
]);

function show(blocks: BlockNode[]) {
    const page = document.body.appendChild(document.createElement('div'));
    act(() => createRoot(page).render(<Blocks blocks={blocks} />));

    return page;
}

/** The button with this text, or around an image with it. */
const named = (name: string, within: ParentNode = document) =>
    [...within.querySelectorAll('button')].find(
        (one) => (one.querySelector('img')?.alt ?? one.textContent) === name,
    )!;
const press = (element: HTMLElement) => act(() => element.click());
const opened = () => document.querySelector('[role=dialog]');

test('an image opens its own window, which another button closes, and gets the focus back', async () => {
    const page = show(people);

    // The window has no button of its own, and takes no place in the page.
    expect(page.querySelectorAll('button:not(.hidden *)')).toHaveLength(2);
    expect(named('Bob').ariaExpanded).toBe('false');

    press(named('Bob'));
    expect(opened()!.querySelector('h2')!.textContent).toBe('About Bob');
    expect(opened()!.contains(document.activeElement)).toBe(true);
    expect(named('Bob').ariaExpanded).toBe('true');
    expect(named('Ada').ariaExpanded).toBe('false');

    press(named('Done', opened()!));
    expect(opened()).toBeNull();
    // Safari does not focus a button that is pressed, and neither does click() here.
    await vi.waitFor(() => expect(document.activeElement).toBe(named('Bob')));
});

test('it works on what the server has drawn', () => {
    const page = document.body.appendChild(document.createElement('div'));
    const wrong = vi.spyOn(console, 'error');
    page.innerHTML = renderToString(<Blocks blocks={people} />);
    expect(named('Ada').ariaExpanded).toBe('false');

    act(() => void hydrateRoot(page, <Blocks blocks={people} />));
    press(named('Ada'));

    expect(opened()!.querySelector('h2')!.textContent).toBe('About Ada');
    expect(wrong).not.toHaveBeenCalled();
});

test('a text shows a tab, and a button the next one', () => {
    const page = show([
        block(
            'tabs',
            { label: 'Prices', labels: ['Summer', 'Autumn', 'Winter'] },
            [text('a'), text('b'), text('c')],
            'prices',
        ),
        block('styled-text', {
            text: 'In winter',
            action: { do: 'show', target: 'prices', index: 3 },
        }),
        button('Next', { do: 'next', target: 'prices' }),
        button('Nowhere', { do: 'open', target: 'gone' }),
    ]);
    const chosen = () =>
        page.querySelector('[aria-selected=true]')!.textContent;

    press(named('In winter'));
    expect(chosen()).toBe('Winter');
    expect(
        document.getElementById(
            named('In winter').getAttribute('aria-controls')!,
        )!.dataset.slot,
    ).toBe('tabs');

    press(named('Next'));
    expect(chosen()).toBe('Summer');

    // A block that was left out of the page.
    press(named('Nowhere'));
    expect(chosen()).toBe('Summer');
});

test('a carousel goes to a slide', () => {
    const page = show([
        block(
            'carousel',
            { label: 'Works' },
            [text('a'), text('b'), text('c')],
            'works',
        ),
        button('Third', { do: 'show', target: 'works', index: 3 }),
        button('Before', { do: 'previous', target: 'works' }),
    ]);
    const track = page.querySelector<HTMLElement>(
        '[aria-roledescription=carousel] > [tabindex="0"]',
    )!;
    // jsdom has no layout.
    [...track.children].forEach((slide, index) =>
        Object.defineProperty(slide, 'offsetLeft', { value: 4 + index * 300 }),
    );
    Object.defineProperty(track, 'clientWidth', { value: 300 });
    const scrollTo = vi.fn();
    const scrollBy = vi.fn();
    Object.assign(track, { scrollTo, scrollBy });

    press(named('Third'));
    expect(scrollTo).toHaveBeenCalledWith({ left: 600 });
    press(named('Before'));
    expect(scrollBy).toHaveBeenCalledWith({ left: -300 });
});

test('the menu of a navigation opens and closes, also while it has the focus', async () => {
    const page = show([
        block(
            'nav',
            {
                label: 'Main',
                links: [{ label: 'Home', href: '/' }],
                fold: 'phone',
            },
            [],
            'main',
        ),
        button('Browse', { do: 'toggle', target: 'main' }),
    ]);
    const menu = page.querySelector('details')!;
    const state = (value: string) =>
        vi.waitFor(async () => {
            await act(async () => {});
            expect(named('Browse').ariaExpanded).toBe(value);
        });

    press(named('Browse'));
    expect(menu.open).toBe(true);
    expect(document.activeElement).toBe(menu.querySelector('summary'));
    await state('true');

    // The browser moves the focus before the press.
    act(() => named('Browse').focus());
    expect(menu.open).toBe(true);
    press(named('Browse'));
    expect(menu.open).toBe(false);
    await state('false');

    press(named('Browse'));
    act(() => {
        document.activeElement!.dispatchEvent(
            new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }),
        );
    });
    expect(menu.open).toBe(false);
    expect(document.activeElement).toBe(named('Browse'));
});
