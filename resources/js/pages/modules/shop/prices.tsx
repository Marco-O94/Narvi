import { Head, Link, useForm } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { FieldRow } from '@/components/field-row';
import { Page, PageHeader } from '@/components/page';
import { SaveErrors } from '@/components/save-errors';
import { SectionCard } from '@/components/section-card';
import { StatusBadge } from '@/components/status-badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { Input } from '@/components/ui/input';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import { digitsOf, priced, typed, written } from '@/pages/modules/shop/amounts';

type Asked = {
    price: number | null;
    sale_price: number | null;
    /** With the offset from UTC. */
    sale_from: string | null;
    sale_until: string | null;
};

export type PricedVariant = Asked & {
    sku: string;
    options: string[];
    /** What visitors are asked at this moment. */
    now: number | null;
    /** What the reduction of this moment is announced from. */
    earlier_price: number | null;
    waiting_price: Asked | null;
    /** Names the waiting price that is on screen. */
    seen: string | null;
    history: (Asked & {
        id: number;
        currency: string;
        public: boolean;
        since: string;
    })[];
};

export type PricesProps = {
    product: {
        id: number;
        title: string;
        published: boolean;
        revision: number;
    };
    variants: PricedVariant[];
    currency: string;
    days: number;
    mayChange: boolean;
};

const address = '/admin/shop/products';

const day = (moment: string) =>
    new Date(moment).toLocaleString('en', {
        dateStyle: 'medium',
        timeStyle: 'short',
    });

/** A moment as the field of a browser wants it, in the time zone of the person. */
export const local = (moment: string | null): string => {
    if (moment === null) {
        return '';
    }

    const date = new Date(moment);
    date.setMinutes(date.getMinutes() - date.getTimezoneOffset());

    return date.toISOString().slice(0, 16);
};

/** What the field holds, or the stored moment when nobody touched it: the field has no seconds. */
export const moment = (value: string, stored: string | null): string | null =>
    value === local(stored)
        ? stored
        : value === ''
          ? null
          : new Date(value).toISOString().replace(/\.\d+/, '');

const said = (asked: Asked, currency: string) =>
    asked.sale_price === null
        ? priced(asked.price!, currency)
        : [
              `${priced(asked.sale_price, currency)} in place of ${priced(asked.price!, currency)}`,
              asked.sale_from && `from ${day(asked.sale_from)}`,
              asked.sale_until && `until ${day(asked.sale_until)}`,
          ]
              .filter(Boolean)
              .join(', ');

export default function Prices(props: PricesProps) {
    // What was open when it was saved last. Not the props: a refused save brings the prices as they are now, and what is typed is based on the old ones.
    const [open, setOpen] = useState({ count: 0, props });

    return (
        <PriceForm
            key={open.count}
            {...open.props}
            onSaved={(props) => setOpen({ count: open.count + 1, props })}
        />
    );
}

function PriceForm({
    product,
    variants,
    currency,
    days,
    mayChange,
    onSaved,
}: PricesProps & { onSaved: (props: PricesProps) => void }) {
    const digits = digitsOf(currency);
    const form = useForm({
        rows: variants.map((variant) => ({
            price: written(variant.price, digits),
            sale_price: written(variant.sale_price, digits),
            sale_from: local(variant.sale_from),
            sale_until: local(variant.sale_until),
        })),
    });
    // The variants that were sent, in the order of the errors.
    const [sent, setSent] = useState<string[]>([]);
    const leaveDialog = useUnsavedChanges(form.isDirty);
    const errors = form.errors as Record<string, string>;
    const saved = (page: { props: unknown }) =>
        onSaved(page.props as PricesProps);

    const save = () => {
        const rows = variants.flatMap((variant, index) => {
            const row = form.data.rows[index];

            // One that has no price yet can stay so.
            return variant.price === null &&
                Object.values(row).every((value) => value === '')
                ? []
                : [
                      {
                          sku: variant.sku,
                          price: typed(row.price, digits),
                          sale_price: typed(row.sale_price, digits),
                          sale_from: moment(row.sale_from, variant.sale_from),
                          sale_until: moment(
                              row.sale_until,
                              variant.sale_until,
                          ),
                      },
                  ];
        });
        setSent(rows.map(({ sku }) => sku));
        form.transform(() => ({ revision: product.revision, prices: rows }));
        form.put(`${address}/${product.id}/prices`, {
            preserveScroll: true,
            onSuccess: saved,
            // Where it says why.
            onError: () => window.scrollTo({ top: 0 }),
        });
    };

    return (
        <>
            <Head title={`Prices of ${product.title}`} />
            {leaveDialog}

            <Page>
                <PageHeader
                    sticky
                    title={`Prices of ${product.title}`}
                    description={`What visitors pay, with VAT. Every price is kept, because a reduction is shown from the lowest one of the ${days} days before it.`}
                    actions={
                        <>
                            <Button variant="outline" asChild>
                                <Link href={`${address}/${product.id}`}>
                                    Product
                                </Link>
                            </Button>
                            {mayChange && (
                                <Button
                                    form="prices"
                                    disabled={form.processing || !form.isDirty}
                                >
                                    Save prices
                                </Button>
                            )}
                        </>
                    }
                />

                <SaveErrors errors={errors} />
                {!mayChange && (
                    <Alert>
                        <AlertTitle>
                            Only administrators change prices
                        </AlertTitle>
                        <AlertDescription>
                            You can read them here.
                        </AlertDescription>
                    </Alert>
                )}

                <form
                    id="prices"
                    noValidate
                    className="max-w-3xl space-y-6"
                    onSubmit={(event) => {
                        // React brings the submit of a dialog in here too.
                        if (event.target !== event.currentTarget) {
                            return;
                        }

                        event.preventDefault();
                        save();
                    }}
                >
                    {variants.map((variant, index) => {
                        const row = form.data.rows[index];
                        const field = (
                            name: keyof typeof row,
                            label: string,
                            type: 'text' | 'datetime-local' = 'text',
                            hint?: string,
                        ) => (
                            <FieldRow
                                id={`${name}-${index}`}
                                label={label}
                                hint={hint}
                                error={
                                    errors[
                                        `prices.${sent.indexOf(variant.sku)}.${name}`
                                    ]
                                }
                            >
                                {(control) => (
                                    <Input
                                        {...control}
                                        type={type}
                                        inputMode={
                                            type === 'text'
                                                ? 'decimal'
                                                : undefined
                                        }
                                        disabled={!mayChange}
                                        value={row[name]}
                                        onChange={({ target }) =>
                                            form.setData(
                                                'rows',
                                                form.data.rows.map(
                                                    (other, at) =>
                                                        at === index
                                                            ? {
                                                                  ...other,
                                                                  [name]: target.value,
                                                              }
                                                            : other,
                                                ),
                                            )
                                        }
                                    />
                                )}
                            </FieldRow>
                        );

                        return (
                            <SectionCard
                                key={variant.sku}
                                title={
                                    variant.options.length > 0
                                        ? variant.options.join(', ')
                                        : product.title
                                }
                                description={
                                    <>
                                        {variant.sku}.{' '}
                                        <Now
                                            variant={variant}
                                            currency={currency}
                                            days={days}
                                            published={product.published}
                                        />
                                    </>
                                }
                            >
                                <div className="space-y-5">
                                    {variant.waiting_price && (
                                        <Waiting
                                            variant={variant}
                                            asked={variant.waiting_price}
                                            currency={currency}
                                            product={product}
                                            mayChange={mayChange}
                                            dirty={form.isDirty}
                                            onSaved={saved}
                                        />
                                    )}
                                    <div className="grid items-start gap-5 sm:grid-cols-2">
                                        {field('price', `Price, ${currency}`)}
                                        {field(
                                            'sale_price',
                                            `Sale price, ${currency}`,
                                            'text',
                                            'Empty when there is no reduction.',
                                        )}
                                        {field(
                                            'sale_from',
                                            'Sale from',
                                            'datetime-local',
                                            'Empty for now. In the time zone of your computer.',
                                        )}
                                        {field(
                                            'sale_until',
                                            'Sale until',
                                            'datetime-local',
                                            'Empty until you end it.',
                                        )}
                                    </div>
                                    {variant.history.length > 0 && (
                                        <History entries={variant.history} />
                                    )}
                                </div>
                            </SectionCard>
                        );
                    })}
                </form>
            </Page>
        </>
    );
}

/** What visitors read, in words. */
function Now({
    variant: { now, earlier_price, sale_price },
    currency,
    days,
    published,
}: {
    variant: PricedVariant;
    currency: string;
    days: number;
    published: boolean;
}) {
    if (now === null) {
        return published
            ? 'It has no price, so visitors do not see it.'
            : 'It has no price, so the product cannot be published.';
    }

    const amount = priced(now, currency);

    if (!published) {
        return `A draft: nobody is asked ${amount} yet.`;
    }

    if (earlier_price !== null) {
        return `Now ${amount}, reduced from ${priced(earlier_price, currency)}, the lowest price of the ${days} days before.`;
    }

    return now === sale_price
        ? `Now ${amount}. It is not shown as a reduction, because nobody was asked a higher price in the ${days} days before.`
        : `Now ${amount}.`;
}

function Waiting({
    variant,
    asked,
    currency,
    product,
    mayChange,
    dirty,
    onSaved,
}: {
    variant: PricedVariant;
    asked: Asked;
    currency: string;
    product: PricesProps['product'];
    mayChange: boolean;
    dirty: boolean;
    onSaved: (page: { props: unknown }) => void;
}) {
    const wanted = said(asked, currency);
    const form = (method: 'post' | 'delete') => ({
        action: `${address}/${product.id}/prices/waiting`,
        method,
        onSuccess: onSaved,
    });
    const dialog = (
        label: string,
        title: string,
        description: ReactNode,
        method: 'post' | 'delete',
    ) => (
        <ConfirmDialog
            trigger={
                <Button
                    type="button"
                    size="sm"
                    variant={method === 'post' ? 'default' : 'outline'}
                    disabled={dirty}
                    aria-label={`${label} the price of ${variant.sku}`}
                >
                    {label}
                </Button>
            }
            title={title}
            description={description}
            confirmLabel={`${label} price`}
            tone="default"
            data={{
                sku: variant.sku,
                revision: product.revision,
                seen: variant.seen ?? '',
            }}
            conflictHint="Reload to see it as it is."
            form={form(method)}
        />
    );

    return (
        <Alert>
            <AlertTitle>An AI agent asks for {wanted}</AlertTitle>
            <AlertDescription>
                <p>
                    {mayChange
                        ? dirty
                            ? 'Save or undo what you typed, then decide.'
                            : 'Nothing changes until you confirm it. A price that you save yourself takes its place.'
                        : 'Nothing changes until an administrator confirms it.'}
                </p>
                {mayChange && (
                    <div className="mt-1 flex gap-2">
                        {dialog(
                            'Confirm',
                            `Confirm the price of ${variant.sku}?`,
                            product.published
                                ? `Visitors are asked ${wanted}.`
                                : `The draft gets ${wanted}.`,
                            'post',
                        )}
                        {dialog(
                            'Refuse',
                            `Refuse the price of ${variant.sku}?`,
                            'The price stays as it is.',
                            'delete',
                        )}
                    </div>
                )}
            </AlertDescription>
        </Alert>
    );
}

function History({ entries }: { entries: PricedVariant['history'] }) {
    return (
        <Collapsible>
            <CollapsibleTrigger asChild>
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    className="group -ml-3"
                >
                    <ChevronDown
                        aria-hidden="true"
                        className="group-data-[state=open]:rotate-180"
                    />
                    History
                </Button>
            </CollapsibleTrigger>
            <CollapsibleContent>
                <ul className="mt-2 divide-y rounded-lg border">
                    {entries.map((entry) => (
                        <li
                            key={entry.id}
                            className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 px-4 py-2 text-sm"
                        >
                            <span className="tabular-nums">
                                {said(entry, entry.currency)}
                            </span>
                            <span className="flex items-center gap-3 text-muted-foreground">
                                {day(entry.since)}
                                {!entry.public && (
                                    <StatusBadge tone="neutral">
                                        Not public
                                    </StatusBadge>
                                )}
                            </span>
                        </li>
                    ))}
                </ul>
            </CollapsibleContent>
        </Collapsible>
    );
}

Prices.layout = {
    breadcrumbs: [
        { title: 'Products', href: address },
        { title: 'Prices', href: address },
    ],
};
