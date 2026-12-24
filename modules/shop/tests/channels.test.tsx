// @vitest-environment jsdom
import { act } from 'react';
import type { ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import type { Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, test, vi } from 'vite-plus/test';
import type { Chosen } from '@/pages/modules/shop/channel-parts';
import Channels from '@/pages/modules/shop/channels';
import type { ChannelsProps } from '@/pages/modules/shop/channels';
import ProductChannels from '@/pages/modules/shop/product-channels';

const { sent } = vi.hoisted(() => {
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

    return { sent: vi.fn() };
});

vi.mock('@inertiajs/react', () => ({
    Form: ({
        children,
        action,
        method,
        transform = (fields) => fields,
    }: {
        children: (state: object) => ReactNode;
        action: string;
        method: string;
        transform?: (fields: object) => object;
    }) => (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                sent(
                    method,
                    action,
                    transform(
                        Object.fromEntries(new FormData(event.currentTarget)),
                    ),
                );
            }}
        >
            {typeof children === 'function'
                ? children({ errors: {}, processing: false })
                : children}
        </form>
    ),
    Head: () => null,
    Link: ({ children }: { children: ReactNode }) => <a>{children}</a>,
    usePage: () => ({ url: '/admin/shop/channels' }),
}));

let root: Root;

const show = (page: ReactNode) => act(async () => root.render(page));
const buttons = () =>
    [...document.querySelectorAll('button')].map((button) =>
        (button.ariaLabel ?? button.textContent)?.trim(),
    );
const press = (name: string) =>
    act(async () =>
        [...document.querySelectorAll('button')]
            .findLast(
                (button) =>
                    (button.ariaLabel ?? button.textContent)?.trim() === name,
            )!
            .click(),
    );

beforeEach(() => {
    root = createRoot(document.body.appendChild(document.createElement('div')));
});

afterEach(async () => {
    await act(async () => root.unmount());
    document.body.innerHTML = '';
    vi.clearAllMocks();
});

const list = <T,>(data: T[]) => ({
    data,
    links: [],
    from: null,
    to: null,
    total: data.length,
    search: '',
});

const asked: Chosen = {
    choice: null,
    waiting: {
        id: 7,
        choice: 'in',
        reason: 'Clothes are allowed.',
        policy: 'https://example.org/policy',
        by_agent: true,
        by: null,
        at: '2027-03-01T10:00:00Z',
    },
    history: [],
};

const props: ChannelsProps = {
    channels: [{ name: 'google', title: 'Google Merchant Center' }],
    channel: {
        name: 'google',
        title: 'Google Merchant Center',
        connected: true,
        url: 'https://example.com/feeds/google-x.tsv',
        made_at: '2027-03-01T10:00:00Z',
        read_at: null,
        is_late: false,
        error: null,
        rows: 40,
        held_rows: 3,
        notes: [],
    },
    report: { in: 0, sent: 0, left_out: 0, with_warnings: 0, products: [] },
    categories: list([
        { slug: 'coats', name: 'Coats', products: 4, ...asked },
        {
            slug: 'hats',
            name: 'Hats',
            products: 1,
            choice: 'in' as const,
            waiting: null,
            history: [],
        },
    ]),
    products: list([]),
    mayChange: true,
};

test('an administrator puts a category in with a reason', async () => {
    await show(<Channels {...props} />);
    expect(buttons()).toContain('Take out: Hats');
    expect(buttons()).not.toContain('Put in: Hats');
    expect(buttons()).not.toContain('Follow its category: Hats');

    await press('Put in: Coats');
    await act(async () => {
        document.querySelector<HTMLTextAreaElement>('#reason')!.value =
            'Allowed.';
    });
    await press('Put in');
    expect(sent).toHaveBeenCalledExactlyOnceWith(
        'post',
        '/admin/shop/channels/google/choices',
        { category: 'coats', choice: 'in', reason: 'Allowed.', policy: '' },
    );
});

test('what an agent asks for is confirmed by its number, and a smaller file by its size', async () => {
    await show(<Channels {...props} />);
    await press('Confirm: Coats in Google Merchant Center');
    await press('Confirm');
    expect(sent).toHaveBeenLastCalledWith('post', '/admin/shop/choices/7', {});

    await press('Use the smaller file');
    await press('Use the smaller file');
    expect(sent).toHaveBeenLastCalledWith(
        'post',
        '/admin/shop/channels/google/file',
        { accepted: 3 },
    );
});

test('a file that is old, or that could not be made, is said', async () => {
    const channel = { ...props.channel, held_rows: null };
    await show(<Channels {...props} channel={{ ...channel, is_late: true }} />);
    expect(document.body.textContent).toContain('The file is old');

    await show(
        <Channels {...props} channel={{ ...channel, error: 'Full.' }} />,
    );
    expect(document.body.textContent).toContain('could not be madeFull.');
});

test('who is not an administrator only reads', async () => {
    await show(
        <Channels
            {...props}
            channel={{ ...props.channel, url: null }}
            mayChange={false}
        />,
    );
    expect(document.body.textContent).toContain('An AI agent asks for “In”');
    expect(buttons().filter((name) => name !== 'Search')).toEqual([]);
});

test('a product that is in and has an error is said to be left out', async () => {
    await show(
        <ProductChannels
            product={{
                id: 1,
                title: 'Coat',
                published: true,
                category: 'Coats',
            }}
            channels={[
                {
                    name: 'tiktok',
                    title: 'TikTok',
                    connected: true,
                    category: 'in',
                    choice: null,
                    waiting: null,
                    history: [],
                    problems: [
                        {
                            sku: null,
                            field: 'brand',
                            rule: 'missing',
                            severity: 'error',
                            message: 'TikTok asks for the brand.',
                        },
                    ],
                },
            ]}
            mayChange
        />,
    );
    expect(document.body.textContent).toContain('In, but left out');
    expect(document.body.textContent).toContain('TikTok asks for the brand.');
    expect(buttons()).toEqual(['Put in: Coat', 'Take out: Coat']);
});
