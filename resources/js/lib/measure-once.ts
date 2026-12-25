import { measure } from '@/lib/measure';

/** What is bought, with whole cents. */
export type Sold = {
    items: { sku: string; quantity: number; value: number }[];
    value: number;
    currency: string;
};

/** Says it once in this tab for the same key, also when the visitor loads the page again. */
function once(
    name: 'checkout_start' | 'form_sent' | 'product_view' | 'purchase',
    key: string,
    say: () => boolean,
) {
    const entry = `narvi_${name}`;
    let said: string | null = null;

    try {
        said = sessionStorage.getItem(entry);
    } catch {
        // Without storage a page that is loaded again says it again.
    }

    // Written only when somebody agreed to a tool: without one the browser keeps nothing for it.
    if (said !== key && say()) {
        try {
            sessionStorage.setItem(entry, key);
        } catch {
            // As above.
        }
    }
}

export const measureCheckout = (sold: string) =>
    once('checkout_start', sold, () =>
        measure('checkout_start', JSON.parse(sold) as Sold),
    );

export const measurePurchase = (event: Sold & { order: string }) =>
    once('purchase', event.order, () =>
        measure('purchase', event, event.order),
    );

/** For a page that the visitor loads again to choose something else on it. */
export const measureView = (viewed: {
    sku: string;
    value: number;
    currency: string;
}) => once('product_view', viewed.sku, () => measure('product_view', viewed));

/** A form that ended on a page of thanks. The server says it too, with the same id. */
export const measureForm = (form: string, id: string) =>
    once('form_sent', id, () => measure('form_sent', { form }, id));
