import { day, priced } from '@/lib/amounts';

export { dateOf, day, digitsOf, priced, typed, written } from '@/lib/amounts';

/** A price as a person or an agent sets it. */
export type Asked = {
    price: number | null;
    sale_price: number | null;
    /** With the offset from UTC. */
    sale_from: string | null;
    sale_until: string | null;
};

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
