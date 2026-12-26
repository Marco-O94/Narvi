// @vitest-environment jsdom
import { dayIn } from '@/components/date-field.testing';
import { act, useState } from 'react';
import type { ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import type { Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, test, vi } from 'vite-plus/test';
import Delivery from '@/pages/modules/shop/delivery';
import type { DeliveryProps } from '@/pages/modules/shop/delivery';
import Discounts from '@/pages/modules/shop/discounts';
import type { Discount } from '@/pages/modules/shop/discounts';
import { local } from '@/pages/modules/shop/prices';
import Selling from '@/pages/modules/shop/selling';
import Vat from '@/pages/modules/shop/vat';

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
        method,
        transform = (data) => data,
    }: {
        children: ReactNode | ((state: object) => ReactNode);
        action: string;
        method: string;
        transform?: (data: object) => object;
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
    usePage: () => ({ url: '/admin/shop/discounts' }),
    Link: ({ children, href }: { children: ReactNode; href: string }) => (
        <a href={href}>{children}</a>
    ),
    router: { on: () => () => {} },
    useForm: (initial: object | (() => object)) => {
        // eslint-disable-next-line react-hooks/rules-of-hooks
        const [data, setData] = useState(initial);
        let transform = (value: object) => value;

        return {
            data,
            errors: {},
            isDirty: false,
            processing: false,
            setData: (name: string, value: unknown) =>
                setData((current) => ({ ...current, [name]: value })),
            transform: (callback: typeof transform) => {
                transform = callback;
            },
            put: (address: string) => sent('put', address, transform(data)),
        };
    },
}));

let root: Root;

const type = (input: HTMLInputElement, value: string) =>
    act(async () => {
        Object.getOwnPropertyDescriptor(
            HTMLInputElement.prototype,
            'value',
        )!.set!.call(input, value);
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });
const field = (id: string) => document.getElementById(id) as HTMLInputElement;
const press = (name: string) =>
    act(async () =>
        [...document.querySelectorAll('button')]
            .find(
                (button) =>
                    (button.ariaLabel ?? button.textContent)?.trim() === name,
            )!
            .click(),
    );

const cells = () =>
    [...document.querySelectorAll('tbody tr:first-child > *')].map(
        ({ textContent }) => textContent,
    );
/** What the menu of a row offers. */
const items = async (label: string) => {
    await act(async () => {
        document
            .querySelector(`[aria-label="${label}"]`)!
            .dispatchEvent(
                new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }),
            );
    });

    return [...document.querySelectorAll<HTMLElement>('[role=menuitem]')];
};
const names = (items: HTMLElement[]) =>
    items.map(({ textContent }) => textContent);

beforeEach(() => {
    root = createRoot(document.body.appendChild(document.createElement('div')));
});

afterEach(async () => {
    await act(async () => root.unmount());
    document.body.innerHTML = '';
    vi.clearAllMocks();
});

const delivery: DeliveryProps = {
    zones: [
        {
            id: 3,
            name: 'Italy',
            countries: ['IT'],
            url: '/admin/shop/zones/3',
            ways: [
                {
                    id: 5,
                    kind: 'delivery',
                    names: { en: 'Courier' },
                    price: 590,
                    free_from: 5000,
                    days_min: 1,
                    days_max: 3,
                    place: null,
                    is_active: true,
                    url: '/admin/shop/ways/5',
                },
            ],
        },
    ],
    pickups: [],
    countries: [
        { code: 'IT', name: 'Italy' },
        { code: 'DE', name: 'Germany' },
    ],
    languages: ['en'],
    currency: 'EUR',
};

test('a delivery method is sent in cents and whole days', async () => {
    await act(async () => root.render(<Delivery {...delivery} />));
    expect(cells()).toEqual(['Courier', '5.90', '50.00', '1 to 3', 'On', '']);

    await press('Add method to Italy');
    await type(field('names-en'), 'Express');
    await type(field('price'), '12,9');
    await press('Add method');
    // Two buttons have this name: that of the page is named after its zone.
    expect(sent.mock.calls[0]).toEqual([
        'post',
        '/admin/shop/ways',
        expect.objectContaining({
            kind: 'delivery',
            zone_id: 3,
            'names[en]': 'Express',
            price: 1290,
            free_from: null,
            days_min: null,
            days_max: null,
            is_active: true,
        }),
    ]);
});

test('a pickup has a place and no price', async () => {
    await act(async () => root.render(<Delivery {...delivery} zones={[]} />));
    await press('Add pickup');
    expect(field('price')).toBeNull();
    expect(field('place')).not.toBeNull();
});

test('the standard rates fill only what is empty, and nothing is saved by itself', async () => {
    await act(async () =>
        root.render(
            <Vat
                countries={[
                    { code: 'DE', name: 'Germany' },
                    { code: 'FI', name: 'Finland' },
                ]}
                homeRates={[2200, 400]}
                rates={[{ country: 'DE', home_rate: 2200, rate: 1800 }]}
                country="IT"
                isUsed
                standard={{ IT: 2200, DE: 1900, FI: 2550 }}
                seen="abc"
            />,
        ),
    );
    expect(document.body.textContent).toContain(
        'This is not tax or legal advice',
    );
    expect(document.body.textContent).toContain('3 missing.');
    await press('Propose the standard rates');
    expect(
        [...document.querySelectorAll('input')].map(({ value }) => value),
    ).toEqual(['18', '', '25.5', '']);
    expect(sent).not.toHaveBeenCalled();

    await type(document.querySelectorAll('input')[1], '5,5');
    await press('Save');
    expect(sent).toHaveBeenCalledWith('put', '/admin/shop/vat', {
        seen: 'abc',
        rates: [
            { country: 'DE', home_rate: 2200, rate: 1800 },
            { country: 'DE', home_rate: 400, rate: 550 },
            { country: 'FI', home_rate: 2200, rate: 2550 },
            { country: 'FI', home_rate: 400, rate: null },
        ],
    });
});

test('a code keeps its name and its moments, and one that was used stays', async () => {
    const discount: Discount = {
        id: 1,
        code: 'TEN',
        kind: 'percent',
        value: 1050,
        minimum: null,
        starts_at: null,
        ends_at: '2099-04-01T00:00:30Z',
        max_uses: 5,
        max_uses_each: null,
        is_active: true,
        uses: 5,
        url: '/admin/shop/discounts/1',
    };
    const list = {
        data: [discount, { ...discount, id: 2, code: 'NEW', uses: 0 }],
        search: '',
        links: [],
        current_page: 1,
        last_page: 1,
        total: 2,
        prev_page_url: null,
        next_page_url: null,
    } as unknown as Parameters<typeof Discounts>[0]['discounts'];
    await act(async () =>
        root.render(<Discounts discounts={list} currency="EUR" />),
    );
    expect(cells().slice(0, 2)).toEqual(['TEN', '10.5%']);
    expect(cells().slice(3, 5)).toEqual(['5 of 5', 'Used up']);
    const edit = await items('Actions for TEN');
    expect(names(edit)).toEqual(['Edit']);
    await act(async () => edit[0].click());
    expect(field('code').disabled).toBe(true);
    expect(`${dayIn('ends_at')}T${field('ends_at-time').value}`).toBe(
        local(discount.ends_at),
    );
    await type(field('max_uses'), '');
    await press('Save');
    expect(sent.mock.calls[0]).toEqual([
        'put',
        '/admin/shop/discounts/1',
        {
            code: 'TEN',
            kind: 'percent',
            value: 1050,
            minimum: null,
            starts_at: null,
            ends_at: '2099-04-01T00:00:30Z',
            max_uses: null,
            max_uses_each: null,
            is_active: true,
        },
    ]);
    await press('Cancel');
    expect(names(await items('Actions for NEW'))).toEqual([
        'Edit',
        'Delete code',
    ]);
});

test('the page says what is missing, and where to do it', async () => {
    const nothing = {
        country: 'IT',
        vat_note: null,
        orders_email: null,
        terms_page: '/conditions',
        privacy_page: null,
        withdrawal_page: null,
        guarantee_page: null,
    };
    await act(async () =>
        root.render(
            <Selling
                settings={{
                    ...nothing,
                    seller: {
                        name: 'Rossi',
                        address: null,
                        email: null,
                        phone: null,
                        tax_number: null,
                        register: null,
                    },
                    vat_mode: 'destination',
                    withdrawal_days: 14,
                    return_cost: 'customer',
                    keep_years: 10,
                }}
                countries={[
                    { code: 'DE', name: 'Germany' },
                    { code: 'IT', name: 'Italy' },
                ]}
                missing={['seller', 'delivery', 'payment', 'scheduler']}
                advice={['withdraw']}
                seen="abc"
            />,
        ),
    );
    expect(document.body.textContent).toContain('Visitors cannot buy yet');
    expect(document.body.textContent).toContain('line of cron');
    expect(document.body.textContent).toContain('/shop/withdraw in the footer');
    expect(
        document.querySelector('a[href="/admin/shop/delivery"]'),
    ).not.toBeNull();
    expect(
        document.querySelector('a[href="/admin/integrations"]'),
    ).not.toBeNull();

    expect(field('country').textContent).toBe('Italy');
    await type(field('withdrawal_days'), '30');
    await press('Save');
    expect(sent.mock.calls[0][2]).toMatchObject({
        seen: 'abc',
        country: 'IT',
        withdrawal_days: 30,
        keep_years: 10,
        terms_page: '/conditions',
        seller: { name: 'Rossi' },
    });
});
