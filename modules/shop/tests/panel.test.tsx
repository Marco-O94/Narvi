// @vitest-environment jsdom
import { chooseDay } from '@/components/date-field.testing';
import { act, useState } from 'react';
import type { ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import type { Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, test, vi } from 'vite-plus/test';
import { priced, typed, written } from '@/pages/modules/shop/amounts';
import Prices, { local, stepsOf } from '@/pages/modules/shop/prices';
import type { PricedVariant, PricesProps } from '@/pages/modules/shop/prices';
import Product from '@/pages/modules/shop/product';
import type { ProductProps, StoredProduct } from '@/pages/modules/shop/product';
import type { ProductHead } from '@/pages/modules/shop/product-parts';

const { sent, answer } = vi.hoisted(() => {
    vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);
    vi.stubGlobal('scrollTo', () => {});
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
        answer: {
            errors: {} as Record<string, string>,
            props: {},
            isDirty: true,
        },
    };
});

vi.mock('@inertiajs/react', () => ({
    Form: ({
        children,
        action,
    }: {
        children: (state: object) => ReactNode;
        action: string;
    }) => (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                sent('dialog', action);
            }}
        >
            {children({ errors: {}, processing: false })}
        </form>
    ),
    Head: () => null,
    Link: ({ children, href }: { children: ReactNode; href: string }) => (
        <a href={href}>{children}</a>
    ),
    router: {
        on: () => () => {},
        visit: (address: string, { method, data }: Record<string, unknown>) =>
            sent(method, address, data),
    },
    useForm: (initial: object | (() => object)) => {
        // eslint-disable-next-line react-hooks/rules-of-hooks
        const [data, setData] = useState(initial);
        // eslint-disable-next-line react-hooks/rules-of-hooks
        const [errors, setErrors] = useState({});
        let transform = (value: object) => value;
        const submit = (
            method: string,
            address: string,
            options: {
                onSuccess: (page: object) => void;
                onError: (errors: object) => void;
            },
        ) => {
            // As it leaves the browser: without what is undefined.
            sent(method, address, JSON.parse(JSON.stringify(transform(data))));
            setErrors(answer.errors);

            if (Object.keys(answer.errors).length > 0) {
                options.onError(answer.errors);
            } else {
                options.onSuccess({ props: answer.props });
            }
        };

        return {
            data,
            errors,
            isDirty: answer.isDirty,
            processing: false,
            setData: (name: string | object, value: unknown) =>
                setData((current) => ({
                    ...current,
                    ...(typeof name === 'string' ? { [name]: value } : name),
                })),
            transform: (callback: typeof transform) => {
                transform = callback;
            },
            submit,
            put: submit.bind(null, 'put'),
        };
    },
}));

let root: Root;

const field = (id: string) =>
    document.getElementById(id) as HTMLInputElement | null;
const type = (id: string, value: string) =>
    act(async () => {
        const input = field(id)!;
        Object.getOwnPropertyDescriptor(
            Object.getPrototypeOf(input),
            'value',
        )!.set!.call(input, value);
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });
const press = (name: string) =>
    act(async () =>
        [...document.querySelectorAll('button')]
            .find(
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
    answer.errors = {};
    answer.isDirty = true;
    vi.clearAllMocks();
});

test('an amount is read and written without a fraction', () => {
    expect(typed('19,99', 2)).toBe(1999);
    expect(typed('1.1', 2)).toBe(110);
    expect(typed(' 129 ', 2)).toBe(12900);
    expect(typed('1290', 0)).toBe(1290);
    expect(typed('', 2)).toBeNull();

    // The server refuses these, and nobody guesses.
    for (const text of ['1.234,50', '1.234', '-1', '12 €', '1e3']) {
        expect(typed(text, 2)).toBe(text);
    }

    expect(written(5, 2)).toBe('0.05');
    expect(written(1290, 0)).toBe('1290');
    expect(priced(1290, 'JPY')).toBe('1290 JPY');
    expect(priced(1290, 'KWD')).toBe('1.290 KWD');
});

const head: ProductHead = {
    id: 3,
    title: 'Wool coat',
    path: '/products/wool-coat',
    published: true,
    revision: 4,
    picture: '/storage/media/a.jpg',
    price: { from: 12000, to: 12000, currency: 'EUR' },
    waiting: 0,
    problems: 2,
};

const variant = (changed: Partial<PricedVariant> = {}): PricedVariant => ({
    sku: 'COAT-M',
    options: ['M'],
    picture: null,
    price: 12000,
    sale_price: null,
    sale_from: null,
    sale_until: '2027-04-20T22:00:30+00:00',
    now: 12000,
    earlier_price: null,
    waiting_price: null,
    seen: null,
    history: [],
    ...changed,
});

const prices: PricesProps = {
    product: head,
    variants: [
        variant({
            sku: 'COAT-S',
            options: ['S'],
            price: null,
            sale_until: null,
            now: null,
        }),
        variant(),
    ],
    currency: 'EUR',
    days: 30,
    mayChange: true,
};

test('prices are sent in cents on the revision that was read, and the errors come back to their variant', async () => {
    answer.errors = { 'prices.0.sale_price': 'Not lower than 100.00 EUR.' };
    await act(async () => root.render(<Prices {...prices} />));
    await press('Reduction and history of M');
    await type('sale_price-1', '99,5');
    await chooseDay('sale_from-1', '2027-03-02');
    await type('sale_from-1-time', '10:00');

    // Somebody else changed it meanwhile.
    await act(async () =>
        root.render(
            <Prices {...prices} product={{ ...prices.product, revision: 5 }} />,
        ),
    );
    // Who is at another variant is led to the one with the error.
    await press('Reduction and history of S');
    await press('Save prices');

    // The one without a price stays so, and the seconds of a moment that nobody touched stay.
    expect(sent).toHaveBeenCalledWith('put', '/admin/shop/products/3/prices', {
        revision: 4,
        prices: [
            {
                sku: 'COAT-M',
                price: 12000,
                sale_price: 9950,
                sale_from: new Date('2027-03-02T10:00')
                    .toISOString()
                    .replace('.000', ''),
                sale_until: '2027-04-20T22:00:30+00:00',
            },
        ],
    });
    expect(field('sale_price-1')!.getAttribute('aria-invalid')).toBe('true');
    expect(document.body.textContent).toContain('the sale price of M');
    expect(field('sale_price-1')!.value).toBe('99,5');
    expect(local(null)).toBe('');
});

test('the page says what visitors read, and who confirms the price of an agent', async () => {
    const asked = {
        price: 12000,
        sale_price: 5000,
        sale_from: null,
        sale_until: null,
    };
    const shown = {
        ...prices,
        mayChange: false,
        variants: [
            variant({ now: 9000, sale_price: 9000, earlier_price: 10000 }),
            variant({
                sku: 'B',
                options: ['B'],
                now: 9000,
                sale_price: 9000,
            }),
            variant({
                sku: 'C',
                options: ['C'],
                waiting_price: asked,
                seen: 'x',
            }),
        ],
    };
    await act(async () => root.render(<Prices {...shown} />));
    const text = () => document.body.textContent!;

    expect(text()).toContain(
        '100.00 is the lowest price of the 30 days before.',
    );
    expect(text()).toContain('An AI agent asks for a new price: C');
    expect(text()).toContain('50.00 EUR in place of 120.00 EUR');
    expect(text()).toContain('until an administrator confirms it');
    expect(field('price-0')!.disabled).toBe(true);
    expect(text()).not.toContain('Save prices');
    expect(text()).not.toContain('Confirm');

    await press('Reduction and history of B');
    expect(text()).toContain('It is not shown as a reduction');
});

test('the price of an agent is confirmed at once, and not while others are typed', async () => {
    const shown = {
        ...prices,
        variants: [
            variant({
                waiting_price: {
                    price: 9000,
                    sale_price: null,
                    sale_from: null,
                    sale_until: null,
                },
                seen: 'x',
            }),
        ],
    };
    await act(async () => root.render(<Prices {...shown} />));
    await press('Confirm the price of M');
    expect(sent).not.toHaveBeenCalled();
    expect(document.body.textContent).toContain(
        'Save or undo what you typed, then decide.',
    );

    answer.isDirty = false;
    await act(async () => root.render(<Prices key="clean" {...shown} />));
    await press('Confirm the price of M');
    expect(sent.mock.calls).toEqual([
        [
            'post',
            '/admin/shop/products/3/prices/waiting',
            { sku: 'COAT-M', revision: 4, seen: 'x' },
        ],
    ]);
});

test('the line of the history has a step where a reduction begins and ends', () => {
    const entry = (since: string, changed: object = {}) => ({
        id: 1,
        currency: 'EUR',
        public: true,
        since,
        price: 100,
        sale_price: null,
        sale_from: null,
        sale_until: null,
        ...changed,
    });
    const at = (day: number) => Date.UTC(2027, 0, day);
    const on = (day: number) => new Date(at(day)).toISOString();

    expect(
        stepsOf(
            [
                entry(on(10), {
                    sale_price: 80,
                    sale_from: on(12),
                    sale_until: on(14),
                }),
                entry(on(5), { price: 120 }),
                entry(on(1)),
            ],
            at(20),
        ),
    ).toEqual([
        [at(1), 100],
        [at(5), 120],
        [at(10), 100],
        [at(12), 80],
        [at(14), 100],
    ]);
});

const stored: StoredProduct = {
    id: 3,
    code: 'WOOL-COAT',
    slug: 'wool-coat',
    title: 'Wool coat',
    description: 'Warm.',
    warnings: null,
    title_by_ai: false,
    description_by_ai: true,
    status: 'published',
    brand: null,
    condition: 'new',
    category: null,
    options: [
        { name: 'Size', kind: 'size' },
        { name: 'Colour', kind: 'color' },
    ],
    details: { material: 'Wool' },
    pictures: [{ src: '/storage/media/a.jpg', alt: null }],
    vat_rate: 550,
    manufacturer: null,
    responsible_person: null,
    withdrawal: true,
    translations: {},
    variants: [
        {
            sku: 'COAT-M',
            options: ['M', 'Red'],
            gtin: null,
            mpn: null,
            picture: null,
            stock: 3,
            when_sold_out: 'stop',
            available_on: null,
            measure: null,
            measure_unit: null,
            currency: 'EUR',
            price: 12000,
            waiting_price: null,
        },
    ],
    path: '/products/wool-coat',
    picture_problems: [
        {
            src: '/storage/media/a.jpg',
            rule: 'dimensions',
            message: 'Too small.',
        },
    ],
    revision: 4,
};

const props: ProductProps = {
    product: stored,
    head,
    categories: [],
    language: 'en',
    languages: ['it'],
};

test('a product is sent whole, with the codes that it has', async () => {
    answer.props = { product: { ...stored, revision: 5 } };
    await act(async () => root.render(<Product {...props} />));

    expect(field('vat_rate')!.value).toBe('5.5');
    // The code that it has is only text.
    expect(field('sku-0')).toBeNull();
    expect(document.body.textContent).toContain('2 to repair');
    // An option of this kind says it for each variant.
    expect(field('size')).toBeNull();

    await press('Remove the option Size');
    await press('Add variant');
    await type('sku-1', 'COAT-B');
    await type('variant-1-0', 'Blue');
    await type('stock-1', '2');
    await press('Italian not shown');
    await type('it-title', 'Cappotto');
    await type('it-word-Red', 'Rosso');
    await press('Save');

    expect(sent).toHaveBeenCalledWith(
        'put',
        '/admin/shop/products/3',
        expect.objectContaining({
            revision: 4,
            status: 'published',
            vat_rate: 550,
            options: [{ name: 'Colour', kind: 'color' }],
            pictures: [{ src: '/storage/media/a.jpg', alt: '' }],
            translations: {
                it: {
                    title: 'Cappotto',
                    slug: '',
                    description: '',
                    warnings: '',
                    words: { Red: 'Rosso' },
                    title_by_ai: false,
                    description_by_ai: false,
                },
            },
        }),
    );
    const { variants } = sent.mock.calls[0][2];
    expect(variants).toHaveLength(2);
    expect(variants[1]).toEqual({
        sku: 'COAT-B',
        options: ['Blue'],
        gtin: '',
        mpn: '',
        picture: '',
        stock: 2,
        when_sold_out: 'stop',
        available_on: '',
        measure: null,
        measure_unit: '',
    });
    expect(variants[0].options).toEqual(['Red']);
    // An order may have lowered it since: only a stock that was changed is sent.
    expect(variants[0]).not.toHaveProperty('stock');

    // The next one is based on what was saved, and a language that nobody wrote is not there.
    await act(async () =>
        document
            .querySelector('[aria-label="More actions for Wool coat"]')!
            .dispatchEvent(
                new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }),
            ),
    );
    await act(async () =>
        [...document.querySelectorAll<HTMLElement>('[role=menuitem]')]
            .find((item) => item.textContent === 'Unpublish')!
            .click(),
    );
    expect(sent.mock.calls[1][2]).toMatchObject({
        revision: 5,
        status: 'draft',
        translations: { it: null },
    });
});

test('a stock is sent with the one that was read', async () => {
    answer.errors = { 'variants.0.stock': 'The stock went from 3 to 2.' };
    await act(async () => root.render(<Product {...props} />));
    await type('stock-0', '10');
    await press('Save');
    expect(sent.mock.calls[0][2].variants[0]).toMatchObject({
        stock: 10,
        stock_was: 3,
    });

    // The refused save brings the product as it is now.
    const now = structuredClone(stored);
    now.variants[0].stock = 2;
    await act(async () => root.render(<Product {...props} product={now} />));
    await press('Save');
    expect(sent.mock.calls[1][2].variants[0]).toMatchObject({
        stock: 10,
        stock_was: 2,
    });
});

test('a refused save names its field, opens what holds it and leads to it', async () => {
    answer.errors = {
        'translations.it.slug': 'Taken.',
        'variants.0.available_on': 'Not a day.',
    };
    await act(async () => root.render(<Product {...props} />));
    await press('Save');
    const text = document.body.textContent!;
    expect(text).toContain('2 fields need you');
    expect(field('it-slug')!.getAttribute('aria-invalid')).toBe('true');

    await press('the day of M, Red');
    expect(document.activeElement).toBe(field('available_on-0'));
    expect(document.body.textContent).toContain('Not a day.');
});

test('a new product begins as a draft with one variant', async () => {
    await act(async () =>
        root.render(<Product {...props} product={null} head={null} />),
    );
    await type('title', 'Hat');
    await type('sku-0', 'HAT');
    await press('Save draft');

    expect(sent.mock.calls[0].slice(0, 2)).toEqual([
        'post',
        '/admin/shop/products',
    ]);
    expect(sent.mock.calls[0][2]).toMatchObject({
        title: 'Hat',
        status: 'draft',
        vat_rate: null,
        variants: [{ sku: 'HAT', stock: 0 }],
    });
    expect(sent.mock.calls[0][2]).not.toHaveProperty('revision');
});

test('a text that a person changes is theirs, until they say that an AI wrote it', async () => {
    await act(async () => root.render(<Product {...props} />));
    const byAi = () =>
        // The last one says whether it can be sent back.
        [...document.querySelectorAll('[role=checkbox]')]
            .slice(0, -1)
            .map((box) => box.ariaChecked ?? box.getAttribute('aria-checked'));

    expect(document.body.textContent).toContain('Too small.');
    expect(
        document.querySelector('a[href="/products/wool-coat"]')?.textContent,
    ).toBe('View');
    expect(byAi()).toEqual(['false', 'true']);

    await type('description', 'Very warm.');
    expect(byAi()).toEqual(['false', 'false']);

    await act(async () =>
        document.querySelector<HTMLElement>('[role=checkbox]')!.click(),
    );
    await press('Save');
    expect(sent.mock.calls[0][2]).toMatchObject({
        title: 'Wool coat',
        title_by_ai: true,
        description: 'Very warm.',
        description_by_ai: false,
    });
});
