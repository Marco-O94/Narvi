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

const states = [
    ['all', 'All'],
    ['active', 'In use'],
    ['off', 'Off'],
] as const;

export default function Resources({
    resources,
    state,
    counts,
}: {
    resources: Paginated<ResourceItem>;
    state: (typeof states)[number][0];
    counts: Record<string, number>;
}) {
    const add = (
        <Link href={`${address}/create`}>
            <Plus aria-hidden="true" />
            Add resource
        </Link>
    );

    return (
        <>
            <Head title="Resources" />

            <Page>
                <PageHeader
                    title="Resources"
                    description="What a booking occupies: rooms, tables, people, a dining room. None is given twice."
                    actions={<Button asChild>{add}</Button>}
                />

                <div className="space-y-4">
                    <ListCard
                        label="Resources"
                        views={
                            <SectionNav
                                label="Views of the resources"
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
                                list={resources}
                                label="Search by name"
                                filters={{ state }}
                            />
                        }
                    >
                        {resources.data.length > 0 ? (
                            <DataTable
                                className="min-w-150"
                                columns={[
                                    { title: 'Resource', width: '30%' },
                                    { title: 'Serves', width: '34%' },
                                    { title: 'Places', numeric: true },
                                    { title: 'People', numeric: true },
                                    { title: 'State', width: '14%' },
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
                                                'No offer yet'}
                                        </DataCell>
                                        <DataCell numeric>
                                            {resource.capacity}
                                        </DataCell>
                                        <DataCell numeric quiet>
                                            {resource.max_people === null
                                                ? `${resource.min_people} or more`
                                                : `${resource.min_people} to ${resource.max_people}`}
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
                                                    ? 'Off'
                                                    : resource.needs_look
                                                      ? 'Check calendars'
                                                      : 'In use'}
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
                                        ? `No resource matches “${resources.search}”`
                                        : 'No resource here'
                                }
                                action={
                                    <Button variant="outline" asChild>
                                        <Link href={address}>Show all</Link>
                                    </Button>
                                }
                            />
                        ) : (
                            <EmptyState
                                icon={DoorOpen}
                                title="No resources yet"
                                action={
                                    <Button variant="outline" asChild>
                                        {add}
                                    </Button>
                                }
                            >
                                Add each room, table or person that can be
                                booked. A dining room that is not divided in
                                tables is one, with as many places as seats.
                            </EmptyState>
                        )}
                    </ListCard>

                    <Pagination list={resources} label="Resources" />
                </div>
            </Page>
        </>
    );
}

Resources.layout = {
    breadcrumbs: [{ title: 'Resources', href: address }],
};
