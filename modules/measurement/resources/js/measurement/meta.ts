import type { MeasuredEvent, MeasurementScript } from '@/lib/measure';
import { decimal, load, products, total } from '@/lib/measure-tool';

type Pixel = {
    (...call: unknown[]): void;
    /** From the script of Meta, once it is there. */
    callMethod?: (...call: unknown[]) => void;
    queue: unknown[][];
};

const names = {
    product_view: 'ViewContent',
    cart_add: 'AddToCart',
    checkout_start: 'InitiateCheckout',
    purchase: 'Purchase',
} as const;

/** https://developers.facebook.com/docs/meta-pixel/reference. Null for what Meta has no event for. */
function translated(event: MeasuredEvent): [string, ...object[]] | null {
    const { name, fields, id } = event;

    switch (name) {
        case 'page_view':
            return ['PageView'];
        case 'contact_click':
            return ['Contact'];
        case 'form_sent':
            return ['Lead', {}, ...(id ? [{ eventID: id }] : [])];
        case 'outbound_click':
        case 'file_download':
            return null;
        default:
            return [
                names[name],
                {
                    content_type: 'product',
                    contents: products(event).map(({ sku, quantity }) => ({
                        id: sku,
                        quantity,
                    })),
                    value: decimal(total(event), fields.currency),
                    currency: fields.currency,
                },
                // The same order from the server counts once.
                ...(name === 'purchase' ? [{ eventID: fields.order }] : []),
            ];
    }
}

const start: MeasurementScript = async (settings) => {
    const id = String(settings.pixelId);
    const pixel: Pixel = Object.assign(
        (...call: unknown[]) =>
            pixel.callMethod
                ? pixel.callMethod(...call)
                : void pixel.queue.push(call),
        {
            queue: [],
            loaded: true,
            version: '2.0',
            // Meta would count each new address by itself, and Narvi already says it.
            disablePushState: true,
        },
    );
    Object.assign(pixel, { push: pixel });
    Object.assign(window, { fbq: pixel, _fbq: pixel });
    // Without it Meta sends the text of the buttons that a visitor presses, and what the page says of itself.
    pixel('set', 'autoConfig', false, id);
    pixel('init', id);
    await load('https://connect.facebook.net/en_US/fbevents.js');

    return {
        send: (event) => {
            const call = translated(event);

            if (call) {
                pixel('track', ...call);
            }
        },
    };
};

export default start;
