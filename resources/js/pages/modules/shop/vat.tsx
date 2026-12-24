import { Head, Link, useForm } from '@inertiajs/react';
import { Percent } from 'lucide-react';
import { useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import InputError from '@/components/input-error';
import { Page, PageHeader } from '@/components/page';
import { SaveErrors } from '@/components/save-errors';
import { SectionCard } from '@/components/section-card';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import { typed, written } from '@/pages/modules/shop/amounts';
import { NoAdvice } from '@/pages/modules/shop/selling-parts';

export type VatProps = {
    /** Those of the zones, without that of the shop. */
    countries: { code: string; name: string }[];
    /** Those of the products, in hundredths of a percent as every rate. */
    homeRates: number[];
    rates: { country: string; home_rate: number; rate: number }[];
    /** The day of the last save. */
    confirmedAt: string | null;
    country: string | null;
    /** The shop charges the rates of the country of the buyer. */
    isUsed: boolean;
    /** To propose them, and never used by itself. */
    standard: Record<string, number>;
    /** What is stored, in few characters: the server refuses the form when it is no longer that. */
    seen: string;
};

const address = '/admin/shop/vat';
const percent = (rate: number) => String(Number(written(rate, 2)));

export default function Vat({
    countries,
    homeRates,
    rates,
    confirmedAt,
    country,
    isUsed,
    standard,
    seen: loaded,
}: VatProps) {
    // Of when the form was filled, and not of the answer that says that somebody else saved.
    const [seen, setSeen] = useState(loaded);
    const cells = countries.flatMap(({ code }) =>
        homeRates.map((home) => ({ country: code, home_rate: home })),
    );
    const form = useForm({
        rates: cells.map((cell) => {
            const stored = rates.find(
                (rate) =>
                    rate.country === cell.country &&
                    rate.home_rate === cell.home_rate,
            );

            return stored ? percent(stored.rate) : '';
        }),
    });
    const leaveDialog = useUnsavedChanges(form.isDirty);
    const errors = form.errors as Record<string, string>;
    const own = country === null ? undefined : standard[country];
    const missing = form.data.rates.filter((rate) => rate.trim() === '').length;

    const write = (index: number, value: string) =>
        form.setData(
            'rates',
            form.data.rates.map((rate, at) => (at === index ? value : rate)),
        );
    const save = () => {
        form.transform((data) => ({
            seen,
            rates: cells.map((cell, index) => ({
                ...cell,
                rate: typed(data.rates[index], 2),
            })),
        }));
        form.put(address, {
            preserveScroll: true,
            onSuccess: ({ props }) => setSeen(props.seen as string),
        });
    };

    return (
        <>
            <Head title="VAT abroad" />
            {leaveDialog}

            <Page>
                <PageHeader
                    title="VAT abroad"
                    description="What you charge in another country of the European Union for what has a rate at home."
                    actions={
                        cells.length > 0 && (
                            <Button form="rates" disabled={form.processing}>
                                Save
                            </Button>
                        )
                    }
                />
                <NoAdvice />
                <SaveErrors errors={errors} />

                <div className="max-w-prose space-y-3 text-sm/6 text-muted-foreground">
                    <p>
                        Above 10,000 EUR a year of sales to consumers in the
                        other countries, all together, the VAT is that of the
                        country where it goes. You can declare it at home with
                        the{' '}
                        <a
                            href="https://vat-one-stop-shop.ec.europa.eu/index_en"
                            target="_blank"
                            rel="noreferrer"
                            className="font-medium text-foreground underline underline-offset-4"
                        >
                            One Stop Shop (OSS)
                        </a>
                        . Below it you may charge that of your country, and you
                        say so on the page{' '}
                        <Link
                            href="/admin/shop/selling"
                            className="font-medium text-foreground underline underline-offset-4"
                        >
                            Selling
                        </Link>
                        .
                    </p>
                    <p>
                        <strong className="font-medium text-foreground">
                            Visitors see the same price in every country.
                        </strong>{' '}
                        Only the part that is VAT changes, so a higher rate
                        leaves you less. An article whose rate is missing here
                        cannot be ordered to that country.
                    </p>
                    <p>
                        Two articles with one rate at home and different ones
                        abroad do not fit in this table. Do not send them to
                        that country. The Azores, Madeira and some valleys of
                        Austria have rates of their own, which are not here
                        either.
                    </p>
                </div>

                {!isUsed && (
                    <Alert variant="warning">
                        <AlertDescription>
                            The shop charges the VAT of its own country
                            everywhere, so these rates are not used.
                        </AlertDescription>
                    </Alert>
                )}

                {cells.length === 0 ? (
                    <EmptyState
                        icon={Percent}
                        title={
                            countries.length === 0
                                ? 'You send to no other country'
                                : 'No product has a VAT rate yet'
                        }
                        action={
                            countries.length === 0 && (
                                <Button variant="outline" asChild>
                                    <Link href="/admin/shop/delivery">
                                        Delivery
                                    </Link>
                                </Button>
                            )
                        }
                    />
                ) : (
                    <form
                        id="rates"
                        noValidate
                        onSubmit={(event) => {
                            event.preventDefault();
                            save();
                        }}
                    >
                        <SectionCard
                            title="Rates"
                            description={[
                                missing > 0 && `${missing} missing.`,
                                confirmedAt && `Last saved on ${confirmedAt}.`,
                            ]
                                .filter(Boolean)
                                .join(' ')}
                            action={
                                own !== undefined &&
                                homeRates.includes(own) && (
                                    <div className="max-w-xs space-y-1">
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            onClick={() =>
                                                form.setData(
                                                    'rates',
                                                    form.data.rates.map(
                                                        (rate, index) =>
                                                            rate.trim() ===
                                                                '' &&
                                                            cells[index]
                                                                .home_rate ===
                                                                own
                                                                ? percent(
                                                                      standard[
                                                                          cells[
                                                                              index
                                                                          ]
                                                                              .country
                                                                      ],
                                                                  )
                                                                : rate,
                                                    ),
                                                )
                                            }
                                        >
                                            Propose the standard rates
                                        </Button>
                                        <p className="text-xs/5 text-muted-foreground">
                                            From Your Europe, looked at on 13
                                            July 2026. It fills in what is empty
                                            beside {percent(own)}%. Check them:
                                            nothing counts until you save.
                                        </p>
                                    </div>
                                )
                            }
                        >
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b text-left">
                                            <th
                                                scope="col"
                                                className="py-2 pr-4 font-medium"
                                            >
                                                Country
                                            </th>
                                            {homeRates.map((home) => (
                                                <th
                                                    key={home}
                                                    scope="col"
                                                    className="py-2 pr-4 font-medium"
                                                >
                                                    {percent(home)}% at home
                                                </th>
                                            ))}
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {countries.map(
                                            ({ code, name }, row) => (
                                                <tr key={code}>
                                                    <th
                                                        scope="row"
                                                        className="py-2 pr-4 text-left font-normal"
                                                    >
                                                        {name}
                                                    </th>
                                                    {homeRates.map(
                                                        (home, column) => {
                                                            const index =
                                                                row *
                                                                    homeRates.length +
                                                                column;
                                                            const error =
                                                                errors[
                                                                    `rates.${index}.rate`
                                                                ];

                                                            return (
                                                                <td
                                                                    key={home}
                                                                    className="py-2 pr-4 align-top"
                                                                >
                                                                    <Input
                                                                        inputMode="decimal"
                                                                        aria-label={`${name}, percentage for ${percent(home)}% at home`}
                                                                        aria-invalid={
                                                                            error
                                                                                ? true
                                                                                : undefined
                                                                        }
                                                                        aria-describedby={
                                                                            error
                                                                                ? `rate-${index}-error`
                                                                                : undefined
                                                                        }
                                                                        value={
                                                                            form
                                                                                .data
                                                                                .rates[
                                                                                index
                                                                            ]
                                                                        }
                                                                        onChange={({
                                                                            target,
                                                                        }) =>
                                                                            write(
                                                                                index,
                                                                                target.value,
                                                                            )
                                                                        }
                                                                        className="w-24"
                                                                    />
                                                                    <InputError
                                                                        id={`rate-${index}-error`}
                                                                        message={
                                                                            error
                                                                        }
                                                                    />
                                                                </td>
                                                            );
                                                        },
                                                    )}
                                                </tr>
                                            ),
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        </SectionCard>
                    </form>
                )}
            </Page>
        </>
    );
}

Vat.layout = {
    breadcrumbs: [{ title: 'VAT abroad', href: address }],
};
