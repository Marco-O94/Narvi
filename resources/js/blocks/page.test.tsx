// @vitest-environment jsdom
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { afterEach, expect, test, vi } from 'vite-plus/test';
import Page from '@/pages/site/page';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    usePage: () => ({
        url: '/about?from=mail',
        props: { errors: {} },
        flash: {},
    }),
}));
vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);

const missing = { type: 'site/missing', props: {}, children: [] };
const heading = (text: string) => ({
    type: 'core/heading',
    props: { text, level: 1 },
    children: [],
});

afterEach(() => vi.restoreAllMocks());

test('a block that fails to render leaves the others on the page, between header and footer', () => {
    const log = vi.spyOn(console, 'error').mockImplementation(() => {});
    const container = document.createElement('div');

    act(() =>
        createRoot(container).render(
            <Page
                title="About"
                description={null}
                header={[missing, heading('Header')]}
                blocks={[missing, heading('Content')]}
                footer={[missing, heading('Footer')]}
                images={{}}
            />,
        ),
    );

    expect(
        [...container.firstElementChild!.children].map((part) => [
            part.tagName,
            part.textContent,
        ]),
    ).toEqual([
        ['HEADER', 'Header'],
        ['MAIN', 'Content'],
        ['FOOTER', 'Footer'],
    ]);
    expect(log.mock.calls.flat().map(String).join()).toContain('site/missing');
});

test('the navigation says which link leads to the page it is on', () => {
    const container = document.createElement('div');
    const links = ['/', '/about', '/about-us', '/about#team'].map((href) => ({
        label: href,
        href,
    }));

    act(() =>
        createRoot(container).render(
            <Page
                title="About"
                description={null}
                header={[
                    {
                        type: 'core/nav',
                        props: { label: 'Main', links },
                        children: [],
                    },
                ]}
                blocks={[]}
                footer={[]}
                images={{}}
            />,
        ),
    );

    expect(
        [...container.querySelectorAll('[aria-current="page"]')].map(
            (link) => link.textContent,
        ),
    ).toEqual(['/about']);
});

test('the first link leads to the content when the page has a header', () => {
    const container = document.createElement('div');
    const show = (header: ReturnType<typeof heading>[]) =>
        act(() =>
            root.render(
                <Page
                    title="About"
                    description={null}
                    header={header}
                    blocks={[]}
                    footer={[]}
                    images={{}}
                    skip={{ words: 'Skip', lang: 'en' }}
                />,
            ),
        );
    const root = createRoot(container);
    show([heading('Header')]);

    const link = container.querySelector('a')!;
    expect(link).toBe(container.firstElementChild!.firstElementChild);
    expect([link.textContent, link.lang]).toEqual(['Skip', 'en']);
    expect(container.querySelector('main')!.id).toBe(
        link.getAttribute('href')!.slice(1),
    );

    show([]);
    expect(container.querySelector('a')).toBeNull();
});
