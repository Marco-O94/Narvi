import type { MeasurementScript } from '@/lib/measure';
import { decimal, isSale, products, total } from '@/lib/measure-tool';
// The two share the script of Google and the state of the consent.
import { google, shop, tellGoogle } from './google-analytics';

/** The label of the conversion for each event, among the settings. */
const labels = {
    contact_click: 'contactLabel',
    form_sent: 'formLabel',
    purchase: 'purchaseLabel',
} as const;

/** https://support.google.com/google-ads/answer/7548399 and https://support.google.com/google-ads/answer/7305793 */
const start: MeasurementScript = async (settings) => {
    const id = String(settings.conversionId);
    const isPersonalised = settings.personalised === true;
    await google(
        id,
        {
            ad_storage: 'granted',
            ad_user_data: 'granted',
            ...(isPersonalised && { ad_personalization: 'granted' }),
        },
        { allow_ad_personalization_signals: isPersonalised },
    );

    return {
        send: (event, page) => {
            const { name, fields } = event;
            const label =
                name in labels &&
                (settings as Record<string, string>)[
                    labels[name as keyof typeof labels]
                ];

            if (label) {
                tellGoogle(
                    `${id}/${label}`,
                    'conversion',
                    name === 'purchase'
                        ? {
                              value: decimal(fields.value, fields.currency),
                              currency: fields.currency,
                              transaction_id: fields.order,
                          }
                        : {},
                    page,
                );
            }

            // The rest only builds audiences.
            if (!isPersonalised) {
                return;
            }

            if (name === 'page_view') {
                tellGoogle(id, name, {}, page);
            } else if (isSale(event)) {
                tellGoogle(
                    id,
                    shop[event.name],
                    {
                        value: decimal(total(event), event.fields.currency),
                        items: products(event).map(({ sku }) => ({
                            id: sku,
                            google_business_vertical: 'retail',
                        })),
                    },
                    page,
                );
            }
        },
    };
};

export default start;
