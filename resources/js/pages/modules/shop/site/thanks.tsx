import { useEffect } from 'react';
import { safeUrl } from '@/lib/safe-url';
import { measurePurchase } from '@/lib/measure-once';
import type { Sold } from '@/lib/measure-once';
import {
    AmountList,
    Aside,
    fill,
    LineList,
    link,
    Sheet,
    Status,
} from './parts';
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
            <Status>
                {words.text}{' '}
                {order.number !== null &&
                    fill(words.number, { number: order.number })}
                <span className="block font-normal">{words.email}</span>
            </Status>
            <div className="mt-8 grid items-start gap-x-14 gap-y-8 @4xl:grid-cols-[minmax(0,1fr)_22rem]">
                <div className="min-w-0 border-t">
                    <LineList lines={order.lines} count={words.quantity} />
                </div>
                <Aside>
                    <AmountList amounts={order.amounts} words={words} />
                </Aside>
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
