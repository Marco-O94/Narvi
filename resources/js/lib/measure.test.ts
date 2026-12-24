// @vitest-environment jsdom
import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { afterEach, beforeEach, expect, test, vi } from 'vite-plus/test';
import type { MeasuredEvent } from '@/lib/measure';
import type { BlockForm } from '@/lib/block-form';

const sent = vi.hoisted(() => ({
    events: [] as MeasuredEvent[],
    started: [] as unknown[],
    downloaded: 0,
}));

vi.mock('@/lib/measure-scripts', () => ({
    scripts: {
        '../measurement/shop/counter.ts': () => {
            sent.downloaded++;

            return Promise.resolve({
                default: (settings: unknown) => {
                    sent.started.push(settings);

                    return (event: MeasuredEvent) => sent.events.push(event);
                },
            });
        },
        '../measurement/shop/broken.ts': () =>
            Promise.reject(new Error('Unreachable.')),
        '../measurement/shop/throws.ts': () =>
            Promise.resolve({
                default: () => () => {
                    throw new Error('It cannot send.');
                },
            }),
    },
}));

const form = vi.hoisted(() => ({ onSuccess: () => {} }));

vi.mock('@inertiajs/react', () => ({
    Form: (props: typeof form) => {
        Object.assign(form, props);

        return null;
    },
}));

const adapter = (name: string, purpose = 'necessary') => ({
    script: `shop/${name}`,
    purpose,
    settings: { property: 'A-1' },
});
const settle = () => new Promise((done) => setTimeout(done));
const page = (
    url: string,
    measurement?: ReturnType<typeof adapter>[],
    flash = {},
) => ({ url, props: measurement ? { measurement } : {}, flash });

/** A new copy, as after the browser loads a page. */
let measuring: typeof import('@/lib/measure');
let listeners: AbortController;
const listenTo = document.addEventListener.bind(document);

beforeEach(async () => {
    vi.resetModules();
    // The copy of the test before must not hear the clicks of this one.
    listeners = new AbortController();
    document.addEventListener = (type: string, listener: never) =>
        listenTo(type, listener, {
            capture: true,
            signal: listeners.signal,
        });
    Object.assign(sent, { events: [], started: [], downloaded: 0 });
    measuring = await import('@/lib/measure');
});

afterEach(() => {
    document.body.innerHTML = '';
    listeners.abort();
    vi.restoreAllMocks();
});

test('with no adapter it does nothing', async () => {
    const listen = vi.spyOn(document, 'addEventListener');
    const fetched = vi.fn();
    vi.stubGlobal('fetch', fetched);

    measuring.measurePage(page('/about'));
    measuring.measure('form_sent', { form: '/contact/messages' });
    await settle();

    expect(sent).toEqual({ events: [], started: [], downloaded: 0 });
    expect(listen).not.toHaveBeenCalled();
    expect(fetched).not.toHaveBeenCalled();
});

test('an adapter gets each page once, without what follows the path', async () => {
    const show = (url: string, measured = true) =>
        measuring.measurePage(
            page(url, measured ? [adapter('counter')] : undefined),
        );

    show('/about?email=anna@example.com#team');
    show('/about?x=2');
    show('/contact');
    show('/admin', false);
    show('/contact');
    await settle();

    expect(sent.started).toEqual([{ property: 'A-1' }]);
    expect(sent.events).toEqual(
        ['/about', '/contact', '/contact'].map((path) => ({
            name: 'page_view',
            fields: { path },
        })),
    );
});

test('a page in a frame of the panel is not a visit', async () => {
    const frame = vi
        .spyOn(window, 'frameElement', 'get')
        .mockReturnValue(document.createElement('iframe'));
    measuring.measurePage(page('/about', [adapter('counter')]));
    await settle();
    frame.mockRestore();

    expect(sent).toEqual({ events: [], started: [], downloaded: 0 });
});

test('a field that is not in the list, or that could hold personal data, does not get through', async () => {
    const warn = vi.spyOn(console, 'warn').mockImplementation(() => {});
    measuring.measurePage(page('/', [adapter('counter')]));
    await settle();
    sent.events = [];

    measuring.measure('form_sent', {
        form: '/contact/messages',
        email: 'anna@example.com',
        message: 'Hello',
    } as never);
    measuring.measure('purchase', {
        order: 'N-12',
        value: 1000,
        currency: 'EUR',
        customer: 'Anna',
        items: [{ sku: 'A', quantity: 1, value: 1000, note: 'For Anna' }],
    } as never);
    await settle();

    expect(sent.events).toEqual([
        { name: 'form_sent', fields: { form: '/contact/messages' } },
        {
            name: 'purchase',
            fields: {
                order: 'N-12',
                items: [{ sku: 'A', quantity: 1, value: 1000 }],
                value: 1000,
                currency: 'EUR',
            },
        },
    ]);

    sent.events = [];
    const refused = [
        ['page_view', { path: '/thanks/anna@example.com' }],
        ['page_view', { path: '/thanks/anna%40example.com' }],
        ['page_view', { path: '/thanks/Anna%20Rossi' }],
        ['page_view', { path: '/thanks/%2B393331234567' }],
        ['contact_click', { kind: '+39 333 1234567' }],
        ['form_sent', { form: 'Hello, I am Anna' }],
        ['product_view', { sku: 'a b', value: 1, currency: 'EUR' }],
        ['cart_add', { sku: 'A', quantity: 0, value: 1, currency: 'EUR' }],
        ['cart_add', { sku: 'A', quantity: 1, value: 9.9, currency: 'EUR' }],
        ['checkout_start', { items: 'all', value: 1, currency: 'EUR' }],
        ['page_view', null],
        ['newsletter', { email: 'anna@example.com' }],
        ['constructor', {}],
    ] as const;

    for (const [name, fields] of refused) {
        measuring.measure(name as never, fields as never);
    }

    await settle();
    expect(sent.events).toEqual([]);
    expect(JSON.stringify(warn.mock.calls)).not.toContain('anna');
});

test('a contact is recognized by the address of the link', async () => {
    document.body.innerHTML = `
        <a href="tel:+390612345"><b>Call</b></a><a href="mailto:a@example.com"><b>Write</b></a>
        <a href="https://wa.me/39333"><b>Chat</b></a><a href="sms:333"><b>Text</b></a>
        <a href="https://example.com/wa.me"><b>Other</b></a><a href="/tel:"><b>Page</b></a><b>None</b>`;
    measuring.measurePage(page('/', [adapter('counter')]));
    await settle();
    sent.events = [];

    for (const text of document.querySelectorAll('b')) {
        text.addEventListener('click', (event) => {
            event.preventDefault();
            event.stopPropagation();
        });
        text.click();
    }

    await settle();
    expect(sent.events.map(({ fields }) => fields)).toEqual(
        ['telephone', 'email', 'message', 'message'].map((kind) => ({ kind })),
    );
});

test('a form that the browser sent without JavaScript is counted once', async () => {
    const sentForm = page('/contact', [adapter('counter')], {
        sent: '/contact/messages',
    });
    measuring.measurePage(sentForm);
    measuring.measurePage(sentForm);
    await settle();

    expect(sent.events.map(({ name }) => name)).toEqual([
        'page_view',
        'form_sent',
    ]);
});

test('a form is counted when the server accepts it', async () => {
    const { BlockForm: Form } = await import('@/lib/block-form');
    measuring.measurePage(page('/', [adapter('counter')]));
    renderToStaticMarkup(
        createElement(Form as typeof BlockForm, {
            action: '/contact/messages',
            children: () => null,
        }),
    );
    await settle();
    sent.events = [];

    form.onSuccess();
    await settle();
    expect(sent.events).toEqual([
        { name: 'form_sent', fields: { form: '/contact/messages' } },
    ]);
});

test('a script that needs consent is not downloaded', async () => {
    measuring.measurePage(
        page('/', [
            adapter('counter', 'statistics'),
            adapter('counter', 'marketing'),
        ]),
    );
    await settle();

    expect(sent.downloaded).toBe(0);
});

test('a tool that cannot be reached, or that fails, stops neither the page nor the others', async () => {
    const error = vi.spyOn(console, 'error').mockImplementation(() => {});
    measuring.measurePage(
        page('/', [adapter('broken'), adapter('throws'), adapter('counter')]),
    );
    await settle();

    expect(sent.events).toHaveLength(1);
    expect(error).toHaveBeenCalledTimes(2);
});

test('a script waits for the page', async () => {
    const state = vi
        .spyOn(document, 'readyState', 'get')
        .mockReturnValue('interactive');
    measuring.measurePage(page('/', [adapter('counter')]));
    await settle();
    expect(sent.downloaded).toBe(0);

    state.mockReturnValue('complete');
    window.dispatchEvent(new Event('load'));
    await settle();
    expect(sent.events).toHaveLength(1);
});

test('the script of the test module translates the names', async () => {
    const { default: counter } =
        await import('../../../tests/fixtures/modules/shop/measurement/counter');
    const send = await counter({ property: 'A-1' });
    send({
        name: 'cart_add',
        fields: { sku: 'A', quantity: 1, value: 1, currency: 'EUR' },
    });

    expect((window as unknown as { counted: unknown }).counted).toEqual([
        { property: 'A-1', add_to_cart: 'A' },
    ]);
});
