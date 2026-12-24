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

const { get, page } = vi.hoisted(() => ({
    get: vi.fn(),
    page: { url: '/admin/media', flash: {} as Record<string, unknown> },
}));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children }: { href: string; children: ReactNode }) => (
        <a href={href}>{children}</a>
    ),
    // The server refuses to delete, and answers nothing else here.
    Form: ({
        id,
        onError,
        children,
    }: {
        id?: string;
        onError?: (errors: Record<string, string>) => void;
        children: ReactNode | ((state: object) => ReactNode);
    }) => (
        <form
            id={id}
            onSubmit={(event) => {
                event.preventDefault();
                onError?.({ 'usages/0': 'The page "Home" uses this image.' });
            }}
        >
            {typeof children === 'function'
                ? children({ errors: {}, processing: false })
                : children}
        </form>
    ),
    router: { get },
    usePage: () => page,
}));
vi.mock('@/routes/admin/media', () => ({ index: () => '/admin/media' }));
vi.mock('@/actions/App/Http/Controllers/Admin/MediaController', () => ({
    default: { update: { form: () => ({}) }, destroy: { form: () => ({}) } },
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
                counts={{ all: 3, 'without-alt': 1, ai: 1 }}
            />,
        ),
    );

    expect(button('1.png').textContent).toContain('No alternative text');
    expect(button('2.png').textContent).toContain('Made with AI');
    expect(button('3.png').textContent).toBe('3.png10 × 10, 2 KB');

    act(() => button('Without alternative text').click());
    expect(get.mock.lastCall?.slice(0, 2)).toEqual([
        '/admin/media',
        { search: 'vase', view: 'without-alt' },
    ]);

    act(() => button('1.png').click());
    const sheet = document.querySelector('[role="dialog"]')!;
    expect(sheet.textContent).toContain('Missing');
    expect(button('Save', sheet).getAttribute('form')).toBe(
        sheet.querySelector('form')!.id,
    );

    act(() => button('Delete image', sheet).click());
    page.flash = { usedAt: { 'usages/0': '/admin/pages/7/edit' } };
    act(() => [...document.querySelectorAll('form')].at(-1)!.requestSubmit());
    expect(sheet.textContent).toContain('The page "Home" uses this image.');
    expect(sheet.querySelector('a')!.getAttribute('href')).toBe(
        '/admin/pages/7/edit',
    );
    await vi.waitFor(() =>
        expect(document.activeElement?.textContent).toContain('Not deleted'),
    );
});
