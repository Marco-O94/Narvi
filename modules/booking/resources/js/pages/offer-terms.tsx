import { Head } from '@inertiajs/react';
import {
    ArrowDown,
    ArrowUp,
    Baby,
    CalendarX,
    CreditCard,
    Plus,
    Scale,
    Tag,
    UserRound,
    X,
} from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { AnimatedItem, AnimatedList } from '@/components/motion';
import { NoAdvice } from '@/components/no-advice';
import { Columns, Page } from '@/components/page';
import { SaveErrors } from '@/components/save-errors';
import { SectionCard } from '@/components/section-card';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { useForm } from '@/hooks/use-form';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import { digitsOf, typed, written } from '@/lib/amounts';
import { languageName } from '@/lib/language';
import {
    offerBreadcrumbs,
    OfferHeader,
    TryCard,
} from '@/pages/modules/booking/offer-parts';
import { payments } from '@/pages/modules/booking/offers';
import type { OfferHead } from '@/pages/modules/booking/offers';
import {
    Choice,
    grid,
    keyed,
    Line,
    Tick,
    Weekdays,
    withoutKey,
    thenFocus,
} from '@/pages/modules/booking/parts';
import type { TrialOffer } from '@/pages/modules/booking/trial';

export type StoredPrice = {
    resource_id: number | null;
    from_date: string | null;
    until_date: string | null;
    weekdays: number[] | null;
    from_time: string | null;
    until_time: string | null;
    min_people: number | null;
    max_people: number | null;
    min_units: number | null;
    amount: number;
    per: 'booking' | 'unit' | 'person' | 'person_unit';
};

type Band = {
    /** By which an address says how many come. Null for a new one. */
    id: number | null;
    names: Record<string, string>;
    /** Whether a child takes a place, and is one of the people of the offer. */
    counts: boolean;
    price: 'fixed' | 'percent' | 'free';
    amount: number | null;
    percent: number | null;
};

export type TermsProps = {
    offer: OfferHead & {
        unit: 'night' | 'slot';
        payment: 'full' | 'deposit' | 'arrival';
        deposit_percent: number | null;
        deposit_amount: number | null;
        cancellation: { hours: number; percent: number }[];
        vat_rate: number | null;
        withdrawal: boolean;
        by_request: boolean;
        answer_hours: number;
        bands: Band[];
    };
    /** That of the site first. */
    languages: string[];
    prices: StoredPrice[];
    resources: { id: number; name: string }[];
    currency: string;
    trial: TrialOffer;
    mayChange: boolean;
};

const numbers = ['min_people', 'max_people', 'min_units'] as const;
const texts = ['from_date', 'until_date', 'from_time', 'until_time'] as const;

export default function Terms(props: TermsProps) {
    // As in the screen of the offer: a refused save must not bring a later revision.
    const [open, setOpen] = useState({ count: 0, props });

    return (
        <Editor
            key={open.count}
            {...open.props}
            onSaved={(props) => setOpen({ count: open.count + 1, props })}
        />
    );
}

function Editor({
    offer,
    languages,
    prices,
    resources,
    currency,
    trial,
    mayChange,
    onSaved,
}: TermsProps & { onSaved: (props: TermsProps) => void }) {
    const digits = digitsOf(currency);
    const isByNight = offer.unit === 'night';
    const price = (row: Partial<StoredPrice>) =>
        keyed({
            resource_id: String(row.resource_id ?? ''),
            weekdays: row.weekdays ?? [],
            amount: written(row.amount ?? null, digits),
            per: row.per ?? (isByNight ? 'unit' : 'booking'),
            from_date: row.from_date ?? '',
            until_date: row.until_date ?? '',
            from_time: row.from_time ?? '',
            until_time: row.until_time ?? '',
            min_people: String(row.min_people ?? ''),
            max_people: String(row.max_people ?? ''),
            min_units: String(row.min_units ?? ''),
        });
    const form = useForm(() => ({
        payment: offer.payment,
        deposit: offer.deposit_amount === null ? 'percent' : 'amount',
        deposit_percent: String(offer.deposit_percent ?? ''),
        deposit_amount: written(offer.deposit_amount, digits),
        vat_rate:
            offer.vat_rate === null
                ? ''
                : String(Number(written(offer.vat_rate, 2))),
        withdrawal: offer.withdrawal,
        by_request: offer.by_request,
        answer_hours: String(offer.answer_hours),
        bands: offer.bands.map((band) =>
            keyed({
                ...band,
                amount: written(band.amount, digits),
                percent: String(band.percent ?? ''),
            }),
        ),
        cancellation: offer.cancellation.map(({ hours, percent }) =>
            keyed({ hours: String(hours), percent: String(percent) }),
        ),
        prices: prices.length > 0 ? prices.map(price) : [price({})],
    }));
    const { data } = form;
    type Row = (typeof data.prices)[number];
    const errors = form.errors as Record<string, string>;
    const leaveDialog = useUnsavedChanges(form.isDirty);

    const save = () => {
        form.transform((data) => ({
            ...data,
            revision: offer.revision,
            deposit_percent:
                data.payment === 'deposit' && data.deposit === 'percent'
                    ? typed(data.deposit_percent, 0)
                    : null,
            deposit_amount:
                data.payment === 'deposit' && data.deposit === 'amount'
                    ? typed(data.deposit_amount, digits)
                    : null,
            vat_rate: typed(data.vat_rate, 2),
            answer_hours: typed(data.answer_hours, 0) ?? '',
            bands: data.bands.map((band) => ({
                ...withoutKey(band),
                amount:
                    band.price === 'fixed' ? typed(band.amount, digits) : null,
                percent:
                    band.price === 'percent' ? typed(band.percent, 0) : null,
            })),
            cancellation: data.cancellation.map(({ hours, percent }) => ({
                hours: typed(hours, 0),
                percent: typed(percent, 0),
            })),
            prices: data.prices.map((row) => ({
                ...withoutKey(row),
                resource_id: row.resource_id ? Number(row.resource_id) : null,
                amount: typed(row.amount, digits),
                ...Object.fromEntries(
                    numbers.map((name) => [name, typed(row[name], 0)]),
                ),
            })),
        }));
        form.put(`/admin/booking/offers/${offer.id}/terms`, {
            preserveScroll: true,
            onSuccess: ({ props }) => onSaved(props as unknown as TermsProps),
            onError: () => window.scrollTo({ top: 0 }),
        });
    };

    type BandRow = (typeof data.bands)[number];
    const setBand = (band: BandRow, changed: Partial<BandRow>) =>
        form.setData({
            ...data,
            bands: data.bands.map((other) =>
                other === band ? { ...band, ...changed } : other,
            ),
        });
    const setPrices = (prices: Row[]) => form.setData('prices', prices);

    return (
        <>
            <Head title={`Prices and conditions, ${offer.title}`} />
            {leaveDialog}

            <Page>
                <OfferHeader
                    offer={offer}
                    part="terms"
                    actions={
                        mayChange && (
                            <Button form="terms" disabled={form.processing}>
                                Save
                            </Button>
                        )
                    }
                />
                <SaveErrors errors={errors} />
                {!mayChange && (
                    <Alert role="note">
                        <AlertDescription>
                            Only an administrator changes prices and conditions.
                        </AlertDescription>
                    </Alert>
                )}

                <Columns
                    aside={
                        <>
                            {offer.has_price && <TryCard offer={trial} />}
                            <NoAdvice />
                        </>
                    }
                >
                    <form
                        id="terms"
                        noValidate
                        onSubmit={(event) => {
                            event.preventDefault();
                            save();
                        }}
                    >
                        <fieldset disabled={!mayChange} className="space-y-6">
                            <SectionCard
                                icon={Tag}
                                title={`Prices, in ${currency}`}
                                description={`With VAT. From the top, the first row that fits counts, so the special ones stand first and the usual one last.${isByNight ? ' Each night looks for its own row.' : ''} When none fits, it cannot be booked.`}
                                action={
                                    <Button
                                        id="add-price"
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        onClick={() =>
                                            // A special one, before the usual one.
                                            setPrices([
                                                price({}),
                                                ...data.prices,
                                            ])
                                        }
                                    >
                                        <Plus aria-hidden="true" />
                                        Add row
                                    </Button>
                                }
                            >
                                <AnimatedList className="divide-y">
                                    {data.prices.map((row, index) => (
                                        <AnimatedItem
                                            key={row.key}
                                            className="py-5 first:pt-0 last:pb-0"
                                        >
                                            <PriceRow
                                                row={row}
                                                index={index}
                                                last={data.prices.length - 1}
                                                isByNight={isByNight}
                                                resources={resources}
                                                errors={errors}
                                                onChange={(changed) =>
                                                    setPrices(
                                                        data.prices.map(
                                                            (other) =>
                                                                other === row
                                                                    ? {
                                                                          ...row,
                                                                          ...changed,
                                                                      }
                                                                    : other,
                                                        ),
                                                    )
                                                }
                                                onMove={(to) => {
                                                    const others =
                                                        data.prices.filter(
                                                            (other) =>
                                                                other !== row,
                                                        );
                                                    // The same arrow, unless it is off at the end.
                                                    const isUp =
                                                        to !== 0 &&
                                                        (to === others.length ||
                                                            to! < index);
                                                    thenFocus(
                                                        () =>
                                                            setPrices(
                                                                to === null
                                                                    ? others
                                                                    : others.toSpliced(
                                                                          to,
                                                                          0,
                                                                          row,
                                                                      ),
                                                            ),
                                                        to === null
                                                            ? 'add-price'
                                                            : `price-${to}-${isUp ? 'up' : 'down'}`,
                                                    );
                                                }}
                                            />
                                        </AnimatedItem>
                                    ))}
                                </AnimatedList>
                                {data.prices.length === 0 && (
                                    <p className="text-sm/6 text-muted-foreground">
                                        Without a row nobody can book it. For
                                        what is free, write a row with 0.
                                    </p>
                                )}
                                <InputError message={errors.prices} />
                            </SectionCard>

                            <SectionCard
                                icon={Baby}
                                title="Children"
                                description="Without a row everybody is one of the people and pays the same. With one, visitors say how many adults come, and how many of each kind of children. At least one adult comes."
                                action={
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        disabled={data.bands.length >= 10}
                                        id="add-band"
                                        onClick={() =>
                                            form.setData('bands', [
                                                ...data.bands,
                                                keyed({
                                                    id: null,
                                                    names: {},
                                                    counts: true,
                                                    // Without a price of an adult there is no part of it.
                                                    price: data.prices.some(
                                                        ({ per }) =>
                                                            per === 'person' ||
                                                            per ===
                                                                'person_unit',
                                                    )
                                                        ? ('percent' as const)
                                                        : ('free' as const),
                                                    amount: '',
                                                    percent: '50',
                                                }),
                                            ])
                                        }
                                    >
                                        <Plus aria-hidden="true" />
                                        Add children
                                    </Button>
                                }
                            >
                                {data.bands.length > 0 && (
                                    <ul className="divide-y">
                                        {data.bands.map((band, index) => (
                                            <li
                                                key={band.key}
                                                className="space-y-4 py-5 first:pt-0 last:pb-0"
                                            >
                                                <div className="flex items-start gap-4">
                                                    <div
                                                        className={`${grid.two} min-w-0 flex-1`}
                                                    >
                                                        {languages.map(
                                                            (language) => (
                                                                <Line
                                                                    key={
                                                                        language
                                                                    }
                                                                    id={`band-${index}-${language}`}
                                                                    label={
                                                                        languages.length >
                                                                        1
                                                                            ? `Name, ${languageName(language)}`
                                                                            : 'Name'
                                                                    }
                                                                    placeholder={
                                                                        language ===
                                                                        languages[0]
                                                                            ? 'Children 3 to 12'
                                                                            : undefined
                                                                    }
                                                                    maxLength={
                                                                        60
                                                                    }
                                                                    required={
                                                                        language ===
                                                                        languages[0]
                                                                    }
                                                                    error={
                                                                        errors[
                                                                            `bands.${index}.names.${language}`
                                                                        ]
                                                                    }
                                                                    value={
                                                                        band
                                                                            .names[
                                                                            language
                                                                        ] ?? ''
                                                                    }
                                                                    onChange={(
                                                                        name,
                                                                    ) =>
                                                                        setBand(
                                                                            band,
                                                                            {
                                                                                names: {
                                                                                    ...band.names,
                                                                                    [language]:
                                                                                        name,
                                                                                },
                                                                            },
                                                                        )
                                                                    }
                                                                />
                                                            ),
                                                        )}
                                                        <Choice
                                                            id={`band-${index}-price`}
                                                            label="Each pays"
                                                            value={band.price}
                                                            options={[
                                                                [
                                                                    'percent',
                                                                    'A part of the price of an adult',
                                                                ],
                                                                [
                                                                    'fixed',
                                                                    'An amount',
                                                                ],
                                                                [
                                                                    'free',
                                                                    'Nothing',
                                                                ],
                                                            ]}
                                                            onChange={(price) =>
                                                                setBand(band, {
                                                                    price: price as Band['price'],
                                                                })
                                                            }
                                                        />
                                                        {band.price ===
                                                            'percent' && (
                                                            <Line
                                                                id={`band-${index}-percent`}
                                                                label="Percent"
                                                                inputMode="numeric"
                                                                hint="Of a price for each person. Where a row above is for the whole booking or night, it adds nothing."
                                                                error={
                                                                    errors[
                                                                        `bands.${index}.percent`
                                                                    ]
                                                                }
                                                                value={
                                                                    band.percent
                                                                }
                                                                onChange={(
                                                                    percent,
                                                                ) =>
                                                                    setBand(
                                                                        band,
                                                                        {
                                                                            percent,
                                                                        },
                                                                    )
                                                                }
                                                            />
                                                        )}
                                                        {band.price ===
                                                            'fixed' && (
                                                            <Line
                                                                id={`band-${index}-amount`}
                                                                label={`Amount, ${currency}`}
                                                                inputMode="decimal"
                                                                hint={`Added to the row above that counts: once, or for each ${isByNight ? 'night' : 'time in a row'} when that row does.`}
                                                                error={
                                                                    errors[
                                                                        `bands.${index}.amount`
                                                                    ]
                                                                }
                                                                value={
                                                                    band.amount
                                                                }
                                                                onChange={(
                                                                    amount,
                                                                ) =>
                                                                    setBand(
                                                                        band,
                                                                        {
                                                                            amount,
                                                                        },
                                                                    )
                                                                }
                                                            />
                                                        )}
                                                    </div>
                                                    <Button
                                                        type="button"
                                                        size="icon"
                                                        variant="ghost"
                                                        className="mt-5.5"
                                                        aria-label={`Remove ${band.names[languages[0]] || `kind ${index + 1}`}`}
                                                        onClick={() =>
                                                            thenFocus(
                                                                () =>
                                                                    form.setData(
                                                                        'bands',
                                                                        data.bands.filter(
                                                                            (
                                                                                other,
                                                                            ) =>
                                                                                other !==
                                                                                band,
                                                                        ),
                                                                    ),
                                                                'add-band',
                                                            )
                                                        }
                                                    >
                                                        <X />
                                                    </Button>
                                                </div>
                                                <Tick
                                                    checked={band.counts}
                                                    onChange={(counts) =>
                                                        setBand(band, {
                                                            counts,
                                                        })
                                                    }
                                                >
                                                    Each takes a place
                                                    <span className="block text-xs/5 text-muted-foreground">
                                                        And is one of the people
                                                        for the fewest and the
                                                        most, and for the rows
                                                        above.
                                                    </span>
                                                </Tick>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                                <InputError message={errors.bands} />
                            </SectionCard>

                            <SectionCard
                                icon={UserRound}
                                title="Who books"
                                description="A booking by hand in the panel needs no answer."
                            >
                                <div className="space-y-4">
                                    <Tick
                                        checked={data.by_request}
                                        onChange={(by_request) =>
                                            form.setData({
                                                ...data,
                                                by_request,
                                            })
                                        }
                                    >
                                        A person answers each request
                                        <span className="block max-w-[72ch] text-xs/5 text-muted-foreground">
                                            Visitors ask and pay nothing yet.
                                            The place is taken until you accept
                                            or refuse, under Bookings. What is
                                            paid online is asked for after you
                                            accept.
                                        </span>
                                    </Tick>
                                    {data.by_request && (
                                        <div className="max-w-xs">
                                            <Line
                                                id="answer_hours"
                                                label="Hours to answer"
                                                inputMode="numeric"
                                                hint="After that, or once it would begin, the request ends by itself and the place is free."
                                                error={errors.answer_hours}
                                                value={data.answer_hours}
                                                onChange={(answer_hours) =>
                                                    form.setData({
                                                        ...data,
                                                        answer_hours,
                                                    })
                                                }
                                            />
                                        </div>
                                    )}
                                </div>
                            </SectionCard>

                            <SectionCard
                                icon={CreditCard}
                                title="Payment"
                                description="Online needs Stripe or PayPal, under Integrations."
                            >
                                <div className={grid.two}>
                                    <Choice
                                        id="payment"
                                        label="When they pay"
                                        error={errors.payment}
                                        value={data.payment}
                                        options={Object.entries(payments)}
                                        onChange={(payment) =>
                                            form.setData({
                                                ...data,
                                                payment:
                                                    payment as typeof data.payment,
                                            })
                                        }
                                    />
                                    {data.payment === 'deposit' && (
                                        <>
                                            <Choice
                                                id="deposit"
                                                label="The deposit is"
                                                value={data.deposit}
                                                options={[
                                                    [
                                                        'percent',
                                                        'A part of the price',
                                                    ],
                                                    ['amount', 'An amount'],
                                                ]}
                                                onChange={(deposit) =>
                                                    form.setData({
                                                        ...data,
                                                        deposit,
                                                    })
                                                }
                                            />
                                            <Line
                                                id="deposit_percent"
                                                label={
                                                    data.deposit === 'percent'
                                                        ? 'Percent'
                                                        : `Amount, ${currency}`
                                                }
                                                hint="At least 0.50 is asked, and at most the price. The rest is paid on arrival, and you write it down in the booking."
                                                inputMode="decimal"
                                                error={
                                                    errors.deposit_percent ??
                                                    errors.deposit_amount
                                                }
                                                value={
                                                    data.deposit === 'percent'
                                                        ? data.deposit_percent
                                                        : data.deposit_amount
                                                }
                                                onChange={(value) =>
                                                    form.setData({
                                                        ...data,
                                                        [`deposit_${data.deposit}`]:
                                                            value,
                                                    })
                                                }
                                            />
                                        </>
                                    )}
                                    <Line
                                        id="vat_rate"
                                        label="VAT rate, %"
                                        hint="Already in the prices. Empty, no VAT is shown."
                                        inputMode="decimal"
                                        error={errors.vat_rate}
                                        value={data.vat_rate}
                                        onChange={(vat_rate) =>
                                            form.setData({ ...data, vat_rate })
                                        }
                                    />
                                </div>
                            </SectionCard>

                            <SectionCard
                                icon={CalendarX}
                                title="Who cancels"
                                description="Until so many hours before the start, this part of what was paid online goes back. After the last step nothing does, and without any step nothing ever does. You confirm each refund."
                                action={
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        disabled={data.cancellation.length >= 5}
                                        id="add-step"
                                        onClick={() =>
                                            form.setData('cancellation', [
                                                ...data.cancellation,
                                                keyed({
                                                    hours: '',
                                                    percent: '100',
                                                }),
                                            ])
                                        }
                                    >
                                        <Plus aria-hidden="true" />
                                        Add step
                                    </Button>
                                }
                            >
                                {data.cancellation.length > 0 && (
                                    <ul className="space-y-4">
                                        {data.cancellation.map(
                                            (step, index) => (
                                                <li
                                                    key={step.key}
                                                    className="flex items-start gap-4"
                                                >
                                                    {(
                                                        [
                                                            'hours',
                                                            'percent',
                                                        ] as const
                                                    ).map((name) => (
                                                        <div
                                                            key={name}
                                                            className="min-w-0 flex-1"
                                                        >
                                                            <Line
                                                                id={`cancellation-${index}-${name}`}
                                                                label={
                                                                    name ===
                                                                    'hours'
                                                                        ? 'Until hours before'
                                                                        : 'Percent back'
                                                                }
                                                                inputMode="numeric"
                                                                error={
                                                                    errors[
                                                                        `cancellation.${index}.${name}`
                                                                    ]
                                                                }
                                                                value={
                                                                    step[name]
                                                                }
                                                                onChange={(
                                                                    value,
                                                                ) =>
                                                                    form.setData(
                                                                        'cancellation',
                                                                        data.cancellation.map(
                                                                            (
                                                                                other,
                                                                            ) =>
                                                                                other ===
                                                                                step
                                                                                    ? {
                                                                                          ...step,
                                                                                          [name]: value,
                                                                                      }
                                                                                    : other,
                                                                        ),
                                                                    )
                                                                }
                                                            />
                                                        </div>
                                                    ))}
                                                    <Button
                                                        type="button"
                                                        size="icon"
                                                        variant="ghost"
                                                        className="mt-5.5"
                                                        aria-label={`Remove step ${index + 1}`}
                                                        onClick={() =>
                                                            thenFocus(
                                                                () =>
                                                                    form.setData(
                                                                        'cancellation',
                                                                        data.cancellation.filter(
                                                                            (
                                                                                other,
                                                                            ) =>
                                                                                other !==
                                                                                step,
                                                                        ),
                                                                    ),
                                                                'add-step',
                                                            )
                                                        }
                                                    >
                                                        <X />
                                                    </Button>
                                                </li>
                                            ),
                                        )}
                                    </ul>
                                )}
                                <InputError message={errors.cancellation} />
                            </SectionCard>

                            <SectionCard
                                icon={Scale}
                                title="Right of withdrawal"
                            >
                                <div className="space-y-4">
                                    <Tick
                                        checked={data.withdrawal}
                                        onChange={(withdrawal) =>
                                            form.setData({
                                                ...data,
                                                withdrawal,
                                            })
                                        }
                                    >
                                        Who booked it online can withdraw within
                                        the days of the law
                                    </Tick>
                                    <p className="max-w-[72ch] text-sm/6 text-muted-foreground">
                                        In the European Union the law gives no
                                        such right for “the provision of
                                        accommodation other than for residential
                                        purpose, transport of goods, car rental
                                        services, catering or services related
                                        to leisure activities if the contract
                                        provides for a specific date or period
                                        of performance” (directive 2011/83/EU,
                                        article 16, point l). A consultation, a
                                        lesson or a haircut is not in that list
                                        only because it has a date. Ask a lawyer
                                        before you turn it off.
                                    </p>
                                </div>
                            </SectionCard>
                        </fieldset>
                    </form>
                </Columns>
            </Page>
        </>
    );
}

type PriceFields = Record<
    | (typeof numbers)[number]
    | (typeof texts)[number]
    | 'resource_id'
    | 'amount'
    | 'per',
    string
> & { key: number; weekdays: number[] };

function PriceRow({
    row,
    index,
    last,
    isByNight,
    resources,
    errors,
    onChange,
    onMove,
}: {
    row: PriceFields;
    index: number;
    last: number;
    isByNight: boolean;
    resources: { id: number; name: string }[];
    errors: Record<string, string>;
    onChange: (
        changed: Partial<PriceFields & { per: StoredPrice['per'] }>,
    ) => void;
    /** To another place, or away. */
    onMove: (to: number | null) => void;
}) {
    const line = (
        name: Exclude<keyof PriceFields, 'key' | 'weekdays'>,
        label: string,
        type?: string,
    ) => (
        <Line
            id={`price-${index}-${name}`}
            label={label}
            type={type}
            inputMode={
                type ? undefined : name === 'amount' ? 'decimal' : 'numeric'
            }
            error={errors[`prices.${index}.${name}`]}
            value={row[name]}
            onChange={(value) => onChange({ [name]: value })}
        />
    );
    // Of when it was there first: a field that is emptied must not close it.
    const [hadCondition] = useState(
        row.weekdays.length > 0 ||
            row.resource_id !== '' ||
            [...numbers, ...texts].some((name) => row[name] !== ''),
    );
    const isOpen =
        hadCondition ||
        ['resource_id', ...numbers, ...texts].some(
            (name) => errors[`prices.${index}.${name}`],
        );
    const one = isByNight ? 'night' : 'time in a row';

    return (
        <div className="space-y-4">
            <div className="flex items-center justify-between gap-4">
                <h3 className="text-sm font-semibold">Row {index + 1}</h3>
                <div className="flex">
                    <Button
                        type="button"
                        size="icon"
                        variant="ghost"
                        id={`price-${index}-up`}
                        disabled={index === 0}
                        aria-label={`Move row ${index + 1} up`}
                        onClick={() => onMove(index - 1)}
                    >
                        <ArrowUp />
                    </Button>
                    <Button
                        type="button"
                        size="icon"
                        variant="ghost"
                        id={`price-${index}-down`}
                        disabled={index === last}
                        aria-label={`Move row ${index + 1} down`}
                        onClick={() => onMove(index + 1)}
                    >
                        <ArrowDown />
                    </Button>
                    <Button
                        type="button"
                        size="icon"
                        variant="ghost"
                        aria-label={`Remove row ${index + 1}`}
                        onClick={() => onMove(null)}
                    >
                        <X />
                    </Button>
                </div>
            </div>
            <div className={grid.two}>
                {line('amount', 'Amount')}
                <Choice
                    id={`price-${index}-per`}
                    label="For"
                    value={row.per}
                    options={[
                        ['booking', 'The whole booking'],
                        ['unit', `Each ${one}`],
                        ['person', 'Each person'],
                        ['person_unit', `Each person and ${one}`],
                    ]}
                    onChange={(per) =>
                        onChange({ per: per as StoredPrice['per'] })
                    }
                />
            </div>
            <details
                className="group"
                // One that says when it counts shows it.
                open={isOpen}
            >
                <summary className="cursor-pointer rounded-sm text-sm/6 font-medium underline-offset-4 outline-none hover:underline focus-visible:ring-[3px] focus-visible:ring-ring/50">
                    When it counts
                </summary>
                <div className="mt-4 space-y-4">
                    <Weekdays
                        value={row.weekdays}
                        onChange={(weekdays) => onChange({ weekdays })}
                    />
                    <div className={grid.four}>
                        {line('from_date', 'First day', 'date')}
                        {line('until_date', 'Last day', 'date')}
                        {!isByNight && line('from_time', 'Starts from', 'time')}
                        {!isByNight &&
                            line('until_time', 'Starts before', 'time')}
                        {line('min_people', 'People, at least')}
                        {line('max_people', 'People, at most')}
                        {line(
                            'min_units',
                            isByNight
                                ? 'Nights, at least'
                                : 'In a row, at least',
                        )}
                    </div>
                    {(resources.length > 1 || row.resource_id !== '') && (
                        <Choice
                            id={`price-${index}-resource_id`}
                            label="Only for"
                            none="Whatever serves it"
                            error={errors[`prices.${index}.resource_id`]}
                            value={row.resource_id}
                            options={[
                                ...resources.map(
                                    ({ id, name }): [string, string] => [
                                        String(id),
                                        name,
                                    ],
                                ),
                                ...(row.resource_id !== '' &&
                                !resources.some(
                                    ({ id }) => String(id) === row.resource_id,
                                )
                                    ? [
                                          [
                                              row.resource_id,
                                              'One that no longer serves it',
                                          ] as [string, string],
                                      ]
                                    : []),
                            ]}
                            onChange={(resource_id) =>
                                onChange({ resource_id })
                            }
                        />
                    )}
                </div>
            </details>
        </div>
    );
}

Terms.layout = ({ offer }: TermsProps) => ({
    breadcrumbs: offerBreadcrumbs(offer, 'Prices and conditions'),
});
