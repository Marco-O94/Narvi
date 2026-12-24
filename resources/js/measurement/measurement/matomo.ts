import type { MeasurementScript } from '@/lib/measure';
import { decimal, load, total } from '@/lib/measure-tool';

/** https://developer.matomo.org/api-reference/tracking-javascript */
const start: MeasurementScript = async (settings) => {
    const address = String(settings.address).replace(/\/$/, '');
    const queue: unknown[][] = [];
    const tell = (...call: unknown[]) =>
        (window as unknown as { _paq: { push(call: unknown[]): void } })._paq
            // Matomo puts its own object here, which runs each call at once.
            .push(call);
    Object.assign(window, { _paq: queue });

    if (settings.cookies !== true) {
        tell('disableCookies');
        tell('disableBrowserFeatureDetection');
    }

    tell('setTrackerUrl', `${address}/matomo.php`);
    tell('setSiteId', String(settings.site));
    await load(`${address}/matomo.js`);

    return {
        send: (event, page) => {
            const { name, fields } = event;
            tell('setCustomUrl', page.address);
            tell('setDocumentTitle', page.title);
            tell('setReferrerUrl', page.referrer);

            switch (name) {
                case 'page_view':
                    return tell('trackPageView');
                case 'contact_click':
                    return tell('trackEvent', 'Contact', name, fields.kind);
                case 'outbound_click':
                    return tell('trackLink', `https://${fields.host}`, 'link');
                case 'file_download':
                    return tell('trackEvent', 'Files', name, fields.file);
                case 'form_sent':
                    return tell('trackEvent', 'Forms', name, fields.form);
                case 'product_view':
                case 'cart_add':
                    // Its own calls count another page view, or want the whole cart.
                    return tell(
                        'trackEvent',
                        'Shop',
                        name,
                        fields.sku,
                        decimal(total(event), fields.currency),
                    );
                case 'checkout_start':
                case 'purchase':
                    tell('clearEcommerceCart');

                    for (const { sku, quantity, value } of fields.items) {
                        tell(
                            'addEcommerceItem',
                            sku,
                            sku,
                            '',
                            decimal(value, fields.currency),
                            quantity,
                        );
                    }

                    return name === 'purchase'
                        ? tell(
                              'trackEcommerceOrder',
                              fields.order,
                              decimal(fields.value, fields.currency),
                          )
                        : tell(
                              'trackEcommerceCartUpdate',
                              decimal(fields.value, fields.currency),
                          );
            }
        },
    };
};

export default start;
