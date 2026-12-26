// @vitest-environment jsdom
import { act } from 'react';
import type { ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import type { Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, test, vi } from 'vite-plus/test';
import OrderPage from '@/pages/modules/shop/order';
import type { OrderProps } from '@/pages/modules/shop/order';
import Orders from '@/pages/modules/shop/orders';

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

    return { sent: vi.fn() };
});

vi.mock('@inertiajs/react', () => ({
    Form: ({
        children,
        action,
        transform = (data) => data,
    }: {
        children: ReactNode | ((state: object) => ReactNode);
        action: string;
        transform?: (data: object) => object;
    }) => (
        <form
            action={action}
            onSubmit={(event) => {
                event.preventDefault();
                sent(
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
    usePage: () => ({ url: '/admin/shop/orders' }),
    Link: ({ children, href }: { children: ReactNode; href: string }) => (
        <a href={href}>{children}</a>
    ),
    router: { on: () => () => {}, get: vi.fn() },
}));

let container: HTMLElement;
let root: Root;

beforeEach(() => {
    container = document.createElement('div');
    document.body.append(container);
    root = createRoot(container);
});

afterEach(() => {
    act(() => root.unmount());
    container.remove();
    sent.mockClear();
});

const row = {
    id: 7,
    number: 1001,
    status: 'paid' as const,
    is_test: false,
    country: 'IT',
    currency: 'EUR',
    total: 1590,
    refunded_total: 0,
    problem: null as string | null,
    placed_at: '2026-12-24T10:00:00+00:00',
};

const props: OrderProps = {
    order: {
        ...row,
        email: 'anna@example.com',
        phone: null,
        note: null,
        language: 'en',
        items_total: 1000,
        discount_total: 0,
        discount_code: null,
        shipping_total: 590,
        standard_shipping: 400,
        vat_total: 287,
        vat: [{ rate: 2200, gross: 1590, vat: 287 }],
        shipping: { kind: 'delivery', name: 'Courier', place: null },
        carrier: null,
        tracking: null,
        shipped_at: null,
        is_anonymised: false,
        addresses: {},
        lines: [
            {
                id: 3,
                sku: 'CUP',
                title: 'Cup',
                options: [],
                quantity: 3,
                unit_price: 333,
                total: 1000,
                discount: 0,
                paid: 1000,
                vat_rate: 2200,
                withdrawal: true,
                available_on: null,
                taken: 3,
                restocked: 0,
            },
        ],
    },
    payments: [
        {
            id: 'a',
            title: 'PayPal',
            status: 'paid',
            amount: 1590,
            currency: 'EUR',
            received: 1590,
            received_currency: 'EUR',
            charge: 'CAP-1',
            error: null,
            created_at: row.placed_at,
            paid_at: row.placed_at,
            extra: 0,
        },
    ],
    refunds: [],
    history: [],
    isPaid: true,
    mayRefund: true,
    isLocked: false,
    mails: [],
    withdrawals: [],
};

const show = (changed: Partial<OrderProps> = {}) =>
    act(() => root.render(<OrderPage {...props} {...changed} />));
const button = (text: string, within: ParentNode = document) =>
    [...within.querySelectorAll('button')].find((one) =>
        one.textContent?.startsWith(text),
    );
/** What the menu of the order offers. */
const items = () => {
    act(() => {
        container
            .querySelector('[aria-label="More actions for Order 1001"]')
            ?.dispatchEvent(
                new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }),
            );
    });

    return [...document.querySelectorAll<HTMLElement>('[role=menuitem]')];
};
const type = (id: string, value: string) =>
    act(() => {
        const input = document.getElementById(id) as HTMLInputElement;
        Object.getOwnPropertyDescriptor(
            HTMLInputElement.prototype,
            'value',
        )!.set!.call(input, value);
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });

test('a refund says its amount before anybody confirms it, and sends no amount for the pieces', () => {
    show({
        refunds: [
            {
                id: 'r',
                status: 'pending',
                amount: 333,
                currency: 'EUR',
                shipping: 0,
                lines: [{ line: 3, quantity: 1 }],
                free_amount: 0,
                reason: 'defect',
                is_outside: false,
                error: null,
                is_of_order: true,
                created_at: row.placed_at,
                done_at: null,
            },
        ],
    });
    act(() => button('Refund')!.click());
    const dialog = document.querySelector('[role="dialog"]')!;
    expect(button('Give back', dialog)!.ariaDisabled).toBe('true');

    // The second of three pieces is a cent more, as on the server.
    type('pieces-3', '1');
    expect(button('Give back', dialog)!.textContent).toBe('Give back 3.34 EUR');
    act(() => button('Choose all', dialog)!.click());
    // The cheapest delivery that was offered, and not the one that was chosen.
    expect(
        (document.getElementById('shipping') as HTMLInputElement).value,
    ).toBe('4.00');
    expect(button('Give back', dialog)!.textContent).toBe(
        'Give back 10.67 EUR',
    );
    type('free', 'much');
    expect(button('Give back', dialog)!.ariaDisabled).toBe('true');
    type('free', '');

    act(() => dialog.querySelector('form')!.requestSubmit());
    expect(sent).toHaveBeenLastCalledWith('/admin/shop/orders/7/refunds', {
        seen: 1,
        reason: 'withdrawal',
        pieces: [{ line: 3, quantity: 2, restock: false }],
        shipping: 400,
        free: null,
        elsewhere: false,
    });
});

test('only an administrator who typed the password sees the buttons for money', () => {
    show({ mayRefund: false });
    expect(button('Refund')).toBeUndefined();
    expect(items()).toEqual([]);
    expect(button('Mark as sent')).toBeDefined();

    show({ isLocked: true });
    expect(button('Refund')).toBeUndefined();
    expect(
        container.querySelector('a[href="/admin/shop/orders/7/unlock"]'),
    ).not.toBeNull();

    show();
    expect(button('Refund')).toBeDefined();
    const choices = items();
    expect(choices.map(({ textContent }) => textContent)).toEqual([
        'Change the address of its page',
        'Cancel order',
    ]);
    act(() => choices[1].click());
    act(() =>
        document
            .querySelector<HTMLFormElement>('[role=dialog] form')!
            .requestSubmit(),
    );
    expect(sent).toHaveBeenLastCalledWith('/admin/shop/orders/7/cancel', {});
});

test('a problem says what to do, and what a buyer or a carrier wrote is only text', () => {
    show({
        order: {
            ...props.order,
            status: 'shipped',
            shipped_at: row.placed_at,
            problem: 'twice',
            tracking: 'javascript:alert(1)',
            note: '<b>x</b>',
        },
        history: [
            {
                id: 1,
                at: row.placed_at,
                what: 'problem',
                user: null,
                data: { problem: 'twice' },
            },
        ],
    });
    expect(container.textContent).toContain('Two payments arrived');
    expect(container.textContent).toContain('A problem: paid twice');
    expect(container.querySelector('a[href^="javascript"]')).toBeNull();
    expect(container.textContent).toContain('<b>x</b>');

    show({
        order: {
            ...props.order,
            status: 'shipped',
            shipped_at: row.placed_at,
            tracking: 'https://example.org/t/1',
        },
    });
    expect(
        container.querySelector('a[href="https://example.org/t/1"]'),
    ).not.toBeNull();
});

test('a withdrawal fills in the refund, and a mail that failed can go again', () => {
    show({
        withdrawals: [
            {
                id: 4,
                number: '1001',
                name: 'Anna Rossi',
                email: 'anna@example.com',
                lines: [{ line: 3, quantity: 2 }],
                what: ['2 × Cup'],
                sent_at: row.placed_at,
                is_handled: false,
                order: '/admin/shop/orders/7',
                url: '/admin/shop/withdrawals/4/done',
            },
        ],
        mails: [
            {
                id: 9,
                kind: 'confirmation',
                status: 'failed',
                error: 'The mail server could not be reached.',
                at: row.placed_at,
            },
        ],
    });
    expect(container.textContent).toContain('Withdrawal to settle');
    expect(container.textContent).toContain('2 × Cup');
    expect(container.textContent).toContain('could not be reached');
    expect(
        container.querySelector(
            'form[action="/admin/shop/orders/7/mails/9/again"]',
        ),
    ).not.toBeNull();

    act(() => button('Refund these')!.click());
    expect(document.querySelector<HTMLInputElement>('#pieces-3')!.value).toBe(
        '2',
    );
    expect(document.querySelector<HTMLInputElement>('#shipping')!.value).toBe(
        '',
    );
});

test('who withdraws from the whole order gets the standard delivery back too', () => {
    show({
        withdrawals: [
            {
                id: 4,
                number: '1001',
                name: 'Anna Rossi',
                email: 'anna@example.com',
                lines: [{ line: 3, quantity: 3 }],
                what: ['3 × Cup'],
                sent_at: row.placed_at,
                is_handled: false,
                order: '/admin/shop/orders/7',
                url: '/admin/shop/withdrawals/4/done',
            },
        ],
    });
    act(() => button('Refund these')!.click());
    expect(document.querySelector<HTMLInputElement>('#shipping')!.value).toBe(
        '4.00',
    );
});

test('a refund never proposes more than the money that is left', () => {
    // 12.00 of the 15.90 went back for a complaint, so one piece of 3.33 is all that fits.
    const complaint = {
        id: 'r',
        status: 'done' as const,
        amount: 1200,
        currency: 'EUR',
        shipping: 0,
        lines: [],
        free_amount: 1200,
        reason: 'agreement',
        is_outside: false,
        error: null,
        is_of_order: true,
        created_at: row.placed_at,
        done_at: row.placed_at,
    };
    show({
        refunds: [complaint],
        withdrawals: [
            {
                id: 4,
                number: '1001',
                name: 'Anna Rossi',
                email: 'anna@example.com',
                lines: [{ line: 3, quantity: 3 }],
                what: ['3 × Cup'],
                sent_at: row.placed_at,
                is_handled: false,
                order: '/admin/shop/orders/7',
                url: '/admin/shop/withdrawals/4/done',
            },
        ],
    });
    act(() => button('Refund these')!.click());
    const dialog = document.querySelector('[role="dialog"]')!;
    const values = () =>
        ['pieces-3', 'shipping', 'free'].map(
            (id) => (document.getElementById(id) as HTMLInputElement).value,
        );
    expect(values()).toEqual(['1', '', '0.57']);
    expect(button('Give back', dialog)!.textContent).toBe('Give back 3.90 EUR');

    type('pieces-3', '2');
    expect(dialog.textContent).toContain(
        'This is more than what is left of the order: 3.90 EUR.',
    );
    expect(button('Give back', dialog)!.ariaDisabled).toBe('true');

    act(() => button('Choose all', dialog)!.click());
    expect(values()).toEqual(['1', '', '0.57']);
});

test('the list says what to send', () => {
    act(() =>
        root.render(
            <Orders
                orders={{
                    data: [
                        {
                            ...row,
                            refunded_total: 100,
                            problem: 'stock',
                            name: 'Anna Rossi',
                            url: '/admin/shop/orders/7',
                            has_failed_mail: true,
                        },
                    ],
                    links: [],
                    from: 1,
                    to: 1,
                    total: 1,
                    search: '',
                }}
                state="send"
                counts={{ send: 1, sent: 0, problem: 1, all: 1, test: 0 }}
                mayExport={false}
            />,
        ),
    );
    expect(container.textContent).toContain('Order 1001Anna Rossi, IT');
    expect(container.textContent).toContain('15.90 EUR');

    // The most urgent state has the badge, and the others are said under the name.
    expect(container.querySelector('tbody tr')?.textContent).toMatch(
        /^Order 1001Anna Rossi, IT, mail failed, to send, partly refunded.*Problem$/,
    );

    // The view of the tests is there once there is one.
    expect(container.textContent).not.toContain('Tests');
    expect(container.textContent).not.toContain('Download CSV');
});
