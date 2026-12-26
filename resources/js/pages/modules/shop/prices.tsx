import { Head, useForm } from '@inertiajs/react';
import { ChevronRight, History as HistoryIcon, Lock, Tag } from 'lucide-react';
import { useState } from 'react';
import { flushSync } from 'react-dom';
import {
    DataCell,
    DataTable,
    DataTableRow,
    NameCell,
} from '@/components/data-table';
import { FieldRow } from '@/components/field-row';
import InputError from '@/components/input-error';
import { Appear, Leave } from '@/components/motion';
import { Columns, Page } from '@/components/page';
import { SaveErrors } from '@/components/save-errors';
import { SectionCard } from '@/components/section-card';
import { StatusBadge } from '@/components/status-badge';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useFreshErrors } from '@/hooks/use-form';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import {
    dateOf,
    digitsOf,
    priced,
    typed,
    written,
} from '@/pages/modules/shop/amounts';
import type { Asked } from '@/pages/modules/shop/amounts';
import { AskedPrices } from '@/pages/modules/shop/asked-prices';
import {
    Picture,
    productBreadcrumbs,
    ProductHeader,
    Refused,
} from '@/pages/modules/shop/product-parts';
import type { ProductHead } from '@/pages/modules/shop/product-parts';

export type PricedVariant = Asked & {
    sku: string;
    options: string[];
    /** Its own, or the main one of the product. */
    picture: string | null;
    /** What visitors are asked at this moment. */
    now: number | null;
    /** What the reduction of this moment is announced from. */
    earlier_price: number | null;
    waiting_price: Asked | null;
    /** Names the waiting price that is on screen. */
    seen: string | null;
    /** The last one first. */
    history: (Asked & {
        id: number;
        currency: string;
        public: boolean;
        since: string;
    })[];
};

export type PricesProps = {
    product: ProductHead;
    variants: PricedVariant[];
    currency: string;
    days: number;
    mayChange: boolean;
};

const address = '/admin/shop/products';

const names: Record<string, string> = {
    price: 'price',
    sale_price: 'sale price',
    sale_from: 'beginning of the reduction',
    sale_until: 'end of the reduction',
};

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
    const { rows } = form.data;
    // The variants that were sent, in the order of the errors.
    const [sent, setSent] = useState<string[]>([]);
    /** The one whose reduction and history are open: first one that has a reduction. */
    const [chosen, setChosen] = useState(() =>
        Math.max(
            0,
            variants.findIndex(({ sale_price }) => sale_price !== null),
        ),
    );
    const leaveDialog = useUnsavedChanges(form.isDirty);
    const errors = useFreshErrors(form.errors, {
        prices: sent.map(
            (code) => rows[variants.findIndex(({ sku }) => sku === code)],
        ),
    });
    const saved = (page: { props: unknown }) =>
        onSaved(page.props as PricesProps);
    const nameOf = ({ options }: PricedVariant) =>
        options.join(', ') || product.title;
    const errorOf = (variant: PricedVariant, name: string) =>
        errors[`prices.${sent.indexOf(variant.sku)}.${name}`];
    /** The variant and the field of an error, among those that were sent. */
    const placeOf = (key: string, sent: string[]) => {
        const [, at, name = 'price'] = key.split('.');

        return {
            index: variants.findIndex(({ sku }) => sku === sent[Number(at)]),
            name,
        };
    };
    const set = (index: number, values: Partial<(typeof rows)[number]>) =>
        form.setData(
            'rows',
            rows.map((other, at) =>
                at === index ? { ...other, ...values } : other,
            ),
        );
    const waiting = variants.filter(({ waiting_price }) => waiting_price);
    const variant = variants[chosen];
    const row = rows[chosen];

    const save = () => {
        const changed = variants.flatMap((variant, index) => {
            const row = rows[index];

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
        const codes = changed.map(({ sku }) => sku);
        setSent(codes);
        form.transform(() => ({ revision: product.revision, prices: changed }));
        form.put(`${address}/${product.id}/prices`, {
            preserveScroll: true,
            onSuccess: saved,
            onError: (errors) => {
                const [first] = Object.keys(errors);
                const { index } = placeOf(first ?? '', codes);

                if (index !== -1) {
                    setChosen(index);
                }

                // Where it says why.
                window.scrollTo({ top: 0 });
            },
        });
    };

    const saleField = (
        name: 'sale_price' | 'sale_from' | 'sale_until',
        label: string,
        hint: string,
    ) => (
        <FieldRow
            id={`${name}-${chosen}`}
            label={label}
            hint={hint}
            error={errorOf(variant, name)}
        >
            {(control) => (
                <Input
                    {...control}
                    type={name === 'sale_price' ? 'text' : 'datetime-local'}
                    inputMode={name === 'sale_price' ? 'decimal' : undefined}
                    className="tabular-nums"
                    disabled={!mayChange}
                    value={row[name]}
                    onChange={({ target }) =>
                        set(chosen, { [name]: target.value })
                    }
                />
            )}
        </FieldRow>
    );

    return (
        <>
            <Head title={`Prices of ${product.title}`} />
            {leaveDialog}

            <Page>
                <ProductHeader
                    head={product}
                    part="prices"
                    actions={
                        mayChange && (
                            <Button
                                form="prices"
                                disabled={form.processing || !form.isDirty}
                            >
                                Save prices
                            </Button>
                        )
                    }
                />

                {Object.keys(errors).every((key) => key.includes('.')) ? (
                    <Refused
                        places={Object.keys(errors).map((key) => {
                            const { index, name } = placeOf(key, sent);

                            return {
                                key,
                                label: `the ${names[name] ?? name} of ${variants[index] ? nameOf(variants[index]) : 'a variant'}`,
                                go: () => {
                                    flushSync(() =>
                                        setChosen(Math.max(0, index)),
                                    );
                                    document
                                        .getElementById(`${name}-${index}`)
                                        ?.focus();
                                },
                            };
                        })}
                    />
                ) : (
                    <SaveErrors errors={errors} />
                )}
                {!mayChange && (
                    <Alert>
                        <Lock aria-hidden="true" />
                        <AlertDescription className="text-foreground">
                            <p>
                                <strong className="font-semibold">
                                    Only administrators change prices.
                                </strong>{' '}
                                You can read them here.
                            </p>
                        </AlertDescription>
                    </Alert>
                )}

                <Leave>
                    {waiting.length > 0 && (
                        <AskedPrices
                            total={waiting.length}
                            prices={waiting.map((variant) => ({
                                ...variant.waiting_price!,
                                product,
                                sku: variant.sku,
                                options: variant.options,
                                picture: variant.picture,
                                now: variant.now,
                                seen: variant.seen ?? '',
                            }))}
                            currency={currency}
                            mayChange={mayChange}
                            dirty={form.isDirty}
                            onAnswered={saved}
                        />
                    )}
                </Leave>

                <form
                    id="prices"
                    noValidate
                    onSubmit={(event) => {
                        event.preventDefault();
                        save();
                    }}
                >
                    <Columns
                        aside={
                            <Appear key={chosen}>
                                <SectionCard
                                    media={
                                        <Picture
                                            src={variant.picture}
                                            className="size-8"
                                        />
                                    }
                                    title={nameOf(variant)}
                                >
                                    <div className="space-y-5">
                                        <Now
                                            variant={variant}
                                            currency={currency}
                                            days={days}
                                            published={product.published}
                                        />
                                        <h3 className="text-sm/5 font-semibold">
                                            Reduction
                                        </h3>
                                        {saleField(
                                            'sale_price',
                                            `Sale price, ${currency}`,
                                            'Empty when there is none.',
                                        )}
                                        {saleField(
                                            'sale_from',
                                            'From',
                                            'Empty for now. In the time zone of your computer.',
                                        )}
                                        {saleField(
                                            'sale_until',
                                            'Until',
                                            'Empty until you end it.',
                                        )}
                                    </div>
                                </SectionCard>
                            </Appear>
                        }
                    >
                        <SectionCard
                            icon={Tag}
                            title="Prices of the variants"
                            flush
                        >
                            <DataTable
                                className="min-w-175"
                                columns={[
                                    { title: 'Variant', width: '26%' },
                                    {
                                        title: `Visitors pay, ${currency}`,
                                        width: '17%',
                                        numeric: true,
                                    },
                                    {
                                        title: `Price, ${currency}`,
                                        width: '16%',
                                        numeric: true,
                                    },
                                    { title: 'Reduced to', width: '17%' },
                                    { title: 'Last change', width: '17%' },
                                    {
                                        title: 'Open',
                                        width: '7%',
                                        hidden: true,
                                    },
                                ]}
                            >
                                {variants.map((variant, index) => {
                                    const error = errorOf(variant, 'price');
                                    const id = `price-${index}`;

                                    return (
                                        <DataTableRow key={variant.sku}>
                                            <NameCell
                                                picture={
                                                    <Picture
                                                        src={variant.picture}
                                                    />
                                                }
                                                title={nameOf(variant)}
                                                meta={variant.sku}
                                            />
                                            <DataCell
                                                numeric
                                                alert={variant.now === null}
                                            >
                                                {variant.earlier_price !==
                                                    null && (
                                                    <>
                                                        <s className="text-xs text-muted-foreground">
                                                            <span className="sr-only">
                                                                Before:{' '}
                                                            </span>
                                                            {written(
                                                                variant.earlier_price,
                                                                digits,
                                                            )}
                                                        </s>{' '}
                                                    </>
                                                )}
                                                {variant.now === null ? (
                                                    'No price'
                                                ) : (
                                                    <strong className="font-semibold">
                                                        {written(
                                                            variant.now,
                                                            digits,
                                                        )}
                                                    </strong>
                                                )}
                                            </DataCell>
                                            <DataCell>
                                                <Input
                                                    id={id}
                                                    aria-label={`Price of ${nameOf(variant)}, ${currency}`}
                                                    aria-invalid={
                                                        error ? true : undefined
                                                    }
                                                    aria-describedby={
                                                        error
                                                            ? `${id}-error`
                                                            : undefined
                                                    }
                                                    inputMode="decimal"
                                                    className="text-right tabular-nums"
                                                    disabled={!mayChange}
                                                    value={rows[index].price}
                                                    onChange={({ target }) =>
                                                        set(index, {
                                                            price: target.value,
                                                        })
                                                    }
                                                />
                                                <InputError
                                                    id={`${id}-error`}
                                                    className="mt-1 text-xs/4"
                                                    message={error}
                                                />
                                            </DataCell>
                                            <DataCell
                                                quiet={
                                                    rows[index].sale_price ===
                                                    ''
                                                }
                                            >
                                                <Reduction
                                                    row={rows[index]}
                                                    currency={currency}
                                                />
                                            </DataCell>
                                            <DataCell
                                                quiet
                                                className="whitespace-nowrap"
                                            >
                                                {variant.history[0]
                                                    ? dateOf(
                                                          variant.history[0]
                                                              .since,
                                                      )
                                                    : 'Never'}
                                            </DataCell>
                                            <DataCell className="px-2 text-right">
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    className="size-8 border border-transparent aria-pressed:border-input aria-pressed:bg-muted"
                                                    aria-pressed={
                                                        index === chosen
                                                    }
                                                    aria-label={`Reduction and history of ${nameOf(variant)}`}
                                                    onClick={() =>
                                                        setChosen(index)
                                                    }
                                                >
                                                    <ChevronRight />
                                                </Button>
                                            </DataCell>
                                        </DataTableRow>
                                    );
                                })}
                            </DataTable>
                            <div className="border-t px-5 py-3 text-xs/4 text-muted-foreground md:px-6">
                                <p className="max-w-[72ch]">
                                    Prices are with VAT, and every one is kept.
                                    A reduction is shown from the lowest price
                                    of the {days} days before it.
                                </p>
                            </div>
                        </SectionCard>

                        {variant.history.length > 0 && (
                            <Appear key={chosen}>
                                <SectionCard
                                    icon={HistoryIcon}
                                    title={`History of ${nameOf(variant)}`}
                                >
                                    <History entries={variant.history} />
                                </SectionCard>
                            </Appear>
                        )}
                    </Columns>
                </form>
            </Page>
        </>
    );
}

/** As it is typed. */
function Reduction({
    row,
    currency,
}: {
    row: { sale_price: string; sale_from: string; sale_until: string };
    currency: string;
}) {
    const [now] = useState(() => local(new Date().toISOString()));

    if (row.sale_price === '') {
        return 'No reduction';
    }

    const when =
        row.sale_from > now
            ? `from ${dateOf(row.sale_from)}`
            : row.sale_until !== '' &&
              `${row.sale_until > now ? 'until' : 'ended'} ${dateOf(row.sale_until)}`;

    return (
        <>
            {row.sale_price} {currency}
            {when && (
                <span className="block text-xs/4 text-muted-foreground">
                    {when}
                </span>
            )}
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
    const note =
        now === null
            ? published
                ? 'It has no price, so visitors do not see it.'
                : 'It has no price, so the product cannot be published.'
            : !published
              ? 'A draft: nobody is asked this yet.'
              : earlier_price !== null
                ? `${written(earlier_price, digitsOf(currency))} is the lowest price of the ${days} days before.`
                : now === sale_price &&
                  `It is not shown as a reduction, because nobody was asked a higher price in the ${days} days before.`;

    return (
        <div className="rounded-md bg-muted px-4 py-3 text-xs/4 text-muted-foreground">
            <p>{published ? 'Visitors read' : 'Visitors would read'}</p>
            {now !== null && (
                <p className="flex flex-wrap items-baseline gap-x-2 text-foreground tabular-nums">
                    <strong className="text-lg/6 font-semibold">
                        {priced(now, currency)}
                    </strong>
                    {published && earlier_price !== null && (
                        <s className="text-sm/6 text-muted-foreground">
                            <span className="sr-only">Before: </span>
                            {priced(earlier_price, currency)}
                        </s>
                    )}
                </p>
            )}
            {note && <p className="text-pretty">{note}</p>}
        </div>
    );
}

type Entries = PricedVariant['history'];

/** Each amount and since when, the first one first: a reduction begins and ends inside the price that has it. */
export function stepsOf(entries: Entries, now: number): [number, number][] {
    const steps: [number, number][] = [];
    const add = (at: number, amount: number) => {
        if (steps.at(-1)?.[0] === at) {
            steps.pop();
        }

        if (steps.at(-1)?.[1] !== amount) {
            steps.push([at, amount]);
        }
    };

    entries.toReversed().forEach((entry, index, oldest) => {
        const start = Date.parse(entry.since);
        const next = oldest[index + 1];
        const end = next ? Date.parse(next.since) : now;
        const { price, sale_price, sale_from, sale_until } = entry;

        if (price === null) {
            return;
        }

        const from = Math.max(start, sale_from ? Date.parse(sale_from) : start);
        const until = sale_until ? Date.parse(sale_until) : Infinity;

        if (sale_price === null || from >= end || until <= start) {
            add(start, price);

            return;
        }

        if (from > start) {
            add(start, price);
        }

        add(from, sale_price);

        if (until < end) {
            add(until, price);
        }
    });

    return steps;
}

function History({ entries }: { entries: Entries }) {
    const [now] = useState(() => Date.now());
    const { currency } = entries[0];
    const digits = digitsOf(currency);
    // An amount in another currency has no place on the same line.
    const steps = stepsOf(
        entries.filter((entry) => entry.currency === currency),
        now,
    );
    const amounts = steps.map(([, amount]) => amount);
    const [low, high] = [Math.min(...amounts), Math.max(...amounts)];
    const [first] = steps[0] ?? [now];
    const x = (at: number) => (100 * (at - first)) / Math.max(1, now - first);
    const y = (amount: number) =>
        high === low ? 50 : 80 - (60 * (amount - low)) / (high - low);
    const path = steps
        .map(
            ([at, amount], index) =>
                `${index === 0 ? 'M' : 'H'}${x(at)}${index === 0 ? ` ${y(amount)}` : `V${y(amount)}`}`,
        )
        .join('');
    // Those with room for their label: all of them are in the list.
    const labelled = steps.filter(
        ([at], index) =>
            index === steps.length - 1 ||
            (x(steps[index + 1][0]) - x(at) > 12 && x(at) < 85),
    );

    return (
        <>
            {steps.length > 0 && (
                <figure>
                    <div
                        role="img"
                        aria-label={steps
                            .map(
                                ([at, amount]) =>
                                    `${priced(amount, currency)} from ${dateOf(new Date(at).toISOString())}`,
                            )
                            .join(', ')}
                        className="relative h-36 border-b"
                    >
                        <svg
                            aria-hidden="true"
                            viewBox="0 0 100 100"
                            preserveAspectRatio="none"
                            className="absolute inset-0 size-full overflow-visible"
                        >
                            <path
                                d={`${path}H100`}
                                fill="none"
                                stroke="currentColor"
                                strokeWidth={2}
                                vectorEffect="non-scaling-stroke"
                            />
                        </svg>
                        {labelled.map(([at, amount]) => {
                            const isLast = at === steps.at(-1)![0];
                            const before = steps.at(-2)?.[1] ?? amount;
                            const isBelow = isLast && amount < before;

                            return (
                                <span
                                    key={at}
                                    aria-hidden="true"
                                    className="absolute text-xs/4 font-medium tabular-nums"
                                    style={{
                                        top: `calc(${y(amount)}% + ${isBelow ? '8px' : '-22px'})`,
                                        ...(isLast && steps.length > 1
                                            ? { right: 0 }
                                            : { left: `${x(at)}%` }),
                                    }}
                                >
                                    {written(amount, digits)}
                                </span>
                            );
                        })}
                        <span
                            aria-hidden="true"
                            className="absolute right-0 size-2 translate-x-1/2 -translate-y-1/2 rounded-full bg-foreground"
                            style={{ top: `${y(amounts.at(-1)!)}%` }}
                        />
                    </div>
                    <figcaption className="mt-1 flex justify-between text-xs/4 text-muted-foreground">
                        <span>{dateOf(new Date(first).toISOString())}</span>
                        <span>Today</span>
                    </figcaption>
                </figure>
            )}
            <ul className="mt-3 divide-y">
                {entries.map((entry) => (
                    <li
                        key={entry.id}
                        className="flex justify-between gap-4 py-2 text-sm/5"
                    >
                        <span>
                            <span className="font-medium tabular-nums">
                                {priced(
                                    entry.sale_price ?? entry.price!,
                                    entry.currency,
                                )}
                            </span>
                            {entry.sale_price !== null && (
                                <span className="block text-xs/4 text-muted-foreground">
                                    {[
                                        `in place of ${written(entry.price, digitsOf(entry.currency))}`,
                                        entry.sale_from &&
                                            `from ${dateOf(entry.sale_from)}`,
                                        entry.sale_until &&
                                            `until ${dateOf(entry.sale_until)}`,
                                    ]
                                        .filter(Boolean)
                                        .join(', ')}
                                </span>
                            )}
                        </span>
                        <span className="flex flex-wrap items-center justify-end gap-x-3 text-muted-foreground">
                            {!entry.public && (
                                <StatusBadge state="off">
                                    Not public
                                </StatusBadge>
                            )}
                            {dateOf(entry.since)}
                        </span>
                    </li>
                ))}
            </ul>
        </>
    );
}

Prices.layout = ({ product }: PricesProps) => ({
    breadcrumbs: productBreadcrumbs(product, 'Prices'),
});
