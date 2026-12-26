import { Head, Link, router } from '@inertiajs/react';
import { CalendarDays, Plus, SearchX } from 'lucide-react';
import {
    DataCell,
    DataTable,
    DataTableRow,
    ListCard,
    NameCell,
} from '@/components/data-table';
import { EmptyState } from '@/components/empty-state';
import { Page, PageHeader } from '@/components/page';
import { ListSearch, Pagination } from '@/components/pagination';
import { SectionNav } from '@/components/section-nav';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { digitsOf, written } from '@/lib/amounts';
import { t, tn, tx } from '@/lib/t';
import { Picture } from '@/pages/modules/booking/parts';
import type { Paginated } from '@/types';

export type OfferHead = {
    id: number;
    title: string;
    code: string;
    slug: string;
    published: boolean;
    revision: number;
    picture: string | null;
    has_price: boolean;
};

export type OfferItem = OfferHead & {
    unit: 'night' | 'slot';
    unit_minutes: number | null;
    max_people: number;
    payment: keyof ReturnType<typeof payments>;
    resources: string[];
    /** The lowest amount of the price list. */
    from: number | null;
};

const address = '/admin/booking/offers';

export const payments = () => ({
    full: t('In full, online'),
    deposit: t('A deposit, online'),
    arrival: t('On arrival'),
});

const states = () =>
    [
        ['all', t('All', {}, 'booking')],
        ['published', t('Published', {}, 'offers')],
        ['draft', t('Drafts')],
    ] as const;

export default function Offers({
    offers,
    state,
    counts,
    currency,
}: {
    offers: Paginated<OfferItem>;
    state: ReturnType<typeof states>[number][0];
    counts: Record<string, number>;
    currency: string;
}) {
    const add = (
        <Link href={`${address}/create`}>
            <Plus aria-hidden="true" />
            {t('Add offer')}
        </Link>
    );

    return (
        <>
            <Head title={t('Offers')} />

            <Page>
                <PageHeader
                    title={t('Offers')}
                    description={t('What visitors can book.')}
                    actions={<Button asChild>{add}</Button>}
                />

                <div className="space-y-4">
                    <ListCard
                        label={t('Offers')}
                        views={
                            <SectionNav
                                label={t('Views of the offers')}
                                value={state}
                                items={states().map(([id, title]) => ({
                                    id,
                                    title,
                                    count: counts[id],
                                }))}
                                onSelect={(state) =>
                                    router.get(
                                        address,
                                        { state },
                                        {
                                            preserveScroll: true,
                                            preserveState: true,
                                        },
                                    )
                                }
                            />
                        }
                        search={
                            <ListSearch
                                list={offers}
                                label={t('Search by title')}
                                filters={{ state }}
                            />
                        }
                    >
                        {offers.data.length > 0 ? (
                            <DataTable
                                className="min-w-190"
                                columns={[
                                    { title: t('Offer'), width: '34%' },
                                    { title: t('Resources'), width: '22%' },
                                    { title: t('Payment'), width: '16%' },
                                    {
                                        title: t('From, :currency', {
                                            currency,
                                        }),
                                        width: '12%',
                                        numeric: true,
                                    },
                                    { title: t('State') },
                                ]}
                            >
                                {offers.data.map((offer) => (
                                    <DataTableRow key={offer.id}>
                                        <NameCell
                                            picture={
                                                <Picture src={offer.picture} />
                                            }
                                            title={
                                                <Link
                                                    href={`${address}/${offer.id}`}
                                                >
                                                    {offer.title}
                                                </Link>
                                            }
                                            meta={[
                                                offer.unit === 'night'
                                                    ? t('By the night')
                                                    : t(':count minutes', {
                                                          count:
                                                              offer.unit_minutes ??
                                                              '',
                                                      }),
                                                offer.max_people > 1 &&
                                                    t('up to :count people', {
                                                        count: offer.max_people,
                                                    }),
                                            ]
                                                .filter(Boolean)
                                                .join(', ')}
                                        />
                                        <DataCell
                                            quiet
                                            alert={offer.resources.length === 0}
                                        >
                                            {offer.resources.length === 0
                                                ? t('Nothing yet')
                                                : offer.resources.length > 3
                                                  ? tn(
                                                        ':names and :count more|:names and :count more',
                                                        offer.resources.length -
                                                            3,
                                                        {
                                                            names: offer.resources
                                                                .slice(0, 3)
                                                                .join(', '),
                                                        },
                                                    )
                                                  : offer.resources.join(', ')}
                                        </DataCell>
                                        <DataCell quiet>
                                            {payments()[offer.payment]}
                                        </DataCell>
                                        <DataCell
                                            numeric
                                            alert={offer.from === null}
                                        >
                                            {offer.from === null
                                                ? t('None', {}, 'price')
                                                : written(
                                                      offer.from,
                                                      digitsOf(currency),
                                                  )}
                                        </DataCell>
                                        <DataCell>
                                            {offer.published ? (
                                                <StatusBadge state="done">
                                                    {t(
                                                        'Published',
                                                        {},
                                                        'offers',
                                                    )}
                                                </StatusBadge>
                                            ) : (
                                                <StatusBadge state="draft">
                                                    {t('Draft')}
                                                </StatusBadge>
                                            )}
                                        </DataCell>
                                    </DataTableRow>
                                ))}
                            </DataTable>
                        ) : offers.search || state !== 'all' ? (
                            <EmptyState
                                icon={SearchX}
                                title={
                                    offers.search
                                        ? t('No offer matches “:search”', {
                                              search: offers.search,
                                          })
                                        : t('No offer here')
                                }
                                action={
                                    <Button variant="outline" asChild>
                                        <Link href={address}>
                                            {t('Show all')}
                                        </Link>
                                    </Button>
                                }
                            />
                        ) : (
                            <EmptyState
                                icon={CalendarDays}
                                title={t('No offers yet')}
                            >
                                {tx(
                                    'First add the rooms, tables or people under <a>Resources</a>. Then say here what can be booked.',
                                    {
                                        a: (words) => (
                                            <Link
                                                href="/admin/booking/resources"
                                                className="underline underline-offset-4"
                                            >
                                                {' '}
                                                {words}{' '}
                                            </Link>
                                        ),
                                    },
                                )}
                            </EmptyState>
                        )}
                    </ListCard>

                    <Pagination list={offers} label={t('Offers')} />
                </div>
            </Page>
        </>
    );
}

Offers.layout = () => ({
    breadcrumbs: [{ title: t('Offers'), href: address }],
});
