// @vitest-environment jsdom
import { act } from 'react';
import type { ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import type { Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, test, vi } from 'vite-plus/test';
import Cart from '@/pages/modules/shop/site/cart';
import Checkout from '@/pages/modules/shop/site/checkout';
import Order from '@/pages/modules/shop/site/order';
import Thanks from '@/pages/modules/shop/site/thanks';
import Withdraw from '@/pages/modules/shop/site/withdraw';

const { measure, page, polled, stopped, visited } = vi.hoisted(() => {
    vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);

    return {
        page: { props: { errors: {} as Record<string, string> } },
        measure: vi.fn<(...said: unknown[]) => boolean>(),
        polled: vi.fn(),
        stopped: vi.fn(),
        visited: vi.fn(),
    };
});

vi.mock('@/lib/measure', () => ({ measure }));

vi.mock('@inertiajs/react', () => ({
    Form: ({
        children,
        action,
        method,
        hidden,
    }: {
        children: ReactNode | ((state: object) => ReactNode);
        action: string;
        method: string;
        hidden?: boolean;
    }) => (
        <form action={action} method={method} hidden={hidden}>
            {typeof children === 'function'
                ? children({ errors: {}, processing: false })
                : children}
        </form>
    ),
    router: { get: visited },
    usePage: () => page,
    usePoll: (interval: number) => {
        polled(interval);

        return { stop: stopped };
    },
}));

// Each word is its own name.
const words = new Proxy({} as never, { get: (_, name) => String(name) });
const line = {
    id: 7,
    title: 'Wool coat',
    options: [{ name: 'Size', value: 'M' }],
    image: null,
    href: '/products/wool-coat',
    quantity: 2,
    price: '€100.00',
    before: null,
    total: '€200.00',
    note: null,
    problem: null,
};
const amounts = {
    discount: null,
    shipping: null,
    total: '€200.00',
    vat: ['of which VAT 22%: €36.07'],
};
let root: Root;

const forms = () =>
    [...document.querySelectorAll('form')].map((form) => [
        form.method,
        form.getAttribute('action'),
        Object.fromEntries(new FormData(form)),
    ]);

beforeEach(() => {
    root = createRoot(document.body.appendChild(document.createElement('div')));
    page.props.errors = {};
});

afterEach(async () => {
    await act(async () => root.unmount());
    document.body.innerHTML = '';
    vi.clearAllMocks();
    vi.useRealTimers();
});

test('a line of the cart is changed and removed with a form each', async () => {
    page.props.errors = { 'lines.7': 'Only 3 left.' };
    const cart = {
        lines: [line, { ...line, id: 8, price: null, problem: 'Gone.' }],
        total: '€200.00',
        discount: null,
        code: null,
        codeProblem: null,
        words,
        action: '/shop/cart/lines',
        codeAction: '/shop/cart/code',
        checkout: null,
    };
    await act(async () => root.render(<Cart {...cart} />));

    expect(forms()).toEqual([
        ['post', '/shop/cart/lines', { line: '7', quantity: '2' }],
        ['post', '/shop/cart/lines', { line: '7', quantity: '0' }],
        // What is gone can only be removed.
        ['post', '/shop/cart/lines', { line: '8', quantity: '0' }],
        ['post', '/shop/cart/code', { code: '' }],
    ]);
    expect(
        document.getElementById('quantity-7')!.getAttribute('aria-describedby'),
    ).toBe('quantity-7-error');
    expect(document.body.textContent).toContain('Only 3 left.');
    expect(document.body.textContent).toContain('blocked');
    expect(document.querySelector('a[href="/shop/checkout"]')).toBeNull();

    await act(async () =>
        root.render(<Cart {...cart} checkout="/shop/checkout" />),
    );
    expect(document.querySelector('a[href="/shop/checkout"]')).not.toBeNull();

    await act(async () =>
        root.render(
            <Cart
                {...cart}
                code="TEN"
                codeProblem="This code has ended."
                discount={{ amount: '-€20.00', rest: '€180.00' }}
            />,
        ),
    );
    // One field for the code, and one button that takes it away.
    expect(forms().slice(-2)).toEqual([
        ['post', '/shop/cart/code', { code: 'TEN' }],
        ['post', '/shop/cart/code', { code: '' }],
    ]);
    expect(document.getElementById('code-error')!.textContent).toBe(
        'This code has ended.',
    );
    expect(document.body.textContent).toContain('rest€180.00');
});

test('a changed quantity keeps the focus, and the new total is said', async () => {
    const cart = {
        lines: [line],
        total: '€200.00',
        discount: null,
        code: null,
        codeProblem: null,
        words,
        action: '/shop/cart/lines',
        codeAction: '/shop/cart/code',
        checkout: null,
    };
    await act(async () => root.render(<Cart {...cart} />));
    const field = document.getElementById('quantity-7') as HTMLInputElement;
    field.focus();
    const said = document.querySelectorAll('[role=status]')[1];
    await act(async () =>
        root.render(
            <Cart
                {...cart}
                lines={[{ ...line, quantity: 3 }]}
                total="€300.00"
            />,
        ),
    );
    expect(document.activeElement).toBe(field);
    expect(field.value).toBe('3');
    expect(document.querySelectorAll('[role=status]')[1]).toBe(said);
    expect(said.textContent).toContain('€300.00');
});

const checkout = {
    lines: [line],
    amounts,
    countries: [
        { code: 'DE', name: 'Germany' },
        { code: 'IT', name: 'Italy' },
    ],
    country: 'IT' as string | null,
    delivers: 'We deliver to: Germany, Italy.',
    ways: [
        {
            id: 1,
            isPickup: false,
            price: '€5.90',
            name: 'Courier',
            days: '1–3',
            place: null,
        },
        {
            id: 2,
            isPickup: true,
            price: 'Free',
            name: 'At the shop',
            days: null,
            place: 'Via Po 1',
        },
    ],
    way: 1 as number | null,
    refused: null as string | null,
    codeProblem: null,
    billingCountries: [
        { code: 'IT', name: 'Italy' },
        { code: 'US', name: 'United States' },
    ],
    pages: [{ name: 'Conditions', href: '/conditions' }],
    providers: [
        { name: 'one', label: 'One' },
        { name: 'two', label: 'Two' },
    ],
    seen: '20000-abc',
    address: '/shop/checkout',
    cart: '/shop/cart',
    account: '/shop/account' as string | null,
    event: {
        items: [{ sku: 'CUP', quantity: 2, value: 10000 }],
        value: 20000,
        currency: 'EUR',
    },
    words,
    old: {} as Record<string, string>,
};

test('the country comes first, and then the rest with it', async () => {
    await act(async () =>
        root.render(
            <Checkout {...checkout} country={null} ways={[]} way={null} />,
        ),
    );
    expect(forms()).toHaveLength(1);
    expect(forms()[0].slice(0, 2)).toEqual(['get', '/shop/checkout']);

    await act(async () => root.render(<Checkout {...checkout} />));
    expect(forms()[0][2]).toEqual({ country: 'IT', way: '1' });
    const sent = forms()[1][2] as Record<string, string>;
    expect(forms()[1].slice(0, 2)).toEqual(['post', '/shop/checkout']);
    expect(sent).toMatchObject({
        country: 'IT',
        way: '1',
        seen: '20000-abc',
        provider: 'one',
        'shipping[name]': '',
    });
    // The box is never ticked for the visitor, and no amount is sent.
    expect(sent).not.toHaveProperty('accept');
    expect(sent).not.toHaveProperty('billing[name]');
    expect(
        Object.keys(sent).filter((name) => /total|price/.test(name)),
    ).toEqual([]);

    const region = document.getElementById('shipping.region');
    expect(region).toMatchObject({ required: true, maxLength: 2 });

    // What is ordered stands directly above the button.
    const text = document.body.textContent!;
    expect(text.indexOf('€200.00')).toBeLessThan(text.lastIndexOf('place'));
    expect(text).toContain('of which VAT 22%: €36.07');
});

test('another way is asked of the server, and nothing is ordered until its total is there', async () => {
    await act(async () => root.render(<Checkout {...checkout} />));
    expect(
        document.querySelector('a[href="/conditions"]')!.getAttribute('target'),
    ).toBe('_blank');
    await act(async () =>
        document
            .querySelector<HTMLInputElement>('[name=way][value="2"]')!
            .click(),
    );
    const order = () =>
        [...document.querySelectorAll('button')].find(
            (button) => button.textContent === 'place',
        )!;
    expect(visited).toHaveBeenCalledWith(
        '/shop/checkout',
        { country: 'IT', way: 2 },
        expect.objectContaining({ preserveState: true }),
    );
    expect(order().ariaDisabled).toBe('true');
    await act(async () => visited.mock.calls[0][2].onFinish());
    expect(order().ariaDisabled).not.toBe('true');

    // Who collects it gives one address, for the receipt.
    await act(async () => root.render(<Checkout {...checkout} way={2} />));
    const sent = forms()[1][2];
    expect(sent).toMatchObject({ way: '2', 'billing[name]': '' });
    expect(sent).not.toHaveProperty('shipping[name]');
    expect(document.body.textContent).toContain('your_address');
    expect(sent).not.toHaveProperty('other_billing');
    expect(
        document.querySelector('[name=other_billing]')!.closest('[hidden]'),
    ).not.toBeNull();
});

test('what was typed stays while another way or country is tried', async () => {
    await act(async () => root.render(<Checkout {...checkout} />));
    expect(document.querySelector('[role=status]')!.textContent).toBe(
        'total: €200.00',
    );
    const name = document.querySelector<HTMLInputElement>(
        '[name="shipping[name]"]',
    )!;
    name.value = 'Anna Rossi';
    await act(async () => root.render(<Checkout {...checkout} way={2} />));
    await act(async () =>
        root.render(<Checkout {...checkout} ways={[]} way={null} />),
    );
    expect(document.querySelectorAll('form')[1].hidden).toBe(true);
    expect(document.querySelector('[role=status]')!.textContent).toBe('');
    await act(async () => root.render(<Checkout {...checkout} />));
    expect(document.querySelectorAll('form')[1].hidden).toBe(false);
    expect(forms()[1][2]).toMatchObject({ 'shipping[name]': 'Anna Rossi' });
});

test('a country to which nothing goes has no form to order', async () => {
    await act(async () =>
        root.render(
            <Checkout
                {...checkout}
                ways={[]}
                way={null}
                refused="We cannot send this."
            />,
        ),
    );
    expect(forms()).toHaveLength(1);
    expect(document.querySelector('[role=alert]')!.textContent).toBe(
        'We cannot send this.',
    );
});

test('another address for the invoice opens its fields', async () => {
    await act(async () => root.render(<Checkout {...checkout} />));
    await act(async () =>
        document
            .querySelector<HTMLInputElement>('[name=other_billing]')!
            .click(),
    );
    expect(forms()[1][2]).toMatchObject({
        other_billing: '1',
        'billing[country]': 'IT',
        'billing[name]': '',
    });
});

test('Klarna is a choice until a company is typed, and nothing is chosen in its stead', async () => {
    const show = (names: string[], old: Record<string, string> = {}) =>
        act(async () =>
            root.render(
                <Checkout
                    {...checkout}
                    key={names.join()}
                    providers={names.map((name) => ({ name, label: name }))}
                    old={old}
                />,
            ),
        );
    const type = (kind: string, value: string) =>
        act(async () => {
            const field = document.querySelector<HTMLInputElement>(
                `[name="${kind}[company]"]`,
            )!;
            Object.getOwnPropertyDescriptor(
                HTMLInputElement.prototype,
                'value',
            )!.set!.call(field, value);
            field.dispatchEvent(new Event('input', { bubbles: true }));
        });
    const choices = () =>
        [...document.querySelectorAll<HTMLInputElement>('[name=provider]')].map(
            ({ value, checked }) => `${value}${checked ? '*' : ''}`,
        );

    await show(['stripe', 'klarna', 'paypal']);
    await act(async () =>
        document
            .querySelector<HTMLInputElement>('[name=provider][value=klarna]')!
            .click(),
    );
    expect(choices()).toEqual(['stripe', 'klarna*', 'paypal']);
    await type('shipping', 'Rossi srl');
    expect(choices()).toEqual(['stripe', 'paypal']);
    expect(document.body.textContent).toContain('klarna_company');

    // The invoice goes to a person.
    await act(async () =>
        document
            .querySelector<HTMLInputElement>('[name=other_billing]')!
            .click(),
    );
    expect(choices()).toEqual(['stripe', 'klarna*', 'paypal']);
    expect(document.body.textContent).not.toContain('klarna_company');
    await type('billing', 'Rossi srl');
    expect(choices()).toEqual(['stripe', 'paypal']);

    // One that is left alone is said, with what was refused.
    page.props.errors = { provider: 'Not with Klarna.' };
    await show(['stripe'], { provider: 'klarna' });
    expect(forms()[1][2]).toMatchObject({ provider: 'stripe' });
    expect(document.body.textContent).toContain('Not with Klarna.');
});

test('what was typed and what was refused is there without JavaScript', async () => {
    page.props.errors = {
        'shipping.city': 'Fill in this field.',
        form: 'Something changed.',
    };
    await act(async () =>
        root.render(
            <Checkout
                {...checkout}
                old={{
                    email: 'anna@example.com',
                    'shipping.name': 'Anna',
                    other_billing: '1',
                    'billing.country': 'US',
                    provider: 'two',
                }}
            />,
        ),
    );
    expect(forms()[1][2]).toMatchObject({
        email: 'anna@example.com',
        'shipping[name]': 'Anna',
        'billing[country]': 'US',
        provider: 'two',
    });
    const city = document.getElementById('shipping.city')!;
    expect(city.getAttribute('aria-invalid')).toBe('true');
    expect(
        document.getElementById(city.getAttribute('aria-describedby')!)!
            .textContent,
    ).toBe('Fill in this field.');
    expect(document.body.textContent).toContain('Something changed.');
});

const order = {
    order: {
        number: null,
        isTest: false,
        day: 'December 24, 2026',
        email: 'anna@example.com',
        lines: [line],
        amounts,
        way: { name: 'Courier', days: '1–3', place: null },
        address: ['Anna', 'Milano'],
        paidWith: null,
        state: 'waiting' as const,
        refunded: null,
        stateText: 'We are waiting.',
        isWaiting: true,
    },
    providers: [{ name: 'one', label: 'One' }],
    pay: null as string | null,
    giveUp: null as string | null,
    withdraw: null as string | null,
    words,
};

test('an order that waits for the payment asks again, for two minutes', async () => {
    vi.useFakeTimers();
    await act(async () => root.render(<Order {...order} />));
    expect(polled).toHaveBeenCalledWith(4000);
    expect(forms()).toEqual([]);
    await act(async () => vi.advanceTimersByTime(119_000));
    expect(stopped).not.toHaveBeenCalled();
    await act(async () => vi.advanceTimersByTime(2000));
    expect(stopped).toHaveBeenCalledTimes(1);
});

test('an order that is not paid can be paid or given up', async () => {
    await act(async () =>
        root.render(
            <Order
                {...order}
                order={{ ...order.order, isWaiting: false }}
                pay="/shop/orders/x/pay"
                giveUp="/shop/orders/x/give-up"
            />,
        ),
    );
    expect(polled).not.toHaveBeenCalled();
    expect(forms()).toEqual([
        ['post', '/shop/orders/x/pay', { provider: 'one' }],
        ['post', '/shop/orders/x/give-up', {}],
    ]);

    await act(async () =>
        root.render(
            <Order {...order} order={{ ...order.order, paidWith: 'Klarna' }} />,
        ),
    );
    expect(document.body.textContent).toContain('paid_withKlarna');
});

test('an order that was paid leads to the withdrawal', async () => {
    await act(async () =>
        root.render(<Order {...order} withdraw="/shop/orders/x/withdraw" />),
    );
    expect(
        document.querySelector('a[href="/shop/orders/x/withdraw"]'),
    ).not.toBeNull();
});

test('the beginning of the checkout is said once for each content of the cart', async () => {
    const show = (event: typeof checkout.event) =>
        act(async () => root.render(<Checkout {...checkout} event={event} />));

    // Nobody agreed to a tool: the browser keeps nothing.
    sessionStorage.clear();
    measure.mockReset().mockReturnValue(false);
    await show(checkout.event);
    expect(sessionStorage).toHaveLength(0);

    act(() => root.unmount());
    root = createRoot(document.body.firstElementChild!);
    measure.mockReset().mockReturnValue(true);
    await show(checkout.event);
    // Another way of delivery brings the same cart in another object.
    await show({ ...checkout.event });
    expect(measure.mock.calls).toEqual([['checkout_start', checkout.event]]);

    await show({ ...checkout.event, value: 10000 });
    expect(measure).toHaveBeenCalledTimes(2);
});

test('a purchase is said once, with the number that the server uses too', async () => {
    sessionStorage.clear();
    measure.mockReset().mockReturnValue(true);
    const event = { ...checkout.event, order: '1001' };
    const show = (one: typeof event | null) =>
        act(async () =>
            root.render(
                <Thanks
                    order={{ ...order.order, number: 1001 }}
                    href="/shop/thanks/order"
                    account="/shop/account"
                    event={one}
                    words={words}
                />,
            ),
        );
    await show(event);
    act(() => root.unmount());
    root = createRoot(document.body.firstElementChild!);
    await show({ ...event });
    expect(measure.mock.calls).toEqual([['purchase', event, '1001']]);
    // A test.
    await show(null);
    expect(measure).toHaveBeenCalledTimes(1);
});

test('a withdrawal takes two pages, and the second has one button', async () => {
    const props = {
        address: '/shop/orders/x/withdraw',
        confirm: null,
        isDone: false,
        number: 1001,
        isKnown: true,
        lines: [
            { id: 7, title: 'Cup', quantity: 2, may: true, chosen: 1 },
            { id: 8, title: 'Milk', quantity: 1, may: false, chosen: 0 },
        ],
        old: {
            number: '',
            name: 'Anna',
            email: 'anna@example.com',
            articles: '',
        },
        words,
    };
    await act(async () => root.render(<Withdraw {...props} />));
    expect(forms()).toEqual([
        [
            'post',
            '/shop/orders/x/withdraw',
            { name: 'Anna', email: 'anna@example.com', 'pieces[7]': '1' },
        ],
    ]);

    await act(async () =>
        root.render(
            <Withdraw
                {...props}
                confirm={{
                    number: '1001',
                    name: 'Anna',
                    email: 'anna@example.com',
                    what: ['2 × Cup'],
                }}
            />,
        ),
    );
    expect(forms()).toEqual([
        [
            'post',
            '/shop/orders/x/withdraw/confirm',
            { email: 'anna@example.com' },
        ],
    ]);
    expect(document.querySelectorAll('button')).toHaveLength(1);
    expect(document.body.textContent).toContain('2 × Cup');
});
