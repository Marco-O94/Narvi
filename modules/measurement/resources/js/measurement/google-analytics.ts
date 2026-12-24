import type {
    MeasuredEvent,
    MeasuredPage,
    MeasurementScript,
} from '@/lib/measure';
import { decimal, load, products, total } from '@/lib/measure-tool';

type Google = { dataLayer?: unknown[] };

export function gtag(..._call: unknown[]) {
    // Google reads only the "arguments" of a function, not an array.
    // eslint-disable-next-line prefer-rest-params
    ((window as Google).dataLayer ??= []).push(arguments);
}

let loaded: Promise<void> | undefined;

/**
 * Google Analytics and Google Ads share one script. What the visitor did not agree to stays denied for both:
 * https://developers.google.com/tag-platform/security/guides/consent
 */
export function google(
    id: string,
    granted: Record<string, 'granted'>,
    configuration: Record<string, unknown>,
) {
    if (!loaded) {
        gtag('consent', 'default', {
            ad_storage: 'denied',
            ad_user_data: 'denied',
            ad_personalization: 'denied',
            analytics_storage: 'denied',
        });
        gtag('js', new Date());
        loaded = load(`https://www.googletagmanager.com/gtag/js?id=${id}`);
    }

    gtag('consent', 'update', granted);
    gtag('config', id, { send_page_view: false, ...configuration });

    return loaded;
}

/** One event for one tool. Without "send_to" both would get it, also the one that the visitor refused. */
export function tellGoogle(
    to: string,
    name: string,
    fields: Record<string, unknown>,
    { address, title, referrer }: MeasuredPage,
) {
    // Also for the events that Google sends by itself.
    gtag('set', {
        page_location: address,
        page_title: title,
        page_referrer: referrer,
    });
    gtag('event', name, { send_to: to, ...fields });
}

/** The recommended events of Google for a shop, with their fields. */
export const shop = {
    product_view: 'view_item',
    cart_add: 'add_to_cart',
    checkout_start: 'begin_checkout',
    purchase: 'purchase',
} as const;

/** https://developers.google.com/analytics/devguides/collection/ga4/reference/events */
function translated(event: MeasuredEvent): [string, Record<string, unknown>] {
    const { name, fields } = event;

    switch (name) {
        case 'page_view':
            return ['page_view', {}];
        case 'contact_click':
            return ['contact_click', { method: fields.kind }];
        case 'outbound_click':
            return ['click', { link_domain: fields.host, outbound: true }];
        case 'file_download':
            return [
                'file_download',
                {
                    file_name: fields.file,
                    file_extension: fields.file.split('.').pop(),
                },
            ];
        case 'form_sent':
            return ['generate_lead', { form_destination: fields.form }];
        default:
            return [
                shop[name],
                {
                    currency: fields.currency,
                    value: decimal(total(event), fields.currency),
                    items: products(event).map(({ sku, quantity, value }) => ({
                        item_id: sku,
                        quantity,
                        price: decimal(value, fields.currency),
                    })),
                    ...(name === 'purchase' && {
                        transaction_id: fields.order,
                    }),
                },
            ];
    }
}

const start: MeasurementScript = async (settings) => {
    const id = String(settings.measurementId);
    await google(
        id,
        { analytics_storage: 'granted' },
        {
            allow_google_signals: false,
            allow_ad_personalization_signals: false,
        },
    );

    return {
        send: (event, page) => tellGoogle(id, ...translated(event), page),
        // https://developers.google.com/tag-platform/security/guides/privacy
        stop: () => Object.assign(window, { [`ga-disable-${id}`]: true }),
    };
};

export default start;
