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

const { sent, answer } = vi.hoisted(() => {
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
        answer: { arrives: () => {}, url: '/admin/shop/channels' },
    };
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
    Link: ({ href, children }: { href: string; children: ReactNode }) => (
        <a href={href}>{children}</a>
    ),
    router: {
        on: () => () => {},
        get: (address: string, data: object) => sent('get', address, data),
        visit: (
            address: string,
            { method, onSuccess }: { method: string; onSuccess: () => void },
        ) => {
            answer.arrives = onSuccess;
            sent(method, address);
        },
    },
    usePage: () => ({ url: answer.url }),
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
    channels: [
        {
            name: 'google',
            title: 'Google Merchant Center',
            connected: true,
            waiting: 2,
        },
    ],
    asked: {
        total: 1,
        choices: [{ name: 'Coats', choice: null, waiting: asked.waiting! }],
    },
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
    const pressed = () =>
        [...document.querySelectorAll('[role="group"]')].map((group) => [
            group.ariaLabel,
            group.querySelector('[aria-pressed="true"]')?.textContent,
        ]);
    expect(pressed()).toEqual([
        ['Coats: in or out', undefined],
        ['Hats: in or out', 'In'],
    ]);

    await act(async () =>
        document
            .querySelector<HTMLButtonElement>(
                '[aria-label="Coats: in or out"] button',
            )!
            .click(),
    );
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

test('the products with their own choice have an address', async () => {
    await show(<Channels {...props} />);
    await press('Products with their own choice0');
    expect(sent).toHaveBeenLastCalledWith('get', '/admin/shop/channels', {
        view: 'products',
    });

    answer.url = '/admin/shop/channels?view=products';
    await show(<Channels key="products" {...props} />);
    answer.url = '/admin/shop/channels';
    expect(document.body.textContent).toContain(
        'Every product follows its category here',
    );
    await press('Categories2');
    expect(sent).toHaveBeenLastCalledWith('get', '/admin/shop/channels', {});
});

test('what an agent asks for is confirmed by its number, and a smaller file by its size', async () => {
    await show(<Channels {...props} />);
    await press('Confirm: Coats in Google Merchant Center');
    expect(sent).toHaveBeenLastCalledWith('post', '/admin/shop/choices/7');
    await press('Refuse: Coats in Google Merchant Center');
    expect(sent).toHaveBeenLastCalledWith('delete', '/admin/shop/choices/7');

    await press('Use the smaller file');
    await press('Use the smaller file');
    expect(sent).toHaveBeenLastCalledWith(
        'post',
        '/admin/shop/channels/google/file',
        { accepted: 3 },
    );
});

test('after one of several answers the keyboard goes on from the others', async () => {
    const waiting = (total: number) =>
        [1, 2].slice(-total).map((id) => ({
            name: `Hats ${id}`,
            choice: null,
            waiting: { ...asked.waiting!, id },
        }));
    await show(
        <Channels {...props} asked={{ total: 2, choices: waiting(2) }} />,
    );
    expect(document.body.textContent).toContain('asks for 2 changes');
    [...document.querySelectorAll('button')]
        .find(({ ariaLabel }) => ariaLabel?.startsWith('Confirm: Hats 1'))!
        .focus();
    await press('Confirm: Hats 1 in Google Merchant Center');
    await show(
        <Channels {...props} asked={{ total: 1, choices: waiting(1) }} />,
    );
    await act(async () => answer.arrives());
    await vi.waitFor(() =>
        expect(document.activeElement?.textContent).toMatch(
            /^An AI agent asks to put Hats 2/,
        ),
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
    expect(document.body.textContent).toContain(
        'An AI agent asks to put Coats in Google Merchant Center',
    );
    expect(
        buttons().filter((name) =>
            /^(In|Out|Confirm|Refuse|Make|Use|Change)/.test(name ?? ''),
        ),
    ).toEqual([]);
});

test('a product that is in and has an error is said to be left out, and each problem leads to its field', async () => {
    const channel = (name: string, title: string, isRefused: boolean) => ({
        name,
        title,
        connected: true,
        category: 'in' as const,
        choice: null,
        waiting: null,
        history: [],
        problems: [
            {
                sku: null,
                field: 'brand',
                rule: 'missing',
                severity: isRefused ? ('error' as const) : ('warning' as const),
                message: `${title} asks for the brand.`,
            },
            {
                sku: null,
                field: 'options',
                rule: 'kind',
                severity: 'warning' as const,
                message: `${title} has no field for the option "Glaze".`,
            },
        ],
    });
    await show(
        <ProductChannels
            product={{
                id: 1,
                title: 'Coat',
                path: '/products/coat',
                published: true,
                revision: 1,
                picture: null,
                price: null,
                waiting: 0,
                problems: 2,
                category: 'Coats',
            }}
            channels={[
                channel('google', 'Google Merchant Center', false),
                channel('tiktok', 'TikTok', true),
            ]}
            mayChange
        />,
    );
    const rows = [...document.querySelectorAll('tbody tr')].map(
        ({ textContent }) => textContent,
    );
    expect(rows[0]).toContain('In the file');
    expect(rows[1]).toContain('Left out');
    // One row for both channels, that names neither.
    expect(rows.slice(2)).toEqual([
        'The brand is missingFor what you make yourself it is the name of your shop.WarningErrorWrite the brand',
        'An option has no kindThe channel has no field for the option "Glaze".WarningWarningChoose the kind',
    ]);
    expect(
        document.querySelector('a[href="/admin/shop/products/1#brand"]'),
    ).not.toBeNull();
    expect(
        document.querySelector(
            '[aria-label="TikTok: in or out"] [aria-pressed="true"]',
        )?.textContent,
    ).toBe('As its category');
});
