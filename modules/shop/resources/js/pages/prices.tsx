import { Head, useForm } from '@inertiajs/react';
import { History as HistoryIcon, Lock, Tag } from 'lucide-react';
import { useState } from 'react';
import { flushSync } from 'react-dom';
import {
    DataCell,
    DataTable,
    DataTableRow,
    NameCell,
} from '@/components/data-table';
import { MomentField } from '@/components/date-field';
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
    bare,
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
import { msg, t, tx } from '@/lib/t';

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
    price: msg('the price of :name'),
    sale_price: msg('the sale price of :name'),
    sale_from: msg('the beginning of the reduction of :name'),
    sale_until: msg('the end of the reduction of :name'),
};

/** A moment as MomentField wants it, in the time zone of the person. */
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
            {(control) =>
                name === 'sale_price' ? (
                    <Input
                        {...control}
                        inputMode="decimal"
                        className="tabular-nums"
                        disabled={!mayChange}
                        value={row[name]}
                        onChange={({ target }) =>
                            set(chosen, { [name]: target.value })
                        }
                    />
                ) : (
                    <MomentField
                        {...control}
                        disabled={!mayChange}
                        value={row[name]}
                        onChange={(value) => set(chosen, { [name]: value })}
                    />
                )
            }
        </FieldRow>
    );

    return (
        <>
            <Head title={t('Prices of :title', { title: product.title })} />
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
                                {t('Save prices')}
                            </Button>
                        )
                    }
                />

                {Object.keys(errors).every((key) => key.includes('.')) ? (
                    <Refused
                        places={Object.keys(errors).map((key) => {
                            const { index, name } = placeOf(key, sent);

                            const of = variants[index]
                                ? nameOf(variants[index])
                                : t('a variant');

                            return {
                                key,
                                label: names[name]
                                    ? t(names[name], { name: of })
                                    : t('the :field of :name', {
                                          field: name,
                                          name: of,
                                      }),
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
                                {tx(
                                    '<strong>Only administrators change prices.</strong> You can read them here.',
                                    {
                                        strong: (words) => (
                                            <strong className="font-semibold">
                                                {words}
                                            </strong>
                                        ),
                                    },
                                )}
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
                                    description={noteOf(
                                        variant,
                                        currency,
                                        days,
                                        product.published,
                                    )}
                                >
                                    <div className="space-y-5">
                                        <h3 className="text-sm/5 font-semibold">
                                            {t('Reduction')}
                                        </h3>
                                        {saleField(
                                            'sale_price',
                                            t('Sale price, :currency', {
                                                currency,
                                            }),
                                            t('Empty when there is none.'),
                                        )}
                                        {saleField(
                                            'sale_from',
                                            t('From', {}, 'day'),
                                            t(
                                                'Empty for now. In the time zone of your computer.',
                                            ),
                                        )}
                                        {saleField(
                                            'sale_until',
                                            t('Until', {}, 'day'),
                                            t('Empty until you end it.'),
                                        )}
                                    </div>
                                </SectionCard>
                            </Appear>
                        }
                    >
                        <SectionCard
                            icon={Tag}
                            title={t('Prices of the variants')}
                            flush
                        >
                            <DataTable
                                className="min-w-150"
                                columns={[
                                    { title: t('Variant'), width: '34%' },
                                    {
                                        title: t('Visitors pay, :currency', {
                                            currency,
                                        }),
                                        width: '21%',
                                        numeric: true,
                                    },
                                    {
                                        title: t('Price, :currency', {
                                            currency,
                                        }),
                                        width: '20%',
                                        numeric: true,
                                    },
                                    { title: t('Reduced to') },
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
                                                title={
                                                    variants.length > 1 ? (
                                                        <button
                                                            type="button"
                                                            className="text-left"
                                                            aria-pressed={
                                                                index === chosen
                                                            }
                                                            aria-label={t(
                                                                'Reduction and history of :name',
                                                                {
                                                                    name: nameOf(
                                                                        variant,
                                                                    ),
                                                                },
                                                            )}
                                                            onClick={() =>
                                                                setChosen(index)
                                                            }
                                                        >
                                                            {nameOf(variant)}
                                                        </button>
                                                    ) : (
                                                        nameOf(variant)
                                                    )
                                                }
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
                                                                {t(
                                                                    'Before:',
                                                                )}{' '}
                                                            </span>
                                                            {bare(
                                                                variant.earlier_price,
                                                                currency,
                                                            )}
                                                        </s>
                                                    </>
                                                )}
                                                {variant.now === null ? (
                                                    t('No price')
                                                ) : (
                                                    <strong className="font-semibold">
                                                        {bare(
                                                            variant.now,
                                                            currency,
                                                        )}
                                                    </strong>
                                                )}
                                            </DataCell>
                                            <DataCell>
                                                <Input
                                                    id={id}
                                                    aria-label={t(
                                                        'Price of :name, :currency',
                                                        {
                                                            name: nameOf(
                                                                variant,
                                                            ),
                                                            currency,
                                                        },
                                                    )}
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
                                            <DataCell>
                                                <Reduction
                                                    row={rows[index]}
                                                    currency={currency}
                                                />
                                            </DataCell>
                                        </DataTableRow>
                                    );
                                })}
                            </DataTable>
                            <div className="border-t px-5 py-3 text-xs/4 text-muted-foreground md:px-6">
                                <p>
                                    {t(
                                        'Prices are with VAT, and every one is kept. A reduction is shown from the lowest price of the :days days before it.',
                                        { days },
                                    )}
                                </p>
                            </div>
                        </SectionCard>

                        {variant.history.length > 0 && (
                            <Appear key={chosen}>
                                <SectionCard
                                    icon={HistoryIcon}
                                    title={t('History of :name', {
                                        name: nameOf(variant),
                                    })}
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
        return <span className="sr-only">{t('No reduction')}</span>;
    }

    const when =
        row.sale_from > now
            ? t('from :date', { date: dateOf(row.sale_from) })
            : row.sale_until !== '' &&
              t(row.sale_until > now ? 'until :date' : 'ended :date', {
                  date: dateOf(row.sale_until),
              });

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

/** What the price of a variant does not say: why visitors do not see it, or what its reduction is announced from. */
function noteOf(
    { now, earlier_price, sale_price }: PricedVariant,
    currency: string,
    days: number,
    published: boolean,
) {
    return now === null
        ? published
            ? t('It has no price, so visitors do not see it.')
            : t('It has no price, so the product cannot be published.')
        : !published
          ? t('A draft: nobody is asked this yet.')
          : earlier_price !== null
            ? t(':price is the lowest price of the :days days before.', {
                  price: bare(earlier_price, currency),
                  days,
              })
            : now === sale_price &&
              t(
                  'It is not shown as a reduction, because nobody was asked a higher price in the :days days before.',
                  { days },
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
            {steps.length > 1 && (
                <figure>
                    <div
                        role="img"
                        aria-label={steps
                            .map(([at, amount]) =>
                                t(':price from :date', {
                                    price: priced(amount, currency),
                                    date: dateOf(new Date(at).toISOString()),
                                }),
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
                            const isBelow = isLast && amount < steps.at(-2)![1];

                            return (
                                <span
                                    key={at}
                                    aria-hidden="true"
                                    className="absolute text-xs/4 font-medium tabular-nums"
                                    style={{
                                        top: `calc(${y(amount)}% + ${isBelow ? '8px' : '-22px'})`,
                                        ...(isLast
                                            ? { right: 0 }
                                            : { left: `${x(at)}%` }),
                                    }}
                                >
                                    {bare(amount, currency)}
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
                        <span>{t('Today')}</span>
                    </figcaption>
                </figure>
            )}
            <ul className="divide-y [figure+&]:mt-3">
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
                                        t('in place of :price', {
                                            price: bare(
                                                entry.price!,
                                                entry.currency,
                                            ),
                                        }),
                                        entry.sale_from &&
                                            t('from :date', {
                                                date: dateOf(entry.sale_from),
                                            }),
                                        entry.sale_until &&
                                            t('until :date', {
                                                date: dateOf(entry.sale_until),
                                            }),
                                    ]
                                        .filter(Boolean)
                                        .join(', ')}
                                </span>
                            )}
                        </span>
                        <span className="flex flex-wrap items-center justify-end gap-x-3 text-muted-foreground">
                            {!entry.public && (
                                <StatusBadge state="off">
                                    {t('Not public')}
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
