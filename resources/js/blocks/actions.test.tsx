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

test('a link closes the window that opened the one it is in, and moves no focus', async () => {
    show([
        button('First', { do: 'open', target: 'a' }),
        block(
            'dialog',
            { title: 'A' },
            [button('Second', { do: 'open', target: 'b' })],
            'a',
        ),
        block(
            'dialog',
            { title: 'B' },
            [block('button', { label: 'Go', href: '/#x' })],
            'b',
        ),
    ]);
    press(named('First'));
    press(named('Second', opened()!));
    expect(document.querySelectorAll('[role=dialog]')).toHaveLength(2);

    press(document.querySelector<HTMLElement>('[role=dialog] a')!);
    expect(opened()).toBeNull();
    await new Promise((done) => setTimeout(done, 10));
    expect(document.activeElement).toBe(document.body);

    // The next time it is closed as ever.
    press(named('First'));
    press(named('Close', opened()!));
    await vi.waitFor(() => expect(document.activeElement).toBe(named('First')));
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
    expect(document.activeElement!.textContent).toBe('Winter');
    expect(
        document.getElementById(
            named('In winter').getAttribute('aria-controls')!,
        )!.dataset.slot,
    ).toBe('tabs');

    const said = page.querySelector('[role=status]')!;
    expect(said.textContent).toBe('');
    act(() => named('Next').focus());
    press(named('Next'));
    expect(chosen()).toBe('Summer');
    expect(document.activeElement).toBe(named('Next'));
    expect(said.textContent).toBe('1 / 3');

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
    Object.defineProperty(track, 'scrollWidth', { value: 900 });
    const said = () => page.querySelector('[role=status]')!.textContent;
    const scrollTo = vi.fn();
    const scrollBy = vi.fn();
    Object.assign(track, { scrollTo, scrollBy });

    press(named('Third'));
    expect(scrollTo).toHaveBeenCalledWith({ left: 600 });
    expect(said()).toBe('3 / 3');
    track.scrollLeft = 600;
    press(named('Before'));
    expect(scrollBy).toHaveBeenCalledWith({ left: -300 });
    expect(said()).toBe('2 / 3');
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
        button('Elsewhere', { do: 'open', target: 'gone' }),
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

    // The focus is on the button and not in the menu.
    press(named('Browse'));
    act(() => named('Browse').focus());
    act(() => {
        named('Browse').dispatchEvent(
            new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }),
        );
    });
    expect(menu.open).toBe(false);

    press(named('Browse'));
    act(() => named('Browse').focus());
    act(() => named('Elsewhere').focus());
    expect(menu.open).toBe(false);

    // Hidden, because the page is wide. jsdom has no layout.
    menu.checkVisibility = () => false;
    press(named('Browse'));
    expect(menu.open).toBe(false);
    menu.open = true;
    act(() => void window.dispatchEvent(new Event('resize')));
    expect(menu.open).toBe(false);
});

test('one press closes a window and opens another, which gives the focus back to what opened the first', async () => {
    show([
        button('Tokyo', { do: 'open', target: 'tokyo' }),
        block(
            'dialog',
            { title: 'Tokyo' },
            [
                button('Route', {
                    do: 'close',
                    target: 'tokyo',
                    next: [{ do: 'open', target: 'route' }],
                }),
            ],
            'tokyo',
        ),
        block('dialog', { title: 'Five days' }, [text('Ueno')], 'route'),
    ]);
    press(named('Tokyo'));
    press(named('Route', opened()!));

    const windows = document.querySelectorAll('[role=dialog]');
    expect(
        [...windows].map((one) => one.querySelector('h2')!.textContent),
    ).toEqual(['Five days']);
    await new Promise((done) => setTimeout(done, 10));
    expect(windows[0].contains(document.activeElement)).toBe(true);

    // One Escape is enough.
    act(() => {
        document.activeElement!.dispatchEvent(
            new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }),
        );
    });
    expect(opened()).toBeNull();
    await vi.waitFor(() => expect(document.activeElement).toBe(named('Tokyo')));
});
