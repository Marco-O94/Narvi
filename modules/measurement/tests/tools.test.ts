// @vitest-environment jsdom
import { afterEach, beforeEach, expect, test, vi } from 'vite-plus/test';
import type { Measurement, Purpose } from '@/lib/measure';
import names from '../src/Tools/names.json';
import events from '../../../schemas/events.json';
import { decimal } from '@/lib/measure-tool';

type Call = unknown[];

/** What each script of a company would put in the page, and what the adapter then told it. */
const told: Call[] = [];
const requested: HTMLScriptElement[] = [];
let isReachable = true;
const page = window as unknown as Record<string, unknown>;
const listen =
    (name: string) =>
    (...call: unknown[]) =>
        told.push([name, ...call]);
const queued = (name: string) =>
    Array.from(page[name] as ArrayLike<unknown>, (call) =>
        Array.from(call as ArrayLike<unknown>),
    );

const tools: Record<
    keyof typeof names,
    {
        settings: Record<string, unknown>;
        script: string;
        /** What the script of the company does when it is there. */
        arrives?: () => void;
        calls: () => Call[];
        /** The name of an event in a call, or undefined when it is not one. */
        named: (call: Call) => unknown;
        purchase: unknown;
        cart: unknown;
        purpose?: Purpose;
    }
> = {
    matomo: {
        settings: { address: 'https://stats.example/m/', site: 3 },
        script: 'https://stats.example/m/matomo.js',
        calls: () => queued('_paq'),
        named: ([name]) =>
            String(name).startsWith('track') ? String(name) : undefined,
        purchase: ['trackEcommerceOrder', 'N-12', 258],
        cart: ['trackEvent', 'Shop', 'cart_add', 'CHAIR-1', 129],
    },
    'google-analytics': {
        settings: { measurementId: 'G-ABC123' },
        script: 'https://www.googletagmanager.com/gtag/js?id=G-ABC123',
        calls: () => queued('dataLayer'),
        named: ([kind, name]) => (kind === 'event' ? name : undefined),
        purchase: [
            'event',
            'purchase',
            {
                send_to: 'G-ABC123',
                transaction_id: 'N-12',
                value: 258,
                currency: 'EUR',
                items: [{ item_id: 'CHAIR-1', quantity: 2, price: 129 }],
            },
        ],
        cart: [
            'event',
            'add_to_cart',
            {
                send_to: 'G-ABC123',
                value: 129,
                currency: 'EUR',
                items: [{ item_id: 'CHAIR-1', quantity: 1, price: 129 }],
            },
        ],
    },
    plausible: {
        settings: { address: 'https://plausible.io', script: 'pa-abcde' },
        script: 'https://plausible.io/js/pa-abcde.js',
        arrives: () => (page.plausible = listen('plausible')),
        calls: () => told,
        named: ([, name]) => name,
        purchase: [
            'plausible',
            'purchase',
            { revenue: { currency: 'EUR', amount: 258 } },
        ],
        cart: ['plausible', 'cart_add', { props: { sku: 'CHAIR-1' } }],
    },
    posthog: {
        settings: { region: 'eu', projectKey: 'phc_abc' },
        script: 'https://eu-assets.i.posthog.com/static/array.js',
        arrives: () =>
            (page.posthog = {
                init: listen('init'),
                capture: listen('capture'),
            }),
        calls: () => told,
        named: ([kind, name]) => (kind === 'capture' ? name : undefined),
        purchase: [
            'capture',
            'purchase',
            {
                order: 'N-12',
                items: [{ sku: 'CHAIR-1', quantity: 2, value: 129 }],
                value: 258,
                currency: 'EUR',
            },
        ],
        cart: [
            'capture',
            'cart_add',
            {
                items: [{ sku: 'CHAIR-1', quantity: 1, value: 129 }],
                value: 129,
                currency: 'EUR',
            },
        ],
    },
    umami: {
        settings: {
            address: 'https://cloud.umami.is',
            website: '94db1cb1-74f4-4a40-ad6c-962362670409',
        },
        script: 'https://cloud.umami.is/script.js',
        arrives: () =>
            (page.umami = {
                track: (payload: (own: object) => object) =>
                    told.push([payload({ website: 'W', url: '/x?email=a' })]),
            }),
        calls: () => told,
        named: ([payload]) => (payload as { name?: string }).name ?? 'pageview',
        purchase: [
            expect.objectContaining({
                website: 'W',
                url: '/about?utm_source=news',
                data: { order: 'N-12', revenue: 258, currency: 'EUR' },
            }),
        ],
        cart: [
            expect.objectContaining({
                data: { sku: 'CHAIR-1', value: 129, currency: 'EUR' },
            }),
        ],
    },
    'google-ads': {
        purpose: 'marketing',
        settings: {
            conversionId: 'AW-123456',
            formLabel: 'form1',
            contactLabel: 'contact1',
            purchaseLabel: 'order1',
            personalised: true,
        },
        script: 'https://www.googletagmanager.com/gtag/js?id=AW-123456',
        calls: () => queued('dataLayer'),
        named: ([kind, name]) => (kind === 'event' ? name : undefined),
        purchase: [
            'event',
            'conversion',
            {
                send_to: 'AW-123456/order1',
                value: 258,
                currency: 'EUR',
                transaction_id: 'N-12',
            },
        ],
        cart: [
            'event',
            'add_to_cart',
            {
                send_to: 'AW-123456',
                value: 129,
                items: [{ id: 'CHAIR-1', google_business_vertical: 'retail' }],
            },
        ],
    },
    meta: {
        purpose: 'marketing',
        settings: { pixelId: '123456789' },
        script: 'https://connect.facebook.net/en_US/fbevents.js',
        calls: () => Array.from((page.fbq as { queue: Call[] }).queue),
        named: ([kind, name]) => (kind === 'track' ? name : undefined),
        purchase: [
            'track',
            'Purchase',
            {
                content_type: 'product',
                contents: [{ id: 'CHAIR-1', quantity: 2 }],
                value: 258,
                currency: 'EUR',
            },
            { eventID: 'N-12' },
        ],
        cart: [
            'track',
            'AddToCart',
            {
                content_type: 'product',
                contents: [{ id: 'CHAIR-1', quantity: 1 }],
                value: 129,
                currency: 'EUR',
            },
        ],
    },
    openai: {
        purpose: 'marketing',
        settings: { pixelId: 'pixel-1' },
        script: 'https://bzrcdn.openai.com/sdk/oaiq.min.js',
        calls: () => Array.from((page.oaiq as { q: Call[] }).q),
        named: ([kind, name, , options]) =>
            kind === 'measure'
                ? ((options as { custom_event_name?: string } | undefined)
                      ?.custom_event_name ?? name)
                : undefined,
        purchase: [
            'measure',
            'order_created',
            {
                type: 'contents',
                amount: 25800,
                currency: 'EUR',
                contents: [
                    {
                        id: 'CHAIR-1',
                        content_type: 'product',
                        quantity: 2,
                        amount: 12900,
                        currency: 'EUR',
                    },
                ],
            },
            { event_id: 'N-12' },
        ],
        cart: expect.arrayContaining(['items_added']),
    },
    tiktok: {
        purpose: 'marketing',
        settings: { pixelId: 'C4ABCDEFGH' },
        script: 'https://analytics.tiktok.com/i18n/pixel/events.js?sdkid=C4ABCDEFGH&lib=ttq',
        calls: () => queued('ttq'),
        named: ([kind, name]) =>
            kind === 'page' ? 'page' : kind === 'track' ? name : undefined,
        purchase: [
            'track',
            'Purchase',
            {
                contents: [
                    {
                        content_id: 'CHAIR-1',
                        content_type: 'product',
                        quantity: 2,
                        price: 129,
                    },
                ],
                value: 258,
                currency: 'EUR',
            },
            { event_id: 'N-12' },
        ],
        cart: expect.arrayContaining(['AddToCart']),
    },
};
const all = Object.keys(tools) as (keyof typeof names)[];

const connected = (
    name: keyof typeof names,
    settings = tools[name].settings,
): Measurement['tools'][number] => ({
    name: `measurement/${name}`,
    title: name,
    purpose: tools[name].purpose ?? 'statistics',
    settings,
    version: 'v1',
    leaves: [],
});
const settle = () => new Promise((done) => setTimeout(done, 20));
const show = async (...given: Measurement['tools']) => {
    const measuring = await import('@/lib/measure');
    measuring.measurePage({
        url: '/about?email=anna@example.com&utm_source=news&utm_term=anna@example.com',
        props: { title: 'About', measurement: { consent: '1', tools: given } },
    });

    return measuring;
};

beforeEach(() => {
    vi.resetModules();
    told.length = 0;
    requested.length = 0;
    isReachable = true;
    document.cookie = 'narvi_consent=; path=/; max-age=0';

    for (const name of [
        '_paq',
        'dataLayer',
        'plausible',
        'posthog',
        'umami',
        'fbq',
        '_fbq',
        'oaiq',
        'ttq',
    ]) {
        delete page[name];
    }

    vi.spyOn(document.head, 'append').mockImplementation((script) => {
        requested.push(script as HTMLScriptElement);
        setTimeout(() => {
            if (!isReachable) {
                requested.at(-1)?.dispatchEvent(new Event('error'));

                return;
            }

            for (const { script: address, arrives } of Object.values(tools)) {
                if (address === (script as HTMLScriptElement).src) {
                    arrives?.();
                }
            }

            (script as HTMLScriptElement).dispatchEvent(new Event('load'));
        });
    });
});

afterEach(() => {
    vi.restoreAllMocks();
});

test.each(all)(
    '%s loads after the yes and gets each event under its own name',
    async (name) => {
        const { script, calls, named, purpose, purchase, cart } = tools[name];
        const { choose, measure } = await show(connected(name));
        measure('contact_click', { kind: 'email' });
        await settle();
        expect(requested).toEqual([]);

        choose([]);
        measure('contact_click', { kind: 'email' });
        await settle();
        expect(requested).toEqual([]);

        choose([purpose ?? 'statistics']);
        // The script is downloaded first, which takes the time it takes.
        await vi.waitFor(() =>
            expect(calls().map(named).filter(Boolean)).toHaveLength(1),
        );
        expect(requested.map(({ src }) => src)).toEqual([script]);

        const got: Record<string, unknown> = {
            page_view: calls().map(named).filter(Boolean).join(),
        };

        for (const [event, { example }] of Object.entries(events)) {
            if (event !== 'page_view') {
                const before = calls().length;
                measure(event as 'page_view', example as never);
                await settle();
                const sent = calls().slice(before);
                const [first] = sent.map(named).filter(Boolean);

                if (first) {
                    got[event] = first;
                }

                if (event === 'purchase') {
                    expect(sent).toContainEqual(purchase);
                }

                if (event === 'cart_add') {
                    expect(sent).toContainEqual(cart);
                }
            }
        }

        expect(got).toEqual(names[name]);
        expect(JSON.stringify(calls())).not.toContain('anna');
    },
);

test.each(all)(
    '%s that does not answer breaks neither the page nor the others',
    async (name) => {
        const error = vi.spyOn(console, 'error').mockImplementation(() => {});
        isReachable = false;
        const { choose, measure } = await show(connected(name));
        choose(['statistics', 'marketing']);
        measure('contact_click', { kind: 'email' });
        await vi.waitFor(() => expect(error).toHaveBeenCalled());
        await settle();

        expect(requested).toHaveLength(1);
        expect(error).toHaveBeenCalledOnce();
    },
);

test.each([
    ['meta', { eventID: 'x-1' }],
    ['openai', { event_id: 'x-1' }],
    ['tiktok', { event_id: 'x-1' }],
])(
    '%s gets the id of a form, with which it counts once what the server says too',
    async (name, id) => {
        const { calls } = tools[name];
        const { choose, measure } = await show(connected(name));
        choose(['marketing']);
        await vi.waitFor(() => expect(calls().length).toBeGreaterThan(0));
        measure('form_sent', { form: '/contact/messages' }, 'x-1');
        await settle();

        expect(calls().at(-1)?.at(-1)).toEqual(id);
    },
);

test('Google gets only the signals that the visitor agreed to, and one script for both tools', async () => {
    const both = [connected('google-analytics'), connected('google-ads')];
    const signals = () =>
        queued('dataLayer').filter(([kind]) => kind === 'consent');
    const denied = {
        ad_storage: 'denied',
        ad_user_data: 'denied',
        ad_personalization: 'denied',
        analytics_storage: 'denied',
    };
    const { choose, measure } = await show(...both);
    choose(['statistics']);
    await vi.waitFor(() => expect(signals()).toHaveLength(2));
    expect(signals()).toEqual([
        ['consent', 'default', denied],
        ['consent', 'update', { analytics_storage: 'granted' }],
    ]);
    // Before anything that measures.
    expect(queued('dataLayer')[0][0]).toBe('consent');

    choose(['statistics', 'marketing']);
    await vi.waitFor(() => expect(signals()).toHaveLength(3));
    expect(signals().slice(2)).toEqual([
        [
            'consent',
            'update',
            {
                ad_storage: 'granted',
                ad_user_data: 'granted',
                ad_personalization: 'granted',
            },
        ],
    ]);
    expect(requested).toHaveLength(1);

    // Each event goes to one of them by name.
    measure('form_sent', { form: '/contact/messages' });
    await settle();
    expect(
        queued('dataLayer')
            .filter(([kind]) => kind === 'event')
            .every(([, , fields]) => (fields as { send_to?: string }).send_to),
    ).toBe(true);
});

test('an amount has the digits of ISO 4217, whatever the browser thinks', () => {
    // ServerEventsTest.php has the same.
    for (const [currency, amount] of [
        ['EUR', 1299],
        ['HUF', 1299],
        ['IQD', 129.9],
        ['JPY', 129900],
    ] as const) {
        expect(decimal(129900, currency)).toBe(amount);
    }
});

test('Google Ads without labels and without audiences gets no event', async () => {
    const { choose, measure } = await show(
        connected('google-ads', { conversionId: 'AW-123456' }),
    );
    choose(['marketing']);
    measure('form_sent', { form: '/contact/messages' });
    measure('product_view', { sku: 'A', value: 1, currency: 'EUR' });
    await vi.waitFor(() => expect(requested).toHaveLength(1));
    await settle();

    const sent = queued('dataLayer');
    expect(sent.filter(([kind]) => kind === 'event')).toEqual([]);
    expect(JSON.stringify(sent)).not.toContain('"ad_personalization":"granted');
});

test('Matomo and PostHog leave nothing in the browser unless the owner says so', async () => {
    const start = async (name: 'matomo' | 'posthog', settings = {}) => {
        const { default: begin } = await import(
            `../resources/js/measurement/${name}.ts`
        );
        await begin({ ...tools[name].settings, ...settings });
    };
    await start('matomo');
    expect(queued('_paq').slice(0, 2)).toEqual([
        ['disableCookies'],
        ['disableBrowserFeatureDetection'],
    ]);
    await start('matomo', { cookies: true });
    expect(queued('_paq')[0][0]).toBe('setTrackerUrl');

    await start('posthog', { recordings: true });
    await start('posthog', { recordings: true, cookies: true });
    expect(told.map(([, , options]) => options)).toEqual([
        expect.objectContaining({
            cookieless_mode: 'always',
            disable_session_recording: true,
            autocapture: false,
        }),
        expect.objectContaining({
            persistence: 'localStorage+cookie',
            disable_session_recording: false,
        }),
    ]);
});

test('what PostHog and Plausible read of the address by themselves is replaced', async () => {
    const { choose } = await show(connected('posthog'), connected('plausible'));
    const options = vi.fn();
    tools.plausible.arrives = () => {
        options((page.plausible as { o: object }).o);
        page.plausible = listen('plausible');
    };
    choose(['statistics']);
    // Each got its page view.
    await vi.waitFor(() =>
        expect(new Set(told.map(([kind]) => kind))).toEqual(
            new Set(['capture', 'init', 'plausible']),
        ),
    );

    const [, , posthog] = told.find(([kind]) => kind === 'init') as [
        string,
        string,
        { before_send: (event: object) => object },
    ];
    const here = `${window.location.origin}/about?email=anna@example.com`;
    const needed = {
        token: 'phc_abc',
        distinct_id: 'x',
        $session_id: 's',
        $host: 'site.example',
        $browser: 'Chrome',
    };
    expect(
        posthog.before_send({
            event: '$pageview',
            properties: {
                ...needed,
                $current_url: here,
                $pathname: '/thanks/anna@example.com',
                $session_entry_url: `${window.location.origin}/thanks/anna@example.com`,
                $session_entry_utm_term: 'anna@example.com',
                $prev_pageview_pathname: '/thanks/anna@example.com',
                utm_term: 'anna@example.com',
                gclid: 'click',
                title: 'Anna',
            },
            $set_once: { $initial_current_url: here },
        }),
    ).toEqual({
        event: '$pageview',
        properties: {
            ...needed,
            $current_url: `${window.location.origin}/about?utm_source=news`,
            $pathname: '/about',
            utm_source: 'news',
            $referrer: '$direct',
            $referring_domain: '$direct',
            title: 'About',
        },
    });
    // A recording has no address of its own, and keeps what it needs.
    const recording = {
        event: '$snapshot',
        properties: { ...needed, $snapshot_data: [{ type: 4 }] },
    };
    expect(posthog.before_send(structuredClone(recording))).toEqual(recording);
    const [{ transformRequest }] = options.mock.calls[0] as [
        { transformRequest: (request: object) => object },
    ];
    expect(transformRequest({ n: 'pageview', u: here })).toEqual({
        n: 'pageview',
        u: `${window.location.origin}/about?utm_source=news`,
        r: null,
    });
});
