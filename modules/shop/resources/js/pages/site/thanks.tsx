import { useEffect } from 'react';
import { safeUrl } from '@/lib/safe-url';
import { measurePurchase } from './measure-once';
import type { Sold } from './measure-once';
import { AmountList, fill, LineList, link, Sheet } from './parts';
import type { Amounts, Line } from './parts';

export default function Thanks({
    order,
    href,
    account,
    event,
    words,
}: {
    order: {
        /** Null for a test. */
        number: number | null;
        lines: Line[];
        amounts: Amounts;
    };
    href: string;
    account: string;
    /** Null for a test. */
    event: (Sold & { order: string }) | null;
    words: Record<
        | 'title'
        | 'text'
        | 'number'
        | 'email'
        | 'see'
        | 'account'
        | 'quantity'
        | 'discount'
        | 'shipping'
        | 'total',
        string
    >;
}) {
    useEffect(() => {
        if (event) {
            measurePurchase(event);
        }
    }, [event]);

    return (
        <Sheet title={words.title}>
            <div className="mt-5 space-y-2 text-lg/8">
                <p>
                    {words.text}{' '}
                    {order.number !== null &&
                        fill(words.number, { number: order.number })}
                </p>
                <p>{words.email}</p>
            </div>
            <div className="mt-8">
                <LineList lines={order.lines} count={words.quantity} />
                <AmountList amounts={order.amounts} words={words} />
            </div>
            <p className="mt-8 flex flex-wrap gap-x-6 gap-y-2">
                <a href={safeUrl(href)} className={link}>
                    {words.see}
                </a>
                <a href={safeUrl(account)} className={link}>
                    {words.account}
                </a>
            </p>
        </Sheet>
    );
}
