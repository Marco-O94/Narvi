import { router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { AnimatedItem, AnimatedList } from '@/components/motion';
import { Change, keepFocus, ProposalBand } from '@/components/proposal-band';
import { Refusal } from '@/components/refusal';
import { Button } from '@/components/ui/button';
import { useLastResult } from '@/hooks/use-last-result';
import { digitsOf, priced, said, written } from '@/pages/modules/shop/amounts';
import type { Asked } from '@/pages/modules/shop/amounts';
import { Picture } from '@/pages/modules/shop/product-parts';
import { t } from '@/lib/t';

const address = '/admin/shop/products';

export type AskedPrice = Asked & {
    product: { id: number; title: string; revision: number };
    sku: string;
    options: string[];
    picture: string | null;
    /** What visitors are asked at this moment. */
    now: number | null;
    seen: string;
};

/** The prices that an agent wants: one with its answer here, or a list of them. */
export function AskedPrices({
    total,
    prices,
    currency,
    mayChange,
    dirty = false,
    onAnswered,
}: {
    total: number;
    /** The first of them. */
    prices: AskedPrice[];
    currency: string;
    mayChange: boolean;
    /** On the page of the prices, where somebody may be writing others. */
    dirty?: boolean;
    /** Only there, with the page after the answer. */
    onAnswered?: (page: { props: unknown }) => void;
}) {
    const band = useRef<HTMLDivElement>(null);
    const [sending, setSending] = useState(false);
    const [refused, setRefused] = useLastResult<{
        title: string;
        errors: Record<string, string>;
    }>();

    const name = ({ product, options }: AskedPrice) =>
        [
            ...(onAnswered && options.length > 0 ? [] : [product.title]),
            ...options,
        ].join(', ');
    const answer = (price: AskedPrice, method: 'post' | 'delete') =>
        router.visit(`${address}/${price.product.id}/prices/waiting`, {
            method,
            data: {
                sku: price.sku,
                revision: price.product.revision,
                seen: price.seen,
            },
            preserveScroll: true,
            preserveState: true,
            onStart: () => setSending(true),
            onFinish: () => setSending(false),
            onSuccess: (page) => {
                onAnswered?.(page);
                keepFocus(band);
            },
            onError: (errors) =>
                setRefused({
                    title: t(
                        method === 'post'
                            ? 'The price of :name was not confirmed'
                            : 'The price of :name was not refused',
                        { name: name(price) },
                    ),
                    errors,
                }),
        });
    const change = (price: AskedPrice) => (
        <Change
            from={
                price.now === null
                    ? t('no price')
                    : written(price.now, digitsOf(currency))
            }
            to={priced(price.sale_price ?? price.price!, currency)}
        />
    );
    /** Until when, and in place of what. */
    const reduction = (price: AskedPrice) =>
        price.sale_price !== null && `${said(price, currency)}.`;
    const actions = (price: AskedPrice) =>
        mayChange && (
            <>
                <Button
                    variant="outline"
                    disabled={sending || dirty}
                    aria-label={t('Refuse the price of :name', {
                        name: name(price),
                    })}
                    onClick={() => answer(price, 'delete')}
                >
                    {t('Refuse')}
                </Button>
                <Button
                    variant="secondary"
                    disabled={sending || dirty}
                    aria-label={t('Confirm the price of :name', {
                        name: name(price),
                    })}
                    onClick={() => answer(price, 'post')}
                >
                    {t('Confirm')}
                </Button>
            </>
        );
    const [first] = prices;
    const note = !mayChange
        ? t(
              total === 1
                  ? 'Nothing changes until an administrator confirms it.'
                  : 'Nothing changes until an administrator confirms them.',
          )
        : dirty
          ? t('Save or undo what you typed, then decide.')
          : [
                t(
                    total === 1
                        ? 'Nothing changes until you confirm it.'
                        : 'Nothing changes until you confirm them.',
                ),
                onAnswered &&
                    t('A price that you save yourself takes its place.'),
            ]
                .filter(Boolean)
                .join(' ');

    return (
        <div ref={band} tabIndex={-1} className="space-y-4 outline-none">
            {total === 1 ? (
                <ProposalBand
                    title={t('An AI agent asks for a new price: :name', {
                        name: name(first),
                    })}
                    media={
                        first.picture && (
                            <Picture src={first.picture} className="size-12" />
                        )
                    }
                    change={change(first)}
                    actions={actions(first)}
                >
                    {reduction(first)} {note}
                </ProposalBand>
            ) : (
                <ProposalBand
                    title={t('An AI agent asks for :total new prices', {
                        total,
                    })}
                    list={
                        <AnimatedList className="divide-y border-t">
                            {prices.map((price) => (
                                <AnimatedItem
                                    key={price.sku}
                                    className="flex flex-wrap items-center gap-x-6 gap-y-2 py-3 last:pb-0"
                                >
                                    <span className="min-w-0 flex-1 basis-60 text-sm font-medium wrap-anywhere">
                                        {name(price)}
                                        <span className="block font-normal text-muted-foreground">
                                            {reduction(price)}
                                        </span>
                                    </span>
                                    {change(price)}
                                    {mayChange && (
                                        <span className="flex gap-2">
                                            {actions(price)}
                                        </span>
                                    )}
                                </AnimatedItem>
                            ))}
                        </AnimatedList>
                    }
                >
                    {note}
                    {total > prices.length &&
                        ` ${t('The others come up as you answer these.')}`}
                </ProposalBand>
            )}
            {refused && <Refusal {...refused} />}
        </div>
    );
}
