import { Head, Link, router } from '@inertiajs/react';
import { Package, SearchX } from 'lucide-react';
import { DataList, DataRow } from '@/components/data-list';
import { EmptyState } from '@/components/empty-state';
import { FieldRow } from '@/components/field-row';
import { Page, PageHeader } from '@/components/page';
import { ListSearch, Pagination } from '@/components/pagination';
import { SectionCard } from '@/components/section-card';
import { StatusBadge } from '@/components/status-badge';
import { Toolbar } from '@/components/toolbar';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { priced } from '@/pages/modules/shop/amounts';
import { day, nameOf, State } from '@/pages/modules/shop/order-parts';
import type { OrderRow } from '@/pages/modules/shop/order-parts';
import type { Paginated } from '@/types';

const address = '/admin/shop/orders';
const states = {
    send: 'To send',
    sent: 'Sent',
    problem: 'With a problem',
    all: 'All',
    test: 'Tests',
};

export default function Orders({
    orders,
    state,
    mayExport,
}: {
    orders: Paginated<
        OrderRow & {
            name: string | null;
            url: string;
            has_failed_mail: boolean;
        }
    >;
    state: keyof typeof states;
    mayExport: boolean;
}) {
    return (
        <>
            <Head title="Orders" />

            <Page>
                <PageHeader
                    title="Orders"
                    description="What visitors bought. The names and the addresses are here only to send it."
                />

                <div className="space-y-4">
                    <Toolbar>
                        <div className="flex min-w-0 flex-1 max-sm:basis-full">
                            <ListSearch
                                list={orders}
                                label="Search by number or whole email"
                                filters={{ state }}
                            />
                        </div>
                        <Select
                            value={state}
                            onValueChange={(state) =>
                                router.get(
                                    address,
                                    { state },
                                    { preserveScroll: true },
                                )
                            }
                        >
                            <SelectTrigger
                                aria-label="Show"
                                className="max-sm:flex-1"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {Object.entries(states).map(([name, text]) => (
                                    <SelectItem key={name} value={name}>
                                        {text}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </Toolbar>

                    {orders.data.length > 0 ? (
                        <DataList>
                            {orders.data.map((order) => (
                                <DataRow
                                    key={order.id}
                                    title={
                                        <Link href={order.url}>
                                            {[nameOf(order), order.name]
                                                .filter(Boolean)
                                                .join(', ')}
                                        </Link>
                                    }
                                    meta={[
                                        day(order.placed_at),
                                        order.country,
                                        priced(order.total, order.currency),
                                    ].join(', ')}
                                    actions={
                                        <>
                                            {order.problem && (
                                                <StatusBadge tone="danger">
                                                    Problem
                                                </StatusBadge>
                                            )}
                                            {order.has_failed_mail && (
                                                <StatusBadge tone="danger">
                                                    Mail failed
                                                </StatusBadge>
                                            )}
                                            <State order={order} />
                                        </>
                                    }
                                />
                            ))}
                        </DataList>
                    ) : orders.search ? (
                        <EmptyState
                            icon={SearchX}
                            title="No order matches the search"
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

                    <Pagination list={orders} label="Orders" />
                </div>

                {mayExport && (
                    <SectionCard
                        title="File for the books"
                        description="A row for each order and each rate of VAT, by the day it was paid, and one with minus signs for each refund. It names nobody. It is no invoice and no declaration."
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
