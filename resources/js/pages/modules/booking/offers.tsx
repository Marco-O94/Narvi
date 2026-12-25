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
    payment: keyof typeof payments;
    resources: string[];
    /** The lowest amount of the price list. */
    from: number | null;
};

const address = '/admin/booking/offers';

export const payments = {
    full: 'In full, online',
    deposit: 'A deposit, online',
    arrival: 'On arrival',
};

const states = [
    ['all', 'All'],
    ['published', 'Published'],
    ['draft', 'Drafts'],
] as const;

export default function Offers({
    offers,
    state,
    counts,
    currency,
}: {
    offers: Paginated<OfferItem>;
    state: (typeof states)[number][0];
    counts: Record<string, number>;
    currency: string;
}) {
    const add = (
        <Link href={`${address}/create`}>
            <Plus aria-hidden="true" />
            Add offer
        </Link>
    );

    return (
        <>
            <Head title="Offers" />

            <Page>
                <PageHeader
                    title="Offers"
                    description="What a visitor books, such as a double room, a dinner, a tour or a consultation."
                    actions={<Button asChild>{add}</Button>}
                />

                <div className="space-y-4">
                    <ListCard
                        label="Offers"
                        views={
                            <SectionNav
                                label="Views of the offers"
                                value={state}
                                items={states.map(([id, title]) => ({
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
                                label="Search by title"
                                filters={{ state }}
                            />
                        }
                    >
                        {offers.data.length > 0 ? (
                            <DataTable
                                className="min-w-190"
                                columns={[
                                    { title: 'Offer', width: '34%' },
                                    { title: 'Served by', width: '22%' },
                                    { title: 'Payment', width: '16%' },
                                    {
                                        title: `From, ${currency}`,
                                        width: '12%',
                                        numeric: true,
                                    },
                                    { title: 'State' },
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
                                            meta={`${offer.unit === 'night' ? 'By the night' : `${offer.unit_minutes} minutes`}, up to ${offer.max_people} people`}
                                        />
                                        <DataCell
                                            quiet
                                            alert={offer.resources.length === 0}
                                        >
                                            {offer.resources.length === 0
                                                ? 'Nothing yet'
                                                : [
                                                      offer.resources
                                                          .slice(0, 3)
                                                          .join(', '),
                                                      offer.resources.length >
                                                          3 &&
                                                          ` and ${offer.resources.length - 3} more`,
                                                  ]}
                                        </DataCell>
                                        <DataCell quiet>
                                            {payments[offer.payment]}
                                        </DataCell>
                                        <DataCell
                                            numeric
                                            alert={offer.from === null}
                                        >
                                            {offer.from === null
                                                ? 'None'
                                                : written(
                                                      offer.from,
                                                      digitsOf(currency),
                                                  )}
                                        </DataCell>
                                        <DataCell>
                                            {offer.published ? (
                                                <StatusBadge state="done">
                                                    Published
                                                </StatusBadge>
                                            ) : (
                                                <StatusBadge state="draft">
                                                    Draft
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
                                        ? `No offer matches “${offers.search}”`
                                        : 'No offer here'
                                }
                                action={
                                    <Button variant="outline" asChild>
                                        <Link href={address}>Show all</Link>
                                    </Button>
                                }
                            />
                        ) : (
                            <EmptyState
                                icon={CalendarDays}
                                title="No offers yet"
                                action={
                                    <Button variant="outline" asChild>
                                        {add}
                                    </Button>
                                }
                            >
                                First add what is occupied, such as rooms,
                                tables or people, under{' '}
                                <Link
                                    href="/admin/booking/resources"
                                    className="underline underline-offset-4"
                                >
                                    Resources
                                </Link>
                                . Then say here what can be booked.
                            </EmptyState>
                        )}
                    </ListCard>

                    <Pagination list={offers} label="Offers" />
                </div>
            </Page>
        </>
    );
}

Offers.layout = {
    breadcrumbs: [{ title: 'Offers', href: address }],
};
