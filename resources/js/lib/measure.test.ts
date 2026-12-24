// @vitest-environment jsdom
import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { afterEach, beforeEach, expect, test, vi } from 'vite-plus/test';
import type {
    MeasuredEvent,
    MeasuredPage,
    Measurement,
    Purpose,
} from '@/lib/measure';
import events from '../../../schemas/events.json';
import type { BlockForm } from '@/lib/block-form';

const sent = vi.hoisted(() => ({
    events: [] as MeasuredEvent[],
    pages: [] as MeasuredPage[],
    started: [] as unknown[],
    downloaded: 0,
    stopped: 0,
}));

vi.mock('@/lib/measure-scripts', () => ({
    scripts: {
        '../measurement/demo/counter.ts': () => {
            sent.downloaded++;

            return Promise.resolve({
                default: (settings: unknown) => {
                    sent.started.push(settings);

                    return {
                        send: (event: MeasuredEvent, page: MeasuredPage) => {
                            sent.events.push(event);
                            sent.pages.push(page);
                        },
                        stop: () => sent.stopped++,
                    };
                },
            });
        },
        '../measurement/demo/broken.ts': () =>
            Promise.reject(new Error('Unreachable.')),
        '../measurement/demo/throws.ts': () =>
            Promise.resolve({
                default: () => ({
                    send: () => {
                        throw new Error('It cannot send.');
                    },
                }),
            }),
    },
}));

const form = vi.hoisted(() => ({
    onSuccess: (_page: { flash: Record<string, unknown> }) => {},
}));

vi.mock('@inertiajs/react', () => ({
    Form: (props: typeof form) => {
        Object.assign(form, props);

        return null;
    },
}));

const adapter = (name: string, purpose: Purpose = 'necessary') => ({
    name: `demo/${name}`,
    title: name,
    purpose,
    settings: { property: 'A-1' },
    version: 'v1',
    leaves: ['_demo_'],
});
const settle = () => new Promise((done) => setTimeout(done));
const page = (
    url: string,
    tools?: Measurement['tools'],
    flash = {},
    consent: string | null = '1',
) => ({
    url,
    props: tools ? { measurement: { consent, tools } } : {},
    flash,
});

const forgetEverything = () => {
    for (const cookie of document.cookie.split('; ')) {
        document.cookie = `${cookie.split('=')[0]}=; path=/; max-age=0`;
    }

    localStorage.clear();
};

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
    Object.assign(sent, {
        events: [],
        pages: [],
        started: [],
        downloaded: 0,
        stopped: 0,
    });
    forgetEverything();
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

    expect(sent).toEqual({
        events: [],
        pages: [],
        started: [],
        downloaded: 0,
        stopped: 0,
    });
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

test('a tool is told where it happened, without what could be personal', async () => {
    vi.spyOn(document, 'referrer', 'get').mockReturnValue(
        'https://from.example/inbox?user=anna',
    );
    const show = (url: string, title: string, shown?: Promise<unknown>) =>
        measuring.measurePage(
            { url, props: { ...page(url, [adapter('counter')]).props, title } },
            shown,
        );
    const site = window.location.origin;

    show(
        '/about?email=anna@example.com&utm_source=news&utm_term=anna@example.com&utm_id=1234567890',
        'About',
    );
    let changeAddress = () => {};
    show(
        '/thanks/anna@example.com',
        'Thanks',
        new Promise<void>((done) => {
            changeAddress = done;
        }),
    );
    measuring.measure('contact_click', { kind: 'email' });
    await settle();
    expect(sent.pages).toHaveLength(1);

    changeAddress();
    await settle();
    expect(sent.pages).toEqual([
        {
            address: `${site}/about?utm_source=news&utm_id=1234567890`,
            title: 'About',
            referrer: 'https://from.example/',
        },
        {
            address: `${site}/`,
            title: 'Thanks',
            referrer: `${site}/about`,
        },
    ]);
});

test('a page in a frame of the panel is not a visit', async () => {
    const frame = vi
        .spyOn(window, 'frameElement', 'get')
        .mockReturnValue(document.createElement('iframe'));
    measuring.measurePage(page('/about', [adapter('counter')]));
    await settle();
    frame.mockRestore();

    expect(sent).toEqual({
        events: [],
        pages: [],
        started: [],
        downloaded: 0,
        stopped: 0,
    });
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
        ['outbound_click', { host: 'anna@example.com' }],
        ['file_download', { file: '/cv%20Anna%20Rossi.pdf' }],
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
    expect(sent.events.map(({ fields }) => fields)).toEqual([
        ...['telephone', 'email', 'message', 'message'].map((kind) => ({
            kind,
        })),
        { host: 'example.com' },
    ]);
});

test('a form that the browser sent without JavaScript is counted once', async () => {
    const sentForm = page('/contact', [adapter('counter')], {
        sent: '/contact/messages',
        sent_id: 'x-1',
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

    form.onSuccess({ flash: { sent: '/contact/messages', sent_id: 'x-1' } });
    await settle();
    expect(sent.events).toEqual([
        {
            name: 'form_sent',
            fields: { form: '/contact/messages' },
            // What the server says too, so that a tool counts it once.
            id: 'x-1',
        },
    ]);

    // The server names what the form did, or says that it counts as nothing.
    sent.events = [];
    const added = {
        name: 'cart_add',
        fields: { sku: 'HAT', quantity: 2, value: 2500, currency: 'EUR' },
        id: 'x-2',
    };
    form.onSuccess({ flash: { sent: '/shop/cart/add', measured: added } });
    form.onSuccess({ flash: { sent: '/shop/cart/add', measured: null } });
    await settle();
    expect(sent.events).toEqual([added]);
});

test('a form without JavaScript counts as what the server names', async () => {
    const fields = { sku: 'HAT', quantity: 2, value: 2500, currency: 'EUR' };
    measuring.measurePage(
        page('/products/hat', [adapter('counter')], {
            sent: '/shop/cart/add',
            measured: { name: 'cart_add', fields },
        }),
    );
    await settle();
    expect(sent.events.slice(1)).toEqual([{ name: 'cart_add', fields }]);
});

test('each event of the list passes with its example, and only its fields are wanted', async () => {
    const warn = vi.spyOn(console, 'warn').mockImplementation(() => {});
    measuring.measurePage(page('/', [adapter('counter')]));
    await settle();
    sent.events = [];

    for (const [name, { example }] of Object.entries(events)) {
        measuring.measure(name as 'page_view', example as never);
    }

    await settle();
    expect(warn).not.toHaveBeenCalled();
    expect(sent.events).toEqual(
        Object.entries(events).map(([name, { example }]) => ({
            name,
            fields: example,
        })),
    );
});

test('a link that leaves the site and a file are recognized by the address', async () => {
    document.body.innerHTML = `
        <a href="https://shop.example.com/a?b=c">Out</a><a href="//cdn.example.com">Out too</a>
        <a href="/files/price-list.PDF?v=2">File</a><a href="https://example.com/a.zip">Theirs</a>
        <a href="/export" download>Marked</a>
        <a href="/about">Page</a><a href="#team">Place</a><a href="${window.location.origin}/x">Same</a>
        <a href="javascript:void(0)">Code</a><a href="https://">Broken</a>`;
    measuring.measurePage(page('/', [adapter('counter')]));
    await settle();
    sent.events = [];

    for (const link of document.querySelectorAll('a')) {
        link.addEventListener('click', (event) => event.preventDefault());
        link.click();
    }

    await settle();
    expect(sent.events).toEqual([
        { name: 'outbound_click', fields: { host: 'shop.example.com' } },
        { name: 'outbound_click', fields: { host: 'cdn.example.com' } },
        { name: 'file_download', fields: { file: '/files/price-list.PDF' } },
        { name: 'file_download', fields: { file: '/a.zip' } },
        { name: 'file_download', fields: { file: '/export' } },
    ]);
});

const both = [adapter('counter', 'statistics'), adapter('ads', 'marketing')];

test('before the choice, and after a refusal, nothing is downloaded, sent or left', async () => {
    localStorage.setItem('_demo_old', '1');
    localStorage.setItem('mine', '1');
    document.cookie = '_demo_id=1; path=/';
    measuring.measurePage(page('/', both));
    measuring.measure('contact_click', { kind: 'email' });
    await settle();
    expect(sent.downloaded).toBe(0);
    expect(measuring.mustAsk()).toBe(true);
    expect(document.cookie).not.toContain('narvi_consent');

    measuring.choose([]);
    measuring.measure('contact_click', { kind: 'email' });
    await settle();
    expect(sent).toMatchObject({ downloaded: 0, events: [] });
    expect(measuring.mustAsk()).toBe(false);
    expect(measuring.choice()).toMatchObject({
        version: '1',
        date: expect.stringMatching(/^\d{4}-\d\d-\d\dT/),
        purposes: [],
        tools: ['demo/counter@v1', 'demo/ads@v1'],
        signal: false,
    });
    // Of an earlier yes.
    expect(document.cookie).not.toContain('_demo_id');
    expect(Object.keys(localStorage)).toEqual(['mine']);
});

test('a choice opens the gate for its purpose only, and the page of the choice is counted', async () => {
    const other = adapter('other', 'marketing');
    measuring.measurePage(page('/about', [...both.slice(0, 1), other]));
    measuring.choose(['statistics']);
    await settle();
    expect(sent).toMatchObject({
        downloaded: 1,
        events: [{ name: 'page_view', fields: { path: '/about' } }],
    });

    // The next page, and one more time the same answer.
    measuring.choose(['statistics']);
    measuring.measurePage(page('/contact', [...both.slice(0, 1), other]));
    await settle();
    expect(sent.events).toHaveLength(2);
    expect(sent.downloaded).toBe(1);
});

test('the product that is on the page when the visitor agrees is counted, and that of the page before is not', async () => {
    const view = { sku: 'COAT-M', value: 9900, currency: 'EUR' };
    measuring.measurePage(page('/products/hat', both));
    measuring.measure('product_view', { ...view, sku: 'HAT' });
    measuring.measurePage(page('/products/coat', both));
    measuring.measure('product_view', view);
    await settle();
    expect(sent.events).toEqual([]);

    measuring.choose(['statistics']);
    await settle();
    expect(sent.events).toEqual([
        { name: 'page_view', fields: { path: '/products/coat' } },
        { name: 'product_view', fields: view },
    ]);

    // The same answer again.
    measuring.choose(['statistics']);
    await settle();
    expect(sent.events).toHaveLength(2);
});

test('a yes is for the tool as it was set up then', async () => {
    const [statistics] = both;
    measuring.measurePage(page('/', [statistics]));
    measuring.choose(['statistics']);
    await settle();
    expect(sent.events).toHaveLength(1);

    // Now it records too, or goes to another server.
    measuring.measurePage(page('/a', [{ ...statistics, version: 'v2' }]));
    await settle();
    expect(measuring.mustAsk()).toBe(true);
    expect(sent.events).toHaveLength(1);
});

test('the longest start says whose cookie it is, when one tool stays and the other goes', () => {
    const tools = [
        { ...adapter('counter', 'statistics'), leaves: ['_ga'] },
        { ...adapter('ads', 'marketing'), leaves: ['_gcl_', '_gac_'] },
    ];

    for (const [purpose, left] of [
        ['statistics', '_ga _ga_ABC'],
        ['marketing', '_gac_gb_1 _gcl_au'],
    ] as const) {
        forgetEverything();

        for (const name of ['_ga', '_ga_ABC', '_gac_gb_1', '_gcl_au']) {
            document.cookie = `${name}=1; path=/`;
        }

        measuring.measurePage(page('/', tools));
        measuring.choose([purpose]);
        expect(
            document.cookie
                .split('; ')
                .map((cookie) => cookie.split('=')[0])
                .filter((name) => name.startsWith('_'))
                .sort()
                .join(' '),
        ).toBe(left);
    }
});

test('another version of the question, or a new tool, asks again and waits', async () => {
    const [statistics] = both;
    measuring.measurePage(page('/', [statistics]));
    measuring.choose(['statistics']);
    await settle();
    sent.events = [];

    // The tool that the visitor said yes to goes on.
    const added = { ...statistics, name: 'demo/other' };
    measuring.measurePage(page('/a', [statistics, added]));
    await settle();
    expect(measuring.mustAsk()).toBe(true);
    expect(sent.events).toHaveLength(1);

    measuring.measurePage(page('/b', [statistics], {}, '2'));
    await settle();
    expect(measuring.mustAsk()).toBe(true);
    expect(sent.events).toHaveLength(1);

    // Nobody can ask: the module of the question is off.
    measuring.measurePage(page('/c', [statistics], {}, null));
    await settle();
    expect(measuring.mustAsk()).toBe(false);
    expect(sent.events).toHaveLength(1);
});

test('who withdraws stops the tool, deletes what it left and gets a new page', async () => {
    const reload = vi.fn();
    vi.stubGlobal('location', {
        href: window.location.href,
        host: window.location.host,
        hostname: 'localhost',
        protocol: 'http:',
        reload,
    });
    measuring.measurePage(page('/', both));
    measuring.choose(['statistics']);
    await settle();
    document.cookie = '_demo_id=1; path=/';

    const goodbye = vi.fn();
    window.addEventListener('pagehide', goodbye);
    document.addEventListener('visibilitychange', goodbye);
    measuring.choose([]);
    // Before the page closes.
    measuring.measure('contact_click', { kind: 'email' });
    await settle();
    window.dispatchEvent(new Event('pagehide'));
    document.dispatchEvent(new Event('visibilitychange', { bubbles: true }));
    vi.unstubAllGlobals();

    expect(goodbye).not.toHaveBeenCalled();
    expect(sent.events).toHaveLength(1);
    expect(sent.stopped).toBe(1);
    expect(document.cookie).not.toContain('_demo_id');
    expect(reload).toHaveBeenCalledOnce();
});

test('a page that is measured by nothing is opened again when a tool of the page before runs', async () => {
    const reload = vi.fn();
    vi.stubGlobal('location', {
        href: window.location.href,
        host: window.location.host,
        hostname: 'localhost',
        protocol: 'http:',
        reload,
    });
    measuring.measurePage(page('/', both));
    measuring.choose(['statistics']);
    await settle();
    measuring.measurePage(page('/shop/orders/x', []));
    await settle();
    vi.unstubAllGlobals();

    expect(sent.events).toHaveLength(1);
    expect(sent.stopped).toBe(1);
    expect(reload).toHaveBeenCalledOnce();
});

test.each([
    ['globalPrivacyControl', true],
    ['doNotTrack', '1'],
])(
    'a browser with %s is not asked, and can still agree',
    async (name, value) => {
        Object.defineProperty(navigator, name, { value, configurable: true });

        try {
            measuring.measurePage(page('/', both));
            await settle();
            expect(measuring.mustAsk()).toBe(false);
            expect(sent.downloaded).toBe(0);

            measuring.choose(['statistics']);
            await settle();
            expect(sent.events).toHaveLength(1);
            expect(measuring.choice()?.signal).toBe(true);
        } finally {
            Reflect.deleteProperty(navigator, name);
        }
    },
);

test('the signal of a browser takes back a yes from before it, and what the tool left', async () => {
    document.cookie = `narvi_consent=${encodeURIComponent(
        JSON.stringify({
            version: '1',
            date: '2026-12-24',
            purposes: ['statistics'],
            tools: ['demo/counter@v1', 'demo/ads@v1'],
            signal: false,
        }),
    )}; path=/`;
    document.cookie = '_demo_id=1; path=/';
    Object.defineProperty(navigator, 'globalPrivacyControl', {
        value: true,
        configurable: true,
    });

    try {
        measuring.measurePage(page('/', both));
        await settle();
        expect(sent.downloaded).toBe(0);
        expect(measuring.mustAsk()).toBe(false);
        expect(document.cookie).not.toContain('_demo_id');
    } finally {
        Reflect.deleteProperty(navigator, 'globalPrivacyControl');
    }
});

test.each(['', '%', 'null', '"1"', encodeURIComponent('{"version":"1"}')])(
    'a cookie that is not a choice is none: %s',
    (value) => {
        document.cookie = `narvi_consent=${value}; path=/`;
        measuring.measurePage(page('/', both));

        expect(measuring.choice()).toBeNull();
        expect(measuring.mustAsk()).toBe(true);
    },
);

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
        await import('../../../tests/fixtures/modules/demo/measurement/counter');
    const { send, stop } = await counter({ property: 'A-1' });
    const add = () =>
        send(
            {
                name: 'cart_add',
                fields: { sku: 'A', quantity: 1, value: 1, currency: 'EUR' },
            },
            { address: '', title: '', referrer: '' },
        );
    add();
    stop?.();
    add();

    expect((window as unknown as { counted: unknown }).counted).toEqual([
        { property: 'A-1', add_to_cart: 'A' },
    ]);
});
