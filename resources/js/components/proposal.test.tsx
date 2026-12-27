// @vitest-environment jsdom
import { act } from 'react';
import type { ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import { expect, test, vi } from 'vite-plus/test';
import type { BlockInstance } from '@/components/blocks/tree';
import Proposal from '@/pages/admin/pages/proposal';
import type { ProposalProps } from '@/pages/admin/pages/proposal';

vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);

const visit = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Form: () => null,
    Link: ({ href, children }: { href: string; children: ReactNode }) => (
        <a href={href}>{children}</a>
    ),
    router: { visit },
}));
vi.mock('@/routes/admin/blocks', () => ({
    index: { url: () => '/admin/blocks' },
}));
vi.mock('@/routes/admin/pages', () => ({ index: () => '', edit: () => '' }));
vi.mock('@/routes/admin/pages/proposal', () => ({
    preview: { url: (id: number) => `/admin/pages/${id}/proposal/preview` },
}));
vi.mock('@/actions/App/Http/Controllers/Admin/ProposalController', () => ({
    default: {
        accept: (ids: number[]) => `/accept/${ids.join('/')}`,
        destroy: { form: () => ({}) },
    },
}));

const catalogued = (name: string, title: string, children: string[] = []) => ({
    type: `core/${name}`,
    version: 1,
    kind: 'primitive' as const,
    title,
    description: title,
    props: { type: 'object' },
    children,
});
const block = (
    id: string,
    name: string,
    ...children: BlockInstance[]
): BlockInstance => ({
    id,
    type: `core/${name}`,
    version: 1,
    props: {},
    children,
});
const page = [
    block('top', 'section'),
    block(
        'middle',
        'section',
        block(
            'grid',
            'grid',
            block('left', 'box'),
            block('right', 'box', block('call', 'button')),
        ),
    ),
];

const props: ProposalProps = {
    page: { id: 7, title: 'About', path: '/about', published: true },
    proposal: {
        id: 3,
        outdated: false,
        keepRedirect: false,
        user: 'Ada',
        token: 'Agent',
        createdAt: '2026-12-24T10:00:00Z',
    },
    changes: {
        fields: [{ name: 'path', from: '/about', to: '/about-us' }],
        blocks: [
            {
                id: 'call',
                type: 'core/button',
                change: 'changed',
                props: [
                    {
                        name: 'href',
                        from: '/contact',
                        to: 'https://example.net',
                    },
                    { name: 'size', from: null, to: 'lg' },
                ],
            },
        ],
        moved: false,
    },
    held: [],
    catalogue: [
        catalogued('section', 'Section', ['*']),
        catalogued('grid', 'Grid', ['*']),
        catalogued('box', 'Box', ['*']),
        {
            ...catalogued('button', 'Button'),
            props: {
                type: 'object',
                properties: {
                    href: { type: 'string' },
                    size: { type: 'string', enum: ['md', 'lg'] },
                },
            },
        },
    ],
    blocks: { now: page, proposed: page },
};

const show = (changed: Partial<ProposalProps> = {}) => {
    const screen = document.body.appendChild(document.createElement('div'));
    const root = createRoot(screen);
    const render = (changed: Partial<ProposalProps>) =>
        act(() => root.render(<Proposal {...props} {...changed} />));
    render(changed);

    return {
        screen,
        render,
        accept: () =>
            [...screen.querySelectorAll('button')].find(
                ({ textContent }) => textContent === 'Accept and publish',
            ),
    };
};

test('a person sees what a picture of the page hides, and accepts that version', () => {
    const { screen, accept } = show();

    expect(screen.textContent).toContain('by Ada with the token “Agent”');
    // Neither the type nor the id: the name of the block and where it is.
    expect(screen.textContent).toContain(
        'Button in column 2 of 2, Grid, Section 2 of 2Link',
    );
    expect(screen.textContent).toContain('After: Large');
    expect(screen.textContent).toContain('https://example.net');
    expect(screen.textContent).toContain('/about answers “not found”');
    expect(
        [...screen.querySelectorAll('iframe')].map(({ src }) =>
            src.replace(window.location.origin, ''),
        ),
    ).toEqual(['/about', '/admin/pages/7/proposal/preview']);

    act(() => accept()!.click());
    expect(visit.mock.calls[0][0]).toBe('/accept/7/3');

    act(() => {
        visit.mock.calls[0][1].onError({ blocks: 'A block is gone.' });
    });
    expect(screen.textContent).toContain('A block is gone.');
});

test('a newer version that takes its place is shown, not only accepted', () => {
    const { screen, render } = show();
    const [now, proposed] = screen.querySelectorAll('iframe');

    render({ proposal: { ...props.proposal, id: 4 } });

    const after = screen.querySelectorAll('iframe');
    expect(after[0]).toBe(now);
    expect(after[1]).not.toBe(proposed);
});

test('a person reads what visitors will not see before the answer', () => {
    const message = 'The block "site/ring" waits for an administrator.';
    const { screen, accept } = show({ held: [{ type: 'site/ring', message }] });

    expect(screen.textContent).toContain(message);
    expect(
        screen.querySelector('a[href="/admin/blocks/site/ring"]'),
    ).not.toBeNull();
    expect(accept()).toBeDefined();
});

test('a version made before the last change of the page cannot be accepted', () => {
    const { screen, accept } = show({
        proposal: { ...props.proposal, outdated: true },
    });

    expect(accept()).toBeUndefined();
    expect(screen.textContent).toContain('The page has changed since');
});
