import type { MeasuredEvent } from '@/lib/measure';
import currencies from '../../../schemas/currencies.json';

/** For the scripts of the adapters: load the script of a tool. The address is written in the adapter, or made from its settings. */
export function load(
    address: string,
    attributes: Record<string, string> = {},
): Promise<void> {
    return new Promise((done, failed) => {
        const script = document.createElement('script');

        for (const [name, value] of Object.entries(attributes)) {
            script.setAttribute(name, value);
        }

        script.async = true;
        script.src = address;
        script.onload = () => done();
        script.onerror = () => failed(new Error(`${address} did not load.`));
        document.head.append(script);
    });
}

/**
 * An amount as most tools want it, 12.9 for 1290 cents. The yen has no cents, and some currencies have three digits: the list
 * is that of ISO 4217, which PHP reads too. Not "Intl", which gives no cents to some currencies that have them.
 */
export function decimal(amount: number, currency: string): number {
    const digits = (currencies as Record<string, number>)[currency] ?? 2;

    return Number((amount / 10 ** digits).toFixed(digits));
}

/** An event of a shop. */
export type Sale = Extract<MeasuredEvent, { fields: { currency: string } }>;

export const isSale = (event: MeasuredEvent): event is Sale =>
    'currency' in event.fields;

/** The products of an event of a shop, in one form for all of them. */
export function products(
    event: Sale,
): { sku: string; quantity: number; value: number }[] {
    if ('items' in event.fields) {
        return event.fields.items;
    }

    const { sku, value } = event.fields;

    return [
        {
            sku,
            quantity: 'quantity' in event.fields ? event.fields.quantity : 1,
            value,
        },
    ];
}

/** What an event of a shop is worth, in the smallest unit of its currency: the value of "cart_add" is the price of one. */
export const total = (event: Sale): number =>
    event.fields.value *
    ('quantity' in event.fields ? event.fields.quantity : 1);
