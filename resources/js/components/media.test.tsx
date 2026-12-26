// @vitest-environment jsdom
import { act } from 'react';
import type { ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import { expect, test, vi } from 'vite-plus/test';
import MediaLibrary from '@/pages/admin/media';
import type { MediaItem } from '@/types';

vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);
vi.stubGlobal('matchMedia', () => ({
    matches: false,
    addEventListener: () => {},
    removeEventListener: () => {},
}));

type Listener = (event: { detail: { visit: object } }) => void;

const { get, submit, sent, page, listeners, visit } = vi.hoisted(() => {
    const listeners: [string, Listener][] = [];

    return {
        get: vi.fn(),
        /** Asks where an image is used. */
        submit: vi.fn(() =>
            Promise.resolve({
                uses: [
                    {
                        name: 'page "Home" (/)',
                        href: '/admin/pages/7/edit',
                    },
                    { name: 'site, as its icon', href: null },
                ],
                modulesOff: ['Shop'],
            }),
        ),
        /** What a form adds to its fields when it is sent. */
        sent: vi.fn(),
        page: { url: '/admin/media', flash: {} as Record<string, unknown> },
        listeners,
        /** As Inertia does: a prefetch has every event of a visit. */
        visit: (options = {}) =>
            listeners
                .filter(([name]) => name === 'before' || name === 'start')
                .forEach(([, listener]) =>
                    listener({ detail: { visit: options } }),
                ),
    };
});

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children }: { href: string; children: ReactNode }) => (
        <a href={href}>{children}</a>
    ),
    // The server refuses to delete, and answers nothing else here.
    Form: ({
        id,
        onError,
        transform,
        children,
    }: {
        id?: string;
        transform?: (fields: object) => object;
        onError?: (errors: Record<string, string>) => void;
        children: ReactNode | ((state: object) => ReactNode);
    }) => (
        <form
            id={id}
            onSubmit={(event) => {
                event.preventDefault();
                sent(transform?.({}));
                onError?.({ 'usages/0': 'The page "Home" uses this image.' });
            }}
        >
            {typeof children === 'function'
                ? children({ errors: {}, processing: false })
                : children}
        </form>
    ),
    router: {
        get,
        on: (name: string, listener: Listener) => {
            listeners.push([name, listener]);

            return () => {};
        },
        post: (
            _: string,
            __: object,
            on: { onSuccess: () => void; onFinish: (visit: object) => void },
        ) => {
            visit();
            on.onSuccess();
            on.onFinish({});
        },
    },
    useHttp: () => ({ submit }),
    usePage: () => page,
}));
vi.mock('@/routes/admin/media', () => ({ index: () => '/admin/media' }));
vi.mock('@/actions/App/Http/Controllers/Admin/MediaController', () => ({
    default: {
        store: () => '',
        update: { form: () => ({}) },
        destroy: { form: () => ({}) },
        destroyMany: { form: () => ({}) },
        uses: { url: (id: number) => `/admin/media/${id}/uses` },
    },
}));

const image = (id: number, changed: Partial<MediaItem>): MediaItem => ({
    id,
    src: `/storage/media/${id}.png`,
    thumbnail: `/storage/media/${id}.png`,
    name: `${id}.png`,
    alt: 'A vase',
    creator: null,
    credit: null,
    taken_on: null,
    license_url: null,
    digital_source_type: null,
    size: 2048,
    width: 10,
    height: 10,
    ...changed,
});

const button = (text: string, within: ParentNode = document) =>
    [...within.querySelectorAll<HTMLElement>('button')].find((one) =>
        one.textContent?.includes(text),
    )!;

test('the pictures say what they miss, and a refusal leads to the page that uses one', async () => {
    const container = document.body.appendChild(document.createElement('div'));
    act(() =>
        createRoot(container).render(
            <MediaLibrary
                media={{
                    data: [
                        image(1, { alt: null }),
                        image(2, {
                            digital_source_type: 'trainedAlgorithmicMedia',
                        }),
                        image(3, {}),
                    ],
                    links: [],
                    from: 1,
                    to: 3,
                    total: 3,
                    search: 'vase',
                }}
                linked
                maxBytes={2 * 1024 * 1024}
                view="all"
                sort="size"
                counts={{ all: 3, 'without-alt': 1, ai: 1 }}
                modulesOff={[]}
            />,
        ),
    );

    expect(button('1.png').textContent).toContain('No alternative text');
    expect(button('2.png').textContent).toContain('Made with AI');
    expect(button('3.png').textContent).toBe('3.png10 × 10, 2 KB');

    act(() => button('Without alternative text').click());
    expect(get.mock.lastCall?.slice(0, 2)).toEqual([
        '/admin/media',
        { search: 'vase', view: 'without-alt', sort: 'size' },
    ]);

    await act(async () => button('1.png').click());
    const sheet = document.querySelector('[role="dialog"]')!;
    expect(submit).toHaveBeenLastCalledWith({
        url: '/admin/media/1/uses',
        method: 'get',
    });
    const uses = sheet.querySelector('[aria-label="Used in"]')!;
    expect(
        [...uses.querySelectorAll('li')].map((li) => li.textContent),
    ).toEqual(['Page "Home" (/)', 'Site, as its icon']);
    expect(uses.textContent).toContain(
        'which images they use: Shop. One of them may need this image.',
    );
    expect(uses.querySelector('a')!.getAttribute('href')).toBe(
        '/admin/pages/7/edit',
    );
    expect(sheet.textContent).toContain('Missing');
    expect(button('Save', sheet).getAttribute('form')).toBe(
        sheet.querySelector('form')!.id,
    );

    act(() => button('Delete image', sheet).click());
    page.flash = { usedAt: { 'usages/0': '/admin/pages/7/edit' } };
    act(() => [...document.querySelectorAll('form')].at(-1)!.requestSubmit());
    expect(sheet.textContent).toContain('The page "Home" uses this image.');
    expect(sheet.querySelector('[role="alert"] a')!.getAttribute('href')).toBe(
        '/admin/pages/7/edit',
    );
    await vi.waitFor(() =>
        expect(document.activeElement?.textContent).toContain('Not deleted'),
    );
    // The next action, such as Save, starts without it.
    act(() => visit());
    expect(sheet.textContent).not.toContain('Not deleted');
});

test('several images are deleted at once, and those in use are named', async () => {
    const container = document.body.appendChild(document.createElement('div'));
    const root = createRoot(container);
    const show = (ids: number[], modulesOff: string[] = []) =>
        act(() =>
            root.render(
                <MediaLibrary
                    media={{
                        data: ids.map((id) => image(id, {})),
                        links: [],
                        from: 1,
                        to: ids.length,
                        total: ids.length,
                        search: '',
                    }}
                    linked
                    maxBytes={2}
                    view="unused"
                    sort="newest"
                    counts={{ all: 3, 'without-alt': 0, ai: 0, unused: 3 }}
                    modulesOff={modulesOff}
                />,
            ),
        );
    const box = (name: string) =>
        [...container.querySelectorAll<HTMLElement>('[role="checkbox"]')].find(
            (one) =>
                (one.ariaLabel ?? one.closest('label')!.textContent) === name,
        )!;
    const count = () =>
        [...container.querySelectorAll('[role="status"]')].at(-1)!.textContent;

    show([1, 2, 3], ['Shop']);
    expect(container.textContent).toContain('which images they use: Shop.');
    expect(button('Delete', container)).toBeUndefined();

    act(() => box('Select 2.png').click());
    expect(count()).toBe('1 image selected');
    act(() => box('Select all on this page').click());
    expect(count()).toBe('3 images selected');
    act(() => box('Select 1.png').click());
    expect(box('Select all on this page').ariaChecked).toBe('false');

    act(() => button('Delete 2 images', container).click());
    act(() => [...document.querySelectorAll('form')].at(-1)!.requestSubmit());
    expect(sent).toHaveBeenLastCalledWith({ ids: [2, 3] });
    expect(container.querySelector('[role="alert"]')!.textContent).toContain(
        'The page "Home" uses this image.',
    );

    // What is gone from the list is not selected any more.
    show([1, 3]);
    expect(count()).toBe('1 image selected');
    expect(container.textContent).not.toContain('modules are off');
});

test('how an upload ended is said until the next action', async () => {
    const container = document.body.appendChild(document.createElement('div'));
    act(() =>
        createRoot(container).render(
            <MediaLibrary
                media={{
                    data: [image(1, {})],
                    links: [],
                    from: 1,
                    to: 1,
                    total: 1,
                    search: '',
                }}
                linked
                maxBytes={2}
                view="all"
                sort="newest"
                counts={{ all: 1, 'without-alt': 0, ai: 0 }}
                modulesOff={[]}
            />,
        ),
    );
    const upload = (...files: File[]) => {
        const input = container.querySelector('input[type=file]')!;
        Object.defineProperty(input, 'files', {
            configurable: true,
            value: files,
        });

        return act(async () => {
            input.dispatchEvent(new Event('change', { bubbles: true }));
        });
    };
    const small = new File(['x'], 'a.png');

    await upload(small, small);
    expect(container.textContent).toContain('2 of 2 uploaded.');
    // The pointer over the menu loads what a link leads to.
    act(() => visit({ prefetch: true }));
    expect(container.textContent).toContain('2 of 2 uploaded.');
    act(() => visit());
    expect(container.textContent).not.toContain('uploaded.');

    await upload(small, new File(['too large'], 'b.png'));
    expect(container.textContent).toContain('Not uploaded');
    expect(container.textContent).toContain('b.png: The image must be');
    act(() => visit());
    expect(container.textContent).not.toContain('Not uploaded');
});
