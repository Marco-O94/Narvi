// @vitest-environment jsdom
import { act } from 'react';
import type { ComponentProps, ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import type { Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, test, vi } from 'vite-plus/test';
import Articles from '@/pages/modules/articles/articles';

const { sent, refusal } = vi.hoisted(() => {
    vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe() {}
            unobserve() {}
            disconnect() {}
        },
    );
    vi.stubGlobal('matchMedia', () => ({
        matches: false,
        addEventListener() {},
        removeEventListener() {},
    }));

    return {
        sent: vi.fn(),
        refusal: { errors: {} as Record<string, string> },
    };
});

vi.mock('@inertiajs/react', async () => {
    const { useState } = await import('react');

    return {
        Head: () => null,
        Link: ({ children }: { children: ReactNode }) => <a>{children}</a>,
        router: { on: () => () => {} },
        usePage: () => ({ url: '/admin/articles' }),
        useForm: (initial: object) => {
            const [data, setData] = useState(initial);
            let transform = (data: object) => data;

            return {
                data,
                errors: refusal.errors,
                processing: false,
                setData: (name: string, value: unknown) =>
                    setData((data) => ({ ...data, [name]: value })),
                transform: (callback: typeof transform) => {
                    transform = callback;
                },
                post: (address: string) => sent(address, transform(data)),
            };
        },
    };
});

type Props = ComponentProps<typeof Articles>;

const none = { data: [], links: [], from: null, to: null, total: 0 };
const props = {
    articles: { ...none, search: '' },
    bases: { en: '/articles' },
    authors: [{ id: 1, name: 'Anna' }],
    categories: [
        { id: 7, name: 'Garden' },
        { id: 8, name: 'Water' },
    ],
} as unknown as Props;

let root: Root;
const show = (changed: Partial<Props> = {}) =>
    act(async () => root.render(<Articles {...props} {...changed} />));
const press = (name: string) =>
    act(async () =>
        [...document.querySelectorAll<HTMLElement>('button, label')]
            .find((element) => element.textContent?.trim() === name)!
            .click(),
    );
const field = (id: string) => document.querySelector<HTMLInputElement>(id)!;
const type = (id: string, value: string) =>
    act(async () => {
        // React listens to the setter of the element, so the one of the class is called.
        Object.getOwnPropertyDescriptor(
            HTMLInputElement.prototype,
            'value',
        )!.set!.call(field(id), value);
        field(id).dispatchEvent(new Event('input', { bubbles: true }));
    });

beforeEach(() => {
    root = createRoot(document.body.appendChild(document.createElement('div')));
});

afterEach(async () => {
    await act(async () => root.unmount());
    document.body.innerHTML = '';
    refusal.errors = {};
    vi.clearAllMocks();
});

test('an empty list says how an article is made, and starts one', async () => {
    await show();
    expect(document.body.textContent).toContain('No articles yet');
    expect(document.body.textContent).toContain(
        'in the Page tab of its builder, under Article',
    );

    await press('Write the first article');
    expect(field('#title')).not.toBeNull();
    // The site has one language: nothing to choose.
    expect(field('#language')).toBeNull();
});

test('the path follows the title until somebody types one', async () => {
    await show();
    await press('New article');
    await type('#title', '  Perché le rose? 10 idee! ');
    expect(field('#path').value).toBe('/articles/perche-le-rose-10-idee');
    // Letters that are not another one with an accent.
    await type('#title', 'Größe, Øl på Łódź');
    expect(field('#path').value).toBe('/articles/grosse-ol-pa-lodz');
    await type('#title', '  Perché le rose? 10 idee! ');
    await press('Water');
    await press('Create draft');
    expect(sent).toHaveBeenLastCalledWith('/admin/articles', {
        title: '  Perché le rose? 10 idee! ',
        path: '/articles/perche-le-rose-10-idee',
        language: 'en',
        author_id: null,
        categories: [8],
        blocks: [],
    });

    await type('#path', '/roses');
    await type('#title', 'Tulips');
    expect(field('#path').value).toBe('/roses');
    // Also when it is empty: a path of one's own can start there.
    await type('#path', '');
    await type('#title', 'Lilies');
    expect(field('#path').value).toBe('');
});

test('the path starts with the words of the site', async () => {
    await show({ bases: { it: '/articoli', en: '/en/blog' } });
    await press('New article');
    await type('#title', 'Rose');
    expect(field('#path').value).toBe('/articoli/rose');
    expect(field('#language')).not.toBeNull();
});

test('a refusal is under its field, and beside the button', async () => {
    refusal.errors = {
        path: 'The path has already been taken.',
        author_id: 'The selected author is invalid.',
        'categories.0': 'The selected category is invalid.',
    };
    await show();
    await press('New article');
    expect(document.querySelector('#path-error')?.textContent).toBe(
        'It is already in use: write another.',
    );
    expect(field('#path').getAttribute('aria-invalid')).toBe('true');

    const alert = [...document.querySelectorAll('[role="alert"]')].find(
        (element) => element.textContent?.includes('Not saved'),
    )!;
    const names = [...alert.querySelectorAll('button')];
    expect(names.map((name) => name.textContent)).toEqual([
        'Path',
        'Author',
        'Categories',
    ]);

    for (const [index, id] of ['path', 'author_id', 'categories'].entries()) {
        await act(async () => names[index].click());
        expect(document.activeElement?.id).toBe(id);
    }
});
