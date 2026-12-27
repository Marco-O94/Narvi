// @vitest-environment jsdom
import { act } from 'react';
import type { ReactElement, ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import type { Root } from 'react-dom/client';
import { afterEach, expect, test, vi } from 'vite-plus/test';
import type { Use } from '@/components/used-at';
import Catalogue from '@/pages/admin/blocks/index';
import BlockPage from '@/pages/admin/blocks/show';

vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);
vi.stubGlobal(
    'ResizeObserver',
    class {
        constructor(private readonly measure: () => void) {}
        observe() {
            this.measure();
        }
        disconnect() {}
    },
);

const { page, replace, refused } = vi.hoisted(() => ({
    page: { url: '/blocks', flash: {} as Record<string, unknown> },
    replace: vi.fn(),
    refused: { 'violations/0': 'The page "Team" (/team) uses this block.' },
}));

vi.mock('@inertiajs/react', async () => {
    const { useState } = await import('react');

    return {
        Head: () => null,
        Link: ({ href, children }: { href: string; children: ReactNode }) => (
            <a href={href}>{children}</a>
        ),
        // The server refuses whatever is sent.
        Form: ({
            action,
            children,
        }: {
            action?: string;
            children: (state: object) => ReactNode;
        }) => {
            const [errors, setErrors] = useState({});

            return (
                <form
                    action={action}
                    onSubmit={(event) => {
                        event.preventDefault();
                        setErrors(refused);
                    }}
                >
                    {children({
                        errors,
                        processing: false,
                        getData: () => ({}),
                    })}
                </form>
            );
        },
        usePage: () => page,
        useHttp: () => ({}),
        router: { replace },
    };
});
vi.mock('@/hooks/use-mobile', () => ({ useIsMobile: () => false }));
// It measures itself, which jsdom cannot do.
vi.mock('@/components/blocks/block-stage', () => ({
    BlockStage: ({ tree }: { tree: { props: { text: string } }[] }) => (
        <p data-stage="">{tree[0].props.text}</p>
    ),
}));
vi.mock('@/routes/admin/blocks', () => ({
    index: Object.assign(() => '', {
        url: ({ query }: { query: Record<string, string> }) =>
            `/blocks?${new URLSearchParams(query)}`,
    }),
    show: () => '/block',
    unlock: (_?: object, options?: { query: { approve: string } }) =>
        options ? `/unlock?approve=${options.query.approve}` : '/unlock',
    download: { url: () => '' },
    downloadAll: { url: () => '' },
    example: {
        url: (_: object, { query }: { query: { example: string } }) =>
            `/example?${new URLSearchParams(query)}`,
    },
}));
vi.mock('@/actions/App/Http/Controllers/Admin/BlockController', () => ({
    default: {
        store: { form: () => ({}) },
        destroy: { form: () => ({}) },
        approve: {
            form: ({ hash }: { hash: string }) => ({
                action: `/approve/${hash}`,
            }),
        },
        refuseReview: { form: () => ({}) },
    },
}));

const example = (name: string) => ({
    name,
    tree: { type: 'core/heading', props: { text: name }, children: [] },
});

let root: Root;

function render(element: ReactElement) {
    const container = document.body.appendChild(document.createElement('div'));
    root = createRoot(container);
    act(() => root.render(element));

    return container;
}

afterEach(() => {
    act(() => root.unmount());
    document.body.replaceChildren();
    page.flash = {};
    page.url = '/blocks';
});

const heading = {
    type: 'core/heading',
    source: 'shipped' as const,
    title: 'Heading',
    description: 'A title.',
    children: ['*'],
    data: null,
    tree: null,
    slots: [],
    written: null,
    fallback: null,
    code: null,
    review: null,
    fixtures: [example('minimal'), example('page-title')],
    props: {
        type: 'object',
        required: ['text'],
        properties: {
            text: { type: 'string', description: 'The words.' },
            wide: { type: 'boolean', default: false },
            level: { type: 'integer', enum: [1, 2], default: 2 },
        },
    },
};

const own = {
    ...heading,
    type: 'site/title',
    source: 'installed' as const,
    title: 'Page title',
};

/** What is on the page with this text, a button or a link. */
const control = (text: string) =>
    [...document.querySelectorAll<HTMLElement>('button, a')].find(
        ({ textContent }) => textContent === text,
    );

test('the catalogue finds a block by its type, gives all of them back, and keeps its filters in the address', () => {
    const block = (type: string, title: string) => ({
        type,
        title,
        source: 'shipped' as const,
        review: null,
        description: 'What it is. How to use it.',
        fixtures: [example('default')],
    });
    const catalogue = (
        <Catalogue
            canManage={false}
            isLocked={false}
            blocks={[block('core/text', 'Text'), block('site/x', 'Banner')]}
        />
    );
    let container = render(catalogue);
    const status = () => container.querySelector('[role=status]')?.textContent;
    const search = (text: string) =>
        act(() => {
            const field = container.querySelector('input')!;
            Object.getOwnPropertyDescriptor(
                HTMLInputElement.prototype,
                'value',
            )!.set!.call(field, text);
            field.dispatchEvent(new Event('input', { bubbles: true }));
        });

    expect(status()).toBe('2 blocks');

    search(' SITE/ ');
    expect(status()).toBe('1 block');
    expect(container.querySelector('h2')?.textContent).toBe(
        'Modules and this site',
    );

    expect(replace.mock.lastCall![0].url).toBe('/blocks?search=+SITE%2F+');

    search('nothing');
    const clear = [...container.querySelectorAll('button')].find(
        ({ textContent }) => textContent === 'Clear filters',
    )!;
    act(() => clear.click());
    expect(status()).toBe('2 blocks');
    expect(replace.mock.lastCall![0].url).toBe('/blocks?');
    expect(document.activeElement).toBe(container.querySelector('input'));

    act(() => root.unmount());
    page.url = '/blocks?source=site';
    container = render(catalogue);
    expect(status()).toBe('1 block');
});

test('the page of a block opens on a usual example, and says its settings and uses in words', () => {
    const container = render(
        <BlockPage
            canManage={false}
            isLocked={false}
            parts={{}}
            usages={[
                { name: 'page "About" (/about)', href: '/admin/pages/7/edit' },
                { name: 'header of the site', href: null },
            ]}
            block={heading}
        />,
    );
    const rows = [...container.querySelectorAll('tbody tr')].map((row) =>
        [...row.children].map(({ textContent }) => textContent),
    );

    expect(container.querySelector('[data-stage]')?.textContent).toBe(
        'page-title',
    );
    expect(rows).toEqual([
        ['textrequired', 'The words.', 'Text', 'Default: None'],
        ['wide', '', 'Yes or no', 'Default: No'],
        ['level', '', '1, 2', 'Default: 2'],
    ]);
    expect(
        [...container.querySelectorAll('dd li')].map(
            ({ textContent }) => textContent,
        ),
    ).toEqual(['Page "About" (/about)', 'Header of the site']);
    expect(control('Page "About" (/about)')?.getAttribute('href')).toBe(
        '/admin/pages/7/edit',
    );
    expect(container.textContent).not.toContain('Made of');
});

test.each([
    ['before the password is asked', true],
    ['when somebody used it while the password was asked', false],
])(
    'a block in use cannot be removed, and the reason is there before the click, %s',
    (_, isLocked) => {
        page.flash = isLocked ? {} : { unlocked: true };
        render(
            <BlockPage
                canManage
                isLocked={isLocked}
                parts={{}}
                usages={[{ name: 'header of the site', href: null }]}
                block={own}
            />,
        );
        const remove = control('Remove')!;

        expect(remove.getAttribute('aria-disabled')).toBe('true');
        expect(
            document.getElementById(remove.getAttribute('aria-describedby')!)
                ?.textContent,
        ).toContain('cannot be removed while something uses it');

        act(() => remove.click());
        expect(document.querySelector('[role=dialog]')).toBeNull();
    },
);

test('the password comes first, and then the dialog that needs it is open', () => {
    const screens = (isLocked: boolean) => [
        <Catalogue key="all" canManage isLocked={isLocked} blocks={[]} />,
        <BlockPage
            key="one"
            canManage
            isLocked={isLocked}
            parts={{}}
            usages={[]}
            block={own}
        />,
    ];
    const names = ['Install blocks', 'Remove'];

    screens(true).forEach((screen, index) => {
        render(screen);
        expect(control(names[index])?.getAttribute('href')).toBe('/unlock');
        act(() => root.unmount());
    });

    page.flash = { unlocked: true };
    screens(false).forEach((screen) => {
        render(screen);
        expect(document.querySelector('[role=dialog]')).not.toBeNull();
        act(() => root.unmount());
    });

    page.flash = {};
    screens(false).forEach((screen, index) => {
        render(screen);
        expect(document.querySelector('[role=dialog]')).toBeNull();
        act(() => control(names[index])!.click());
        expect(document.querySelector('[role=dialog]')).not.toBeNull();
        act(() => root.unmount());
    });
});

const sent = {
    ...own,
    fixtures: [{ name: 'default', tree: null }],
    written: { markup: '<p>{{text}}</p>', style: 'p { color: red }' },
    review: {
        state: 'waiting' as const,
        hash: 'abc',
        user: 'Ada',
        token: 'Agent',
        local: false,
        sentAt: '2026-12-27T10:00:00Z',
        reviewer: null,
        reviewedAt: null,
        violations: null,
    },
};

test('a markup block that waits is drawn in a frame of its own, with its source and who sent it', () => {
    const room = vi
        .spyOn(HTMLElement.prototype, 'clientWidth', 'get')
        .mockReturnValue(640);
    const container = render(
        <BlockPage canManage isLocked parts={{}} usages={[]} block={sent} />,
    );
    const frame = container.querySelector('iframe')!;

    expect(frame.getAttribute('src')).toBe('/example?example=default');
    expect(frame.getAttribute('sandbox')).not.toContain('allow-top');
    // The page in it keeps its width, and is drawn as small as the room asks.
    expect(frame.style.width).toBe('1280px');
    expect(frame.style.transform).toBe('scale(0.5)');
    room.mockRestore();
    expect(container.querySelector('[data-stage]')).toBeNull();
    expect(
        [...container.querySelectorAll('pre')].map((pre) => pre.textContent),
    ).toEqual(['<p>{{text}}</p>', 'p { color: red }']);
    expect(container.textContent).toContain('by Ada with the token “Agent”');

    // The password comes first, and only for the approval.
    expect(control('Approve')?.getAttribute('href')).toBe(
        '/unlock?approve=abc',
    );
    act(() => control('Refuse')!.click());
    expect(document.querySelector('[role=dialog]')).not.toBeNull();
});

test('after the password only the dialog that asked for it is open', () => {
    page.flash = { unlocked: 'approve' };
    render(
        <BlockPage
            canManage
            isLocked={false}
            parts={{}}
            usages={[]}
            block={sent}
        />,
    );

    expect(document.querySelectorAll('[role=dialog]')).toHaveLength(1);
    expect(document.querySelector('[role=dialog]')?.textContent).toContain(
        'Approve this block?',
    );
});

test('the dialog approves only the content that was on the screen when it opened', () => {
    const screen = (hash: string) => (
        <BlockPage
            canManage
            isLocked={false}
            parts={{}}
            usages={[]}
            block={{ ...sent, review: { ...sent.review, hash } }}
        />
    );
    const asked = () =>
        document.querySelector('[role=dialog] form')!.getAttribute('action');

    page.flash = {};
    const container = render(screen('abc'));
    const frame = container.querySelector('iframe');
    act(() => control('Approve')!.click());

    // The refusal brings the block that took its place. Another press is refused again.
    act(() => root.render(screen('new')));
    expect(asked()).toBe('/approve/abc');
    expect(container.querySelector('iframe')).not.toBe(frame);

    act(() => control('Cancel')!.click());
    act(() => control('Approve')!.click());
    expect(asked()).toBe('/approve/new');
});

test.each([
    ['Approve', 'approved' as const, false],
    ['Approve', 'approved' as const, true],
    ['Refuse', 'refused' as const, false],
])(
    'after %s the focus stays where the answer is',
    async (name, state, isOpen) => {
        const screen = (state: 'waiting' | 'approved' | 'refused') => (
            <BlockPage
                canManage
                isLocked={false}
                parts={{}}
                usages={[]}
                block={{ ...sent, review: { ...sent.review, state } }}
            />
        );

        // Open from the start after the password.
        page.flash = isOpen ? { unlocked: 'approve' } : {};
        render(screen('waiting'));

        if (!isOpen) {
            control(name)!.focus();
            act(() => control(name)!.click());
        }

        act(() => root.render(screen(state)));

        await vi.waitFor(() =>
            expect(document.activeElement?.textContent).toMatch(
                new RegExp(`^${state}`, 'i'),
            ),
        );
        expect(document.activeElement).not.toBe(document.body);
    },
);

test('who is not an administrator sees that a block waits, and neither its preview nor the buttons', () => {
    const container = render(
        <BlockPage
            canManage={false}
            isLocked
            parts={{}}
            usages={[]}
            block={sent}
        />,
    );

    expect(container.textContent).toContain('Waiting for approval');
    expect(container.querySelector('iframe')).toBeNull();
    expect(control('Approve')).toBeUndefined();
    expect(control('Refuse')).toBeUndefined();
});

test('the blocks that wait come first in the catalogue', () => {
    const container = render(
        <Catalogue
            canManage
            isLocked
            blocks={[
                { ...heading, review: null },
                { ...sent, review: 'waiting' },
            ]}
        />,
    );

    expect(
        [...container.querySelectorAll('h2, h3')].map(
            ({ textContent }) => textContent,
        ),
    ).toEqual(['Waiting for approval', 'Page title', 'Text', 'Heading']);
});

test('a refusal leads to the page that uses the block since the dialog opened', async () => {
    const screen = (usages: Use[]) => (
        <BlockPage
            canManage
            isLocked={false}
            parts={{}}
            usages={usages}
            block={own}
        />
    );
    const href = '/admin/pages/7/edit';

    page.flash = { unlocked: true };
    render(screen([]));

    // The refusal comes back together with what uses the block now.
    page.flash = { usedAt: { 'violations/0': href } };
    act(() => {
        control('Remove block')!.click();
        root.render(screen([{ name: 'page "Team" (/team)', href }]));
    });

    expect(document.querySelector('[role=dialog]')?.textContent).toContain(
        'The page "Team" (/team) uses this block. Open the page',
    );
    expect(control('Open the page')?.getAttribute('href')).toBe(href);

    act(() => control('Cancel')!.click());
    await vi.waitFor(() =>
        expect(document.activeElement).toBe(control('Remove')),
    );
    expect(control('Remove')?.getAttribute('aria-disabled')).toBe('true');
});

test('a composite shows the blocks it is made of, and which settings they take', () => {
    const container = render(
        <BlockPage
            canManage={false}
            isLocked={false}
            parts={{ 'core/section': 'Section' }}
            usages={[]}
            block={{
                ...own,
                tree: {
                    type: 'core/section',
                    props: { width: 'wide', links: [{ $bind: 'link' }] },
                    children: [
                        {
                            type: 'site/gone',
                            props: { text: { $bind: 'text' }, level: 1 },
                            children: [],
                        },
                    ],
                },
            }}
        />,
    );
    const list = [...container.querySelectorAll('section')].find(
        ({ textContent }) => textContent?.startsWith('Made of'),
    )!;

    expect(
        [...list.querySelectorAll('dl > div')].map(
            ({ textContent }) => textContent,
        ),
    ).toEqual([
        'width: “wide”',
        'links: [from link]',
        'text: from text',
        'level: 1',
    ]);
    expect(list.querySelector('li li')?.textContent).toContain(
        'site/gone, which is not installed',
    );
    expect(control('Section')?.getAttribute('href')).toBe('/block');
});
