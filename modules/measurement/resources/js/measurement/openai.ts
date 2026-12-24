import type { MeasuredEvent, MeasurementScript } from '@/lib/measure';
import { load, products, total } from '@/lib/measure-tool';

const names = {
    product_view: 'contents_viewed',
    cart_add: 'items_added',
    checkout_start: 'checkout_started',
    purchase: 'order_created',
} as const;

/** https://developers.openai.com/ads/supported-events. Amounts are in the smallest unit there too. */
function translated(event: MeasuredEvent): [string, ...object[]] | null {
    const { name, fields, id } = event;

    switch (name) {
        case 'page_view':
            return [
                'page_viewed',
                {
                    type: 'contents',
                    contents: [{ id: fields.path, content_type: 'page' }],
                },
            ];
        case 'contact_click':
            return ['custom', { type: 'custom' }, { custom_event_name: name }];
        case 'form_sent':
            return [
                'lead_created',
                { type: 'customer_action' },
                ...(id ? [{ event_id: id }] : []),
            ];
        case 'outbound_click':
        case 'file_download':
            return null;
        default:
            return [
                names[name],
                {
                    type: 'contents',
                    amount: total(event),
                    currency: fields.currency,
                    contents: products(event).map(
                        ({ sku, quantity, value }) => ({
                            id: sku,
                            content_type: 'product',
                            quantity,
                            amount: value,
                            currency: fields.currency,
                        }),
                    ),
                },
                // The same order from the server counts once.
                ...(name === 'purchase' ? [{ event_id: fields.order }] : []),
            ];
    }
}

const start: MeasurementScript = async (settings) => {
    const queue: unknown[][] = [];
    const tell = (...call: unknown[]) =>
        (window as unknown as { oaiq: (...call: unknown[]) => void }).oaiq(
            ...call,
        );
    // The script puts its own function here and runs what waits in "q".
    Object.assign(window, {
        oaiq: Object.assign(
            (...call: unknown[]) => {
                queue.push(call);
            },
            { q: queue },
        ),
    });
    tell('consent', true);
    tell('init', { pixelId: settings.pixelId });
    await load('https://bzrcdn.openai.com/sdk/oaiq.min.js');

    return {
        send: (event) => {
            const call = translated(event);

            if (call) {
                tell('measure', ...call);
            }
        },
    };
};

export default start;
