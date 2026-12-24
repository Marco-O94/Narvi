// @vitest-environment jsdom
import { act } from 'react';
import type { ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import type { Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, test, vi } from 'vite-plus/test';
import List from '../blocks/shop/list';
import listFixtures from '../blocks/shop/list/fixtures.json';
import fixtures from '../blocks/shop/product/fixtures.json';
import Product from '../blocks/shop/product';
import { FormResultContext } from '@/lib/block-form';

const { measure } = vi.hoisted(() => {
    vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);

    return { measure: vi.fn() };
});

vi.mock('@/lib/measure', () => ({ measure, measureForm: vi.fn() }));
vi.mock('@inertiajs/react', () => ({
    Form: ({
        children,
        action,
    }: {
        children: (state: object) => ReactNode;
        action: string;
    }) => (
        <form action={action}>
            {children({ errors: {}, processing: false, wasSuccessful: false })}
        </form>
    ),
}));

type Props = Parameters<typeof Product>[0];
const [whole, card] = fixtures.map(
    ({ props, data }) => ({ ...props, data }) as unknown as Props,
);
let root: Root;

beforeEach(() => {
    root = createRoot(document.body.appendChild(document.createElement('div')));
});

afterEach(async () => {
    await act(async () => root.unmount());
    document.body.innerHTML = '';
    measure.mockClear();
});

test('a product that is shown whole is measured once for each variant', async () => {
    await act(async () => root.render(<Product {...whole} />));
    // The same answer again, as a page that asks for fresh data gets it.
    await act(async () => root.render(<Product {...structuredClone(whole)} />));
    expect(measure.mock.calls).toEqual([
        ['product_view', { sku: 'COAT-M', value: 9900, currency: 'EUR' }],
    ]);

    const other = structuredClone(whole);
    other.data.event!.sku = 'COAT-L';
    await act(async () => root.render(<Product {...other} />));
    expect(measure).toHaveBeenLastCalledWith('product_view', {
        sku: 'COAT-L',
        value: 9900,
        currency: 'EUR',
    });
});

test('a card is not a product that somebody looked at', async () => {
    await act(async () => root.render(<Product {...card} />));
    expect(measure).not.toHaveBeenCalled();
});

test('the chosen variant is said, and the others are links', async () => {
    await act(async () => root.render(<Product {...whole} />));
    const options = [...document.querySelectorAll('nav[aria-label=Size] a')];

    expect(
        options.map((option) => [
            option.getAttribute('href'),
            option.getAttribute('aria-current'),
        ]),
    ).toEqual([
        ['/products/wool-coat?sku=COAT-M', 'true'],
        ['/products/wool-coat?sku=COAT-L', null],
    ]);
    expect(document.querySelector('s')?.textContent).toBe('€129.00');
    // Heard in words, without the line through it.
    expect(document.querySelector('s')?.previousSibling?.textContent).toBe(
        ' Before: €129.00',
    );
    expect(document.querySelector('s')?.ariaHidden).toBe('true');
});

test('a small picture takes the place of the large one', async () => {
    const pictures = [
        { src: '/storage/media/front.jpg', alt: 'Front' },
        { src: '/storage/media/back.jpg', alt: 'Back' },
    ];
    await act(async () =>
        root.render(<Product {...whole} data={{ ...whole.data, pictures }} />),
    );
    const buttons = [
        ...document.querySelectorAll<HTMLElement>('button[aria-pressed]'),
    ];
    const shown = () => [
        document.querySelector('img')?.alt,
        ...buttons.map((button) => button.ariaPressed),
    ];
    expect(shown()).toEqual(['Front', 'true', 'false']);

    await act(async () => buttons[1].click());
    expect(shown()).toEqual(['Back', 'false', 'true']);
});

test('a card says one exception, and the price before in words', async () => {
    const { data } = listFixtures[0] as unknown as Parameters<typeof List>[0];
    const [coat] = data.products;
    await act(async () =>
        root.render(
            <List
                data={{
                    ...data,
                    products: [
                        coat,
                        {
                            ...coat,
                            href: '/products/other',
                            availability: 'Out of stock',
                        },
                    ],
                }}
            />,
        ),
    );
    const [reduced, gone] = [...document.querySelectorAll('li')];
    expect(reduced.textContent).toContain('Reduced');
    expect(gone.textContent).toContain('Out of stock');
    expect(gone.textContent).not.toContain('Reduced');
    expect(gone.querySelector('s')?.textContent).toBe('€129.00');
    expect(gone.querySelector('s')?.previousSibling?.textContent).toBe(
        ' Before: €129.00',
    );
});

test('a product goes into the cart, also without JavaScript', async () => {
    const answered = (result: {
        sent?: string;
        errors: Record<string, string>;
    }) =>
        act(async () => {
            root.unmount();
            root = createRoot(document.body.firstElementChild!);
            root.render(
                <FormResultContext value={result}>
                    <Product {...whole} />
                </FormResultContext>,
            );
        });

    await answered({ errors: {} });
    const form = document.querySelector('form')!;
    expect(form.getAttribute('action')).toMatch(/^\/shop\/cart\/add#/);
    expect(Object.fromEntries(new FormData(form))).toEqual({
        sku: 'COAT-M',
        language: 'en',
        quantity: '1',
    });
    expect(document.querySelector('[role=status]')!.textContent).toBe('');

    await answered({ sent: '/shop/cart/add', errors: {} });
    expect(
        document.querySelector('[role=status] a')!.getAttribute('href'),
    ).toBe('/shop/cart');

    await answered({ errors: { form: 'Only 3 left.' } });
    const input = document.querySelector('[name=quantity]')!;
    expect(input.getAttribute('aria-invalid')).toBe('true');
    expect(
        document.getElementById(input.getAttribute('aria-describedby')!)!
            .textContent,
    ).toBe('Only 3 left.');

    // Nobody can buy: nothing to send.
    await act(async () =>
        root.render(
            <Product {...whole} data={{ ...whole.data, buy: undefined }} />,
        ),
    );
    expect(document.querySelector('form :is(input, button)')).toBeNull();
    expect(document.querySelector('[role=alert]')).toBeNull();

    // The last piece went to somebody else while this one was asking for it.
    await act(async () => root.unmount());
    root = createRoot(document.body.firstElementChild!);
    await act(async () =>
        root.render(
            <FormResultContext value={{ errors: { form: 'Sold out.' } }}>
                <Product {...whole} data={{ ...whole.data, buy: undefined }} />
            </FormResultContext>,
        ),
    );
    expect(document.querySelector('[role=alert]')!.textContent).toBe(
        'Sold out.',
    );
});
