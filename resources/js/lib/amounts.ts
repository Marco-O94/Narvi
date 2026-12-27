import currencies from '@/../../schemas/currencies.json';
import { language } from '@/lib/t';

/** The digits after the point of a currency, as Narvi\Payments\Money has them. */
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

/** For a person to read. What a field holds is written(), with a point in every language. */
export const priced = (amount: number, currency: string): string =>
    `${written(amount, digitsOf(currency)).replace('.', point())} ${currency}`;

/** An amount to read, where the currency is said elsewhere. */
export const bare = (amount: number, currency: string) =>
    priced(amount, currency).slice(0, -currency.length - 1);

const point = () => new Intl.NumberFormat(language()).format(0.5).charAt(1);

export const day = (moment: string) =>
    new Date(moment).toLocaleString(language(), {
        dateStyle: 'medium',
        timeStyle: 'short',
    });

export const dateOf = (moment: string) =>
    new Date(moment).toLocaleDateString(language(), { dateStyle: 'medium' });
