import { Head, Link } from '@inertiajs/react';
import { Info, Percent } from 'lucide-react';
import { useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import {
    DataCell,
    DataTable,
    DataTableRow,
    NameCell,
} from '@/components/data-table';
import InputError from '@/components/input-error';
import { Columns, Page, PageHeader } from '@/components/page';
import { SaveErrors } from '@/components/save-errors';
import { SectionCard } from '@/components/section-card';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useForm } from '@/hooks/use-form';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import { rateOf, typed, written } from '@/pages/modules/shop/amounts';
import { NoAdvice } from '@/components/no-advice';
import { t, tn, tx } from '@/lib/t';

export type VatProps = {
    /** Those of the zones, without that of the shop. */
    countries: { code: string; name: string }[];
    /** Those of the products, in hundredths of a percent as every rate. */
    homeRates: number[];
    rates: { country: string; home_rate: number; rate: number }[];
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
            <Head title={t('VAT abroad')} />
            {leaveDialog}

            <Page>
                <PageHeader
                    title={t('VAT abroad')}
                    description={t(
                        'What you charge in another country of the European Union for what has a rate at home.',
                    )}
                    sticky={cells.length > 0}
                    actions={
                        cells.length > 0 && (
                            <Button form="rates" disabled={form.processing}>
                                {t('Save')}
                            </Button>
                        )
                    }
                />
                <NoAdvice />
                <SaveErrors errors={errors} />

                {!isUsed && (
                    <Alert variant="warning">
                        <AlertDescription>
                            {t(
                                'The shop charges the VAT of its own country everywhere, so these rates are not used.',
                            )}
                        </AlertDescription>
                    </Alert>
                )}

                <Columns
                    aside={
                        <SectionCard
                            icon={Info}
                            title={t('Rules of the VAT abroad')}
                        >
                            <div className="space-y-3 text-sm/6 text-muted-foreground">
                                <p>
                                    {tx(
                                        'Above 10,000 EUR a year of sales to consumers in other countries of the European Union, all together, the VAT is that of the country of the buyer. You can declare it at home with the <oss>One Stop Shop (OSS)</oss>. Below it you may charge your own: choose it under <selling>Selling</selling>.',
                                        {
                                            oss: (words) => (
                                                <a
                                                    href="https://vat-one-stop-shop.ec.europa.eu/index_en"
                                                    target="_blank"
                                                    rel="noreferrer"
                                                    className="font-medium text-foreground underline underline-offset-4"
                                                >
                                                    {words}
                                                </a>
                                            ),
                                            selling: (words) => (
                                                <Link
                                                    href="/admin/shop/selling"
                                                    className="font-medium text-foreground underline underline-offset-4"
                                                >
                                                    {words}
                                                </Link>
                                            ),
                                        },
                                    )}
                                </p>
                                <p>
                                    {t(
                                        'The price is the same in every country, so a higher rate leaves you less. A product without a rate here cannot be ordered to that country.',
                                    )}
                                </p>
                                <p>
                                    {t(
                                        'The table does not cover two products with one rate at home and different ones abroad, nor the Azores, Madeira and some valleys of Austria. Do not send there what does not fit.',
                                    )}
                                </p>
                            </div>
                        </SectionCard>
                    }
                >
                    {cells.length === 0 ? (
                        <EmptyState
                            icon={Percent}
                            title={t(
                                countries.length === 0
                                    ? 'You send to no other country'
                                    : 'No product has a VAT rate yet',
                            )}
                            action={
                                countries.length === 0 && (
                                    <Button variant="outline" asChild>
                                        <Link href="/admin/shop/delivery">
                                            {t('Open Delivery')}
                                        </Link>
                                    </Button>
                                )
                            }
                        >
                            {t(
                                countries.length === 0
                                    ? 'Add a country under Delivery, and its rates appear here.'
                                    : 'Write the rate of each product in its editor, and it appears here with that of the other countries.',
                            )}
                        </EmptyState>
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
                                icon={Percent}
                                title={t('Rates')}
                                flush
                                description={
                                    missing > 0 &&
                                    tn(
                                        ':count missing.|:count missing.',
                                        missing,
                                    )
                                }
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
                                                {t(
                                                    'Propose the standard rates',
                                                )}
                                            </Button>
                                            <p className="text-xs/5 text-muted-foreground">
                                                {t(
                                                    'Fills in the empty ones beside :percent% from Your Europe, as of 13 July 2026. Check them before you save.',
                                                    { percent: rateOf(own) },
                                                )}
                                            </p>
                                        </div>
                                    )
                                }
                            >
                                <DataTable
                                    className="min-w-0"
                                    columns={[
                                        { title: t('Country') },
                                        ...homeRates.map((home) => ({
                                            title: t(':percent% at home', {
                                                percent: rateOf(home),
                                            }),
                                        })),
                                    ]}
                                >
                                    {countries.map(({ code, name }, row) => (
                                        <DataTableRow key={code}>
                                            <NameCell title={name} />
                                            {homeRates.map((home, column) => {
                                                const index =
                                                    row * homeRates.length +
                                                    column;
                                                const id = `rate-${index}`;
                                                const error =
                                                    errors[
                                                        `rates.${index}.rate`
                                                    ];

                                                return (
                                                    <DataCell key={home}>
                                                        <Input
                                                            inputMode="decimal"
                                                            aria-label={t(
                                                                ':name, percentage for :percent% at home',
                                                                {
                                                                    name,
                                                                    percent:
                                                                        rateOf(
                                                                            home,
                                                                        ),
                                                                },
                                                            )}
                                                            aria-invalid={
                                                                error
                                                                    ? true
                                                                    : undefined
                                                            }
                                                            aria-describedby={
                                                                error
                                                                    ? `${id}-error`
                                                                    : undefined
                                                            }
                                                            value={
                                                                form.data.rates[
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
                                                            className="w-24 tabular-nums"
                                                        />
                                                        <InputError
                                                            id={`${id}-error`}
                                                            message={error}
                                                        />
                                                    </DataCell>
                                                );
                                            })}
                                        </DataTableRow>
                                    ))}
                                </DataTable>
                            </SectionCard>
                        </form>
                    )}
                </Columns>
            </Page>
        </>
    );
}

Vat.layout = () => ({
    breadcrumbs: [{ title: t('VAT abroad'), href: address }],
});
