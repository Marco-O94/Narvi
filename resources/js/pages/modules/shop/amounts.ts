import { day, priced, written } from '@/lib/amounts';
import { language, t } from '@/lib/t';

export { dateOf, day, digitsOf, priced, typed, written } from '@/lib/amounts';

/** An amount to read, where the currency is said elsewhere. */
export const bare = (amount: number, currency: string) =>
    priced(amount, currency).slice(0, -currency.length - 1);

/** A rate in hundredths of a percent, to read and not for a field. */
export const rateOf = (rate: number) =>
    Number(written(rate, 2)).toLocaleString(language());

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
              t(':sale in place of :price', {
                  sale: priced(asked.sale_price, currency),
                  price: priced(asked.price!, currency),
              }),
              asked.sale_from &&
                  t('from :date', { date: day(asked.sale_from) }),
              asked.sale_until &&
                  t('until :date', { date: day(asked.sale_until) }),
          ]
              .filter(Boolean)
              .join(', ');
