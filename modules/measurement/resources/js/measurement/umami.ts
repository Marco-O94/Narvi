import type { MeasuredEvent, MeasurementScript } from '@/lib/measure';
import { decimal, isSale, load, total } from '@/lib/measure-tool';

type Umami = { track: (payload: (own: object) => object) => void };

/** https://docs.umami.is/docs/tracker-functions and https://docs.umami.is/docs/revenue */
function translated(event: MeasuredEvent): { name?: string; data?: object } {
    if (event.name === 'page_view') {
        return {};
    }

    if (!isSale(event)) {
        return { name: event.name, data: event.fields };
    }

    const { name, fields } = event;
    const value = decimal(total(event), fields.currency);

    return {
        name,
        data: {
            ...('sku' in fields && { sku: fields.sku }),
            ...(name === 'purchase'
                ? { order: fields.order, revenue: value }
                : { value }),
            currency: fields.currency,
        },
    };
}

const start: MeasurementScript = async (settings) => {
    await load(`${String(settings.address).replace(/\/$/, '')}/script.js`, {
        'data-website-id': String(settings.website),
        // The site says each page and each event by itself.
        'data-auto-track': 'false',
    });

    return {
        send: (event, { address, title, referrer }) =>
            (window as unknown as { umami: Umami }).umami.track((own) => ({
                ...own,
                // Every version of Umami takes an address without the host.
                url: address.slice(new URL(address).origin.length),
                title,
                referrer,
                ...translated(event),
            })),
    };
};

export default start;
