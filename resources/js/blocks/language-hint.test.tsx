// @vitest-environment jsdom
import { act } from 'react';
import { createRoot, hydrateRoot } from 'react-dom/client';
import type { Root } from 'react-dom/client';
import { renderToString } from 'react-dom/server';
import { afterEach, beforeEach, expect, test, vi } from 'vite-plus/test';
import Page from '@/pages/site/page';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    usePage: () => ({ url: '/about', props: { errors: {} }, flash: {} }),
}));
vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);

const page = (language = 'en', others = ['it', 'pt-BR', 'pt-PT']) => (
    <Page
        title="About"
        description={null}
        header={[
            {
                type: 'core/heading',
                props: { text: 'Header', level: 2 },
                children: [],
            },
        ]}
        blocks={[]}
        footer={[]}
        images={{}}
        skip={{ words: 'Skip', lang: null }}
        alsoIn={{
            words: { text: 'This page is also in :language', close: 'Close' },
            lang: null,
            language,
            versions: others.map((other) => ({
                language: other,
                name: `Own name of ${other}`,
                href: `/${other.toLowerCase()}/about`,
            })),
        }}
    />
);

let root: Root;
let container: HTMLElement;

const prefer = (...languages: string[]) =>
    vi.spyOn(navigator, 'languages', 'get').mockReturnValue(languages);
const show = (...of: Parameters<typeof page>) => {
    act(() => root.unmount());
    root = createRoot(container);
    act(() => root.render(page(...of)));

    return container.querySelector('aside');
};

beforeEach(() => {
    container = document.createElement('div');
    document.body.append(container);
    root = createRoot(container);
});

afterEach(() => {
    act(() => root.unmount());
    container.remove();
    sessionStorage.clear();
    vi.restoreAllMocks();
});

test('a visitor is told of the language that the browser prefers, and of no other', () => {
    for (const [languages, language, expected] of [
        [['it-IT', 'it', 'en'], 'en', 'it'],
        // The first one that the page is in counts.
        [['de', 'it', 'en'], 'en', 'it'],
        [['en-US', 'it'], 'en', undefined],
        [['de', 'fr'], 'en', undefined],
        [[], 'en', undefined],
        // The same region before the same language.
        [['pt-PT'], 'en', 'pt-PT'],
        [['pt-AO'], 'en', 'pt-BR'],
        [['pt-AO'], 'pt', undefined],
        [['pt-br'], 'pt', 'pt-BR'],
    ] as const) {
        prefer(...languages);
        expect(
            show(language)?.querySelector('a')?.hreflang,
            `${languages.join()} on ${language}`,
        ).toBe(expected);
    }
});

test('it is one line between the link to the content and the header, in the own name of the language', () => {
    prefer('it');
    const hint = show()!;
    const link = hint.querySelector('a')!;

    expect(
        [...container.firstElementChild!.children].map(
            ({ tagName }) => tagName,
        ),
    ).toEqual(['A', 'ASIDE', 'HEADER', 'MAIN']);
    expect(hint.textContent).toBe('This page is also in Own name of it');
    expect([link.getAttribute('href'), link.lang]).toEqual(['/it/about', 'it']);
    expect(
        document.getElementById(hint.getAttribute('aria-labelledby')!)
            ?.textContent,
    ).toBe(hint.textContent);
});

test('nothing is stored until the visitor closes it, and then it stays closed for the session', () => {
    prefer('it');
    const close = show()!.querySelector('button')!;
    expect(close.ariaLabel).toBe('Close');
    expect(sessionStorage).toHaveLength(0);

    act(() => close.click());
    expect(container.querySelector('aside')).toBeNull();
    // A reader goes on from here, and not from the start of the page.
    expect(document.activeElement).toBe(container.querySelector('header'));
    expect(document.cookie).toBe('');
    expect(show()).toBeNull();
});

test('it closes also where the browser keeps nothing', () => {
    prefer('it');
    for (const method of ['getItem', 'setItem'] as const) {
        vi.spyOn(Storage.prototype, method).mockImplementation(() => {
            throw new Error('denied');
        });
    }

    const close = show()!.querySelector('button')!;
    act(() => close.click());
    expect(container.querySelector('aside')).toBeNull();
});

test('the server writes nothing of it, and the browser adds it without a complaint', () => {
    prefer('it');
    const complaints = vi.spyOn(console, 'error').mockImplementation(() => {});
    act(() => root.unmount());
    container.innerHTML = renderToString(page());
    expect(container.querySelector('header')).not.toBeNull();
    expect(container.querySelector('aside')).toBeNull();

    act(() => {
        root = hydrateRoot(container, page());
    });
    expect(container.querySelector('aside')).not.toBeNull();
    expect(complaints).not.toHaveBeenCalled();
});
