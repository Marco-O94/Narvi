import { Head, Link, router } from '@inertiajs/react';
import { DoorOpen, Plus, SearchX } from 'lucide-react';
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
import { t, tn } from '@/lib/t';
import type { Paginated } from '@/types';

export type ResourceItem = {
    id: number;
    name: string;
    capacity: number;
    min_people: number;
    max_people: number | null;
    timezone: string | null;
    is_active: boolean;
    /** A calendar of another site was not read for hours, or only in part. */
    needs_look: boolean;
    offers: string[];
};

const address = '/admin/booking/resources';

const states = () =>
    [
        ['all', t('All', {}, 'booking')],
        ['active', t('In use')],
        ['off', t('Off', {}, 'resource')],
    ] as const;

export default function Resources({
    resources,
    state,
    counts,
}: {
    resources: Paginated<ResourceItem>;
    state: ReturnType<typeof states>[number][0];
    counts: Record<string, number>;
}) {
    const add = (
        <Link href={`${address}/create`}>
            <Plus aria-hidden="true" />
            {t('Add resource')}
        </Link>
    );

    return (
        <>
            <Head title={t('Resources')} />

            <Page>
                <PageHeader
                    title={t('Resources')}
                    description={t(
                        'The rooms, tables and people that can be booked.',
                    )}
                    actions={<Button asChild>{add}</Button>}
                />

                <div className="space-y-4">
                    <ListCard
                        label={t('Resources')}
                        views={
                            <SectionNav
                                label={t('Views of the resources')}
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
                                list={resources}
                                label={t('Search by name')}
                                filters={{ state }}
                            />
                        }
                    >
                        {resources.data.length > 0 ? (
                            <DataTable
                                className="min-w-150"
                                columns={[
                                    { title: t('Resource'), width: '30%' },
                                    { title: t('Offers'), width: '34%' },
                                    { title: t('People'), numeric: true },
                                    { title: t('State'), width: '14%' },
                                ]}
                            >
                                {resources.data.map((resource) => (
                                    <DataTableRow key={resource.id}>
                                        <NameCell
                                            title={
                                                <Link
                                                    href={`${address}/${resource.id}`}
                                                >
                                                    {resource.name}
                                                </Link>
                                            }
                                            meta={resource.timezone}
                                        />
                                        <DataCell
                                            quiet
                                            alert={resource.offers.length === 0}
                                        >
                                            {resource.offers.join(', ') ||
                                                t('No offer yet')}
                                        </DataCell>
                                        <DataCell numeric quiet>
                                            {resource.max_people === null
                                                ? t(':count or more', {
                                                      count: resource.min_people,
                                                  })
                                                : t(':from to :until', {
                                                      from: resource.min_people,
                                                      until: resource.max_people,
                                                  })}
                                            {resource.capacity > 1 && (
                                                <span className="block text-xs/4">
                                                    {tn(
                                                        ':count place|:count places',
                                                        resource.capacity,
                                                    )}
                                                </span>
                                            )}
                                        </DataCell>
                                        <DataCell>
                                            <StatusBadge
                                                state={
                                                    !resource.is_active
                                                        ? 'off'
                                                        : resource.needs_look
                                                          ? 'improve'
                                                          : 'done'
                                                }
                                            >
                                                {!resource.is_active
                                                    ? t('Off', {}, 'resource')
                                                    : resource.needs_look
                                                      ? t('Check calendars')
                                                      : t('In use')}
                                            </StatusBadge>
                                        </DataCell>
                                    </DataTableRow>
                                ))}
                            </DataTable>
                        ) : resources.search || state !== 'all' ? (
                            <EmptyState
                                icon={SearchX}
                                title={
                                    resources.search
                                        ? t('No resource matches “:search”', {
                                              search: resources.search,
                                          })
                                        : t('No resource here')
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
                                icon={DoorOpen}
                                title={t('No resources yet')}
                            >
                                {t(
                                    'Add each room, table or person that can be booked.',
                                )}
                            </EmptyState>
                        )}
                    </ListCard>

                    <Pagination list={resources} label={t('Resources')} />
                </div>
            </Page>
        </>
    );
}

Resources.layout = () => ({
    breadcrumbs: [{ title: t('Resources'), href: address }],
});
