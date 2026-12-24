// @vitest-environment jsdom
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import type { Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, test, vi } from 'vite-plus/test';
import fixtures from '../blocks/shop/product/fixtures.json';
import Product from '../blocks/shop/product';

const { measure } = vi.hoisted(() => {
    vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);

    return { measure: vi.fn() };
});

vi.mock('@/lib/measure', () => ({ measure }));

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
    // Heard without the line through it.
    expect(document.querySelector('s')?.parentElement?.textContent).toBe(
        '€99.00 Before: €129.00',
    );
});
