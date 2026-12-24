import type { MeasuredEvent, MeasurementScript } from '@/lib/measure';
import { decimal, load, products, total } from '@/lib/measure-tool';

/** A list of calls until the script of TikTok is there, which then runs them and answers by itself. */
type Pixel = unknown[] & Record<string, unknown>;

const methods = [
    'page',
    'track',
    'identify',
    'instances',
    'debug',
    'on',
    'off',
    'once',
    'ready',
    'alias',
    'group',
    'enableCookie',
    'disableCookie',
    'holdConsent',
    'revokeConsent',
    'grantConsent',
];

const names = {
    product_view: 'ViewContent',
    cart_add: 'AddToCart',
    checkout_start: 'InitiateCheckout',
    purchase: 'Purchase',
} as const;

/** https://ads.tiktok.com/help/article/standard-events-parameters. Null for what is not sent. */
function translated(event: MeasuredEvent): [string, ...object[]] | null {
    const { name, fields, id } = event;

    switch (name) {
        case 'contact_click':
            return ['Contact'];
        case 'file_download':
            return ['Download'];
        case 'form_sent':
            return ['SubmitForm', {}, ...(id ? [{ event_id: id }] : [])];
        case 'page_view':
        case 'outbound_click':
            return null;
        default:
            return [
                names[name],
                {
                    contents: products(event).map(
                        ({ sku, quantity, value }) => ({
                            content_id: sku,
                            content_type: 'product',
                            quantity,
                            price: decimal(value, fields.currency),
                        }),
                    ),
                    value: decimal(total(event), fields.currency),
                    currency: fields.currency,
                },
                // The same order from the server counts once.
                ...(name === 'purchase' ? [{ event_id: fields.order }] : []),
            ];
    }
}

function waiting(): Pixel {
    const queue = [] as unknown as Pixel;

    for (const method of methods) {
        queue[method] = (...call: unknown[]) => queue.push([method, ...call]);
    }

    return queue;
}

const start: MeasurementScript = async (settings) => {
    const id = String(settings.pixelId);
    const address = 'https://analytics.tiktok.com/i18n/pixel/events.js';
    const pixels: Record<string, Pixel> = {
        [id]: Object.assign(waiting(), { _u: address }),
    };
    const tell = (method: string, ...call: unknown[]) =>
        (
            window as unknown as {
                ttq: Record<string, (...call: unknown[]) => void>;
            }
        ).ttq[method](...call);
    Object.assign(window, {
        TiktokAnalyticsObject: 'ttq',
        ttq: Object.assign(waiting(), {
            methods,
            instance: (name: string) => pixels[name] ?? waiting(),
            _i: pixels,
            _t: { [id]: Date.now() },
            // TikTok would count each new address by itself, and Narvi already says it.
            _o: { [id]: { historyObserver: false } },
        }),
    });
    await load(`${address}?sdkid=${id}&lib=ttq`);

    return {
        send: (event) => {
            const call = translated(event);

            if (event.name === 'page_view') {
                tell('page');
            } else if (call) {
                tell('track', ...call);
            }
        },
    };
};

export default start;
