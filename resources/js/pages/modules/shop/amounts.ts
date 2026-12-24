import currencies from '@/../../schemas/currencies.json';

/** The digits after the point of a currency, as Narvi\Shop\Money has them. */
export const digitsOf = (currency: string): number =>
    (currencies as Record<string, number>)[currency] ?? 2;

/** "129.00" for 12900 with two digits. Never through a fraction, which can lose a cent. */
export function written(amount: number | null, digits: number): string {
    if (amount === null) {
        return '';
    }

    const text = String(amount).padStart(digits + 1, '0');

    return digits === 0
        ? text
        : `${text.slice(0, -digits)}.${text.slice(-digits)}`;
}

/** The amount that a person typed, with a point or a comma. Null for an empty field, and the text itself when it is no amount: the server says so. */
export function typed(text: string, digits: number): number | string | null {
    const value = text.trim();
    const [, whole, part = ''] = /^(\d{1,9})(?:[.,](\d+))?$/.exec(value) ?? [];

    if (value === '') {
        return null;
    }

    return whole === undefined || part.length > digits
        ? value
        : Number(whole + part.padEnd(digits, '0'));
}

export const priced = (amount: number, currency: string): string =>
    `${written(amount, digitsOf(currency))} ${currency}`;

/** A price as a person or an agent sets it. */
export type Asked = {
    price: number | null;
    sale_price: number | null;
    /** With the offset from UTC. */
    sale_from: string | null;
    sale_until: string | null;
};

export const day = (moment: string) =>
    new Date(moment).toLocaleString('en', {
        dateStyle: 'medium',
        timeStyle: 'short',
    });

export const dateOf = (moment: string) =>
    new Date(moment).toLocaleDateString('en', { dateStyle: 'medium' });

/** A price in words, with its reduction. */
export const said = (asked: Asked, currency: string) =>
    asked.sale_price === null
        ? priced(asked.price!, currency)
        : [
              `${priced(asked.sale_price, currency)} in place of ${priced(asked.price!, currency)}`,
              asked.sale_from && `from ${day(asked.sale_from)}`,
              asked.sale_until && `until ${day(asked.sale_until)}`,
          ]
              .filter(Boolean)
              .join(', ');
