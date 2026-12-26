import { Head, Link, router } from '@inertiajs/react';
import { FileSpreadsheet, Package, SearchX } from 'lucide-react';
import {
    DataCell,
    DataTable,
    DataTableRow,
    ListCard,
    NameCell,
} from '@/components/data-table';
import { EmptyState } from '@/components/empty-state';
import { FieldRow } from '@/components/field-row';
import { Page, PageHeader } from '@/components/page';
import { ListSearch, Pagination } from '@/components/pagination';
import { SectionCard } from '@/components/section-card';
import { SectionNav } from '@/components/section-nav';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { day, priced } from '@/pages/modules/shop/amounts';
import { nameOf, statesOf } from '@/pages/modules/shop/order-parts';
import type { OrderRow } from '@/pages/modules/shop/order-parts';
import type { Paginated } from '@/types';

const address = '/admin/shop/orders';

const states = [
    ['send', 'To send'],
    ['sent', 'Sent'],
    ['problem', 'With a problem'],
    ['all', 'All'],
    ['test', 'Tests'],
] as const;

type Row = OrderRow & {
    name: string | null;
    url: string;
    has_failed_mail: boolean;
};

/** What is wrong, then what waits for a person, then the rest. */
const byUrgency = (order: Row) => [
    ...(order.problem ? [['error', 'Problem'] as const] : []),
    ...(order.has_failed_mail ? [['error', 'Mail failed'] as const] : []),
    ...statesOf(order).sort(
        ([one], [other]) => Number(other === 'waits') - Number(one === 'waits'),
    ),
];

export default function Orders({
    orders,
    state,
    counts,
    mayExport,
}: {
    orders: Paginated<Row>;
    state: (typeof states)[number][0];
    /** By state. */
    counts: Record<string, number>;
    mayExport: boolean;
}) {
    return (
        <>
            <Head title="Orders" />

            <Page>
                <PageHeader
                    title="Orders"
                    description="Use the names and the addresses only to send the order."
                />

                <div className="space-y-4">
                    <ListCard
                        label="Orders"
                        views={
                            <SectionNav
                                label="Views of the orders"
                                value={state}
                                items={states
                                    .filter(
                                        ([id]) =>
                                            id !== 'test' ||
                                            counts[id] > 0 ||
                                            state === id,
                                    )
                                    .map(([id, title]) => ({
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
                                list={orders}
                                label="Number or whole email"
                                filters={{ state }}
                            />
                        }
                    >
                        {orders.data.length > 0 ? (
                            <DataTable
                                className="min-w-160"
                                columns={[
                                    { title: 'Order', width: '38%' },
                                    { title: 'Ordered', width: '20%' },
                                    {
                                        title: 'Total',
                                        width: '15%',
                                        numeric: true,
                                    },
                                    { title: 'State' },
                                ]}
                            >
                                {orders.data.map((order) => {
                                    const [[shape, text], ...others] =
                                        byUrgency(order);

                                    return (
                                        <DataTableRow key={order.id}>
                                            <NameCell
                                                title={
                                                    <Link href={order.url}>
                                                        {nameOf(order)}
                                                    </Link>
                                                }
                                                meta={[
                                                    order.name,
                                                    order.country,
                                                    ...others.map(([, text]) =>
                                                        text.toLowerCase(),
                                                    ),
                                                ]
                                                    .filter(Boolean)
                                                    .join(', ')}
                                            />
                                            <DataCell quiet>
                                                {day(order.placed_at)}
                                            </DataCell>
                                            <DataCell numeric>
                                                {priced(
                                                    order.total,
                                                    order.currency,
                                                )}
                                            </DataCell>
                                            <DataCell>
                                                <StatusBadge
                                                    state={shape}
                                                    // In its own view it is no exception.
                                                    quiet={
                                                        state === 'send' &&
                                                        text === 'To send'
                                                    }
                                                >
                                                    {text}
                                                </StatusBadge>
                                            </DataCell>
                                        </DataTableRow>
                                    );
                                })}
                            </DataTable>
                        ) : orders.search ? (
                            <EmptyState
                                icon={SearchX}
                                title={`No order matches “${orders.search}”`}
                                action={
                                    <Button variant="outline" asChild>
                                        <Link href={address} data={{ state }}>
                                            Clear search
                                        </Link>
                                    </Button>
                                }
                            />
                        ) : (
                            <EmptyState
                                icon={Package}
                                title={
                                    state === 'send'
                                        ? 'Nothing to send'
                                        : 'No orders here'
                                }
                            />
                        )}
                    </ListCard>

                    <Pagination list={orders} label="Orders" />
                </div>

                {mayExport && (
                    <SectionCard
                        icon={FileSpreadsheet}
                        title="File for the books"
                        description="A row for each order and VAT rate, by the day it was paid, without names. Refunds have a minus sign. It is not an invoice or a tax declaration."
                    >
                        <form
                            action={`${address}/export`}
                            className="flex flex-wrap items-end gap-4"
                        >
                            {(['from', 'to'] as const).map((name) => (
                                <FieldRow
                                    key={name}
                                    id={name}
                                    label={
                                        name === 'from'
                                            ? 'First day'
                                            : 'Last day'
                                    }
                                    required
                                >
                                    {(control) => (
                                        <Input
                                            {...control}
                                            type="date"
                                            name={name}
                                            required
                                        />
                                    )}
                                </FieldRow>
                            ))}
                            <Button variant="outline">Download CSV</Button>
                        </form>
                    </SectionCard>
                )}
            </Page>
        </>
    );
}

Orders.layout = {
    breadcrumbs: [{ title: 'Orders', href: address }],
};
