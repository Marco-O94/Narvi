import { Head, Link, router } from '@inertiajs/react';
import {
    CalendarCheck,
    ClipboardList,
    FileSpreadsheet,
    Plus,
    SearchX,
} from 'lucide-react';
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
import { priced } from '@/lib/amounts';
import {
    Choice,
    count,
    Line,
    moneys,
    nameOf,
    partyOf,
    statesOf,
    whenOf,
    isDate,
    useTyped,
} from '@/pages/modules/booking/parts';
import type { BookingRow } from '@/pages/modules/booking/parts';
import type { Paginated } from '@/types';

const address = '/admin/booking/bookings';

const views = [
    ['next', 'To come'],
    ['requests', 'Requests'],
    ['today', 'Today'],
    ['problem', 'With a problem'],
    ['back', 'To give back'],
    ['all', 'All'],
    ['test', 'Tests'],
] as const;

type Filters = Partial<
    Record<'offer' | 'resource' | 'from' | 'until' | 'status', string>
>;

export type BookingsProps = {
    bookings: Paginated<BookingRow & { gives_back: boolean }>;
    state: (typeof views)[number][0];
    filters: Filters;
    /** By view. */
    counts: Record<string, number>;
    /** How many wait for an answer. */
    requests: number;
    offers: { id: number; title: string }[];
    resources: { id: number; name: string }[];
    mayExport: boolean;
};

export default function Bookings({
    bookings,
    state,
    filters,
    counts: others,
    requests,
    offers,
    resources,
    mayExport,
}: BookingsProps) {
    const counts: Record<string, number> = { ...others, requests };
    const isFiltered = Object.keys(filters).length > 0;
    const go = (query: Record<string, string>) =>
        router.get(address, query, {
            preserveScroll: true,
            preserveState: true,
        });
    const filter = (changed: Filters) =>
        go({
            state,
            ...Object.fromEntries(
                Object.entries({ ...filters, ...changed }).filter(
                    ([, value]) => value !== '',
                ),
            ),
        });
    const add = (
        <Link href={`${address}/create`}>
            <Plus aria-hidden="true" />
            New booking
        </Link>
    );

    return (
        <>
            <Head title="Bookings" />

            <Page>
                <PageHeader
                    title="Bookings"
                    actions={<Button asChild>{add}</Button>}
                />

                <div className="space-y-4">
                    <ListCard
                        label="Bookings"
                        views={
                            <SectionNav
                                label="Views of the bookings"
                                value={state}
                                items={views
                                    .filter(
                                        ([id]) =>
                                            ![
                                                'requests',
                                                'problem',
                                                'back',
                                                'test',
                                            ].includes(id) ||
                                            counts[id] > 0 ||
                                            state === id,
                                    )
                                    .map(([id, title]) => ({
                                        id,
                                        title,
                                        count: counts[id],
                                    }))}
                                onSelect={(state) => {
                                    // Only All asks for one.
                                    const { status: _, ...kept } = filters;
                                    go({ ...kept, state });
                                }}
                            />
                        }
                        search={
                            <ListSearch
                                list={bookings}
                                label="Number or whole email"
                                filters={{ state }}
                            />
                        }
                    >
                        {(counts.all > 0 || isFiltered) &&
                            bookings.search === '' && (
                                <div
                                    role="group"
                                    aria-label="Filters"
                                    className="flex flex-wrap items-start gap-x-5 gap-y-4 border-b px-4 py-3 *:w-full sm:*:w-48"
                                >
                                    {(offers.length > 1 || filters.offer) && (
                                        <Choice
                                            id="offer"
                                            label="Offer"
                                            none="All"
                                            value={filters.offer ?? ''}
                                            options={offers.map(
                                                ({ id, title }) => [
                                                    String(id),
                                                    title,
                                                ],
                                            )}
                                            onChange={(offer) =>
                                                filter({ offer })
                                            }
                                        />
                                    )}
                                    {(resources.length > 1 ||
                                        filters.resource) && (
                                        <Choice
                                            id="resource"
                                            label="Resource"
                                            none="All"
                                            value={filters.resource ?? ''}
                                            options={resources.map(
                                                ({ id, name }) => [
                                                    String(id),
                                                    name,
                                                ],
                                            )}
                                            onChange={(resource) =>
                                                filter({ resource })
                                            }
                                        />
                                    )}
                                    {(state === 'all' || filters.status) && (
                                        <Choice
                                            id="status"
                                            label="State"
                                            none="All"
                                            value={filters.status ?? ''}
                                            options={[
                                                [
                                                    'requested',
                                                    'Waits for your answer',
                                                ],
                                                [
                                                    'pending',
                                                    'Waits for the payment',
                                                ],
                                                ['confirmed', 'Confirmed'],
                                                ['completed', 'Completed'],
                                                ['cancelled', 'Cancelled'],
                                                ['refused', 'Refused'],
                                                [
                                                    'expired',
                                                    'Not paid or answered in time',
                                                ],
                                            ]}
                                            onChange={(status) =>
                                                filter({ status })
                                            }
                                        />
                                    )}
                                    <DateFilter
                                        id="from"
                                        label="From"
                                        value={filters.from ?? ''}
                                        onChange={(from) => filter({ from })}
                                    />
                                    <DateFilter
                                        id="until"
                                        label="Until"
                                        value={filters.until ?? ''}
                                        onChange={(until) => filter({ until })}
                                    />
                                </div>
                            )}
                        {bookings.data.length > 0 ? (
                            <DataTable
                                className="min-w-200"
                                columns={[
                                    { title: 'Booking', width: '22%' },
                                    { title: 'When', width: '27%' },
                                    { title: 'What', width: '21%' },
                                    { title: 'Total', numeric: true },
                                    { title: 'State', width: '16%' },
                                ]}
                            >
                                {bookings.data.map((booking) => {
                                    const [[shape, text], ...others] =
                                        statesOf(booking);

                                    return (
                                        <DataTableRow key={booking.id}>
                                            <NameCell
                                                title={
                                                    <Link href={booking.url}>
                                                        {booking.name ??
                                                            nameOf(booking)}
                                                    </Link>
                                                }
                                                meta={[
                                                    booking.name &&
                                                        nameOf(booking),
                                                    partyOf(booking),
                                                    ...others.map(([, text]) =>
                                                        text.toLowerCase(),
                                                    ),
                                                ]
                                                    .filter(Boolean)
                                                    .join(', ')}
                                            />
                                            <DataCell className="tabular-nums">
                                                {whenOf(booking)}
                                                {booking.unit === 'night' && (
                                                    <span className="block text-xs/4 text-muted-foreground">
                                                        {count(
                                                            booking.units,
                                                            'night',
                                                        )}
                                                    </span>
                                                )}
                                            </DataCell>
                                            <DataCell>
                                                {booking.title}
                                                <span className="block text-xs/4 text-muted-foreground">
                                                    {booking.resources.join(
                                                        ', ',
                                                    )}
                                                </span>
                                            </DataCell>
                                            <DataCell numeric>
                                                {priced(
                                                    booking.total,
                                                    booking.currency,
                                                )}
                                                <span className="block text-xs/4 text-muted-foreground">
                                                    {moneys[booking.money]}
                                                </span>
                                            </DataCell>
                                            <DataCell>
                                                <StatusBadge state={shape}>
                                                    {text}
                                                </StatusBadge>
                                            </DataCell>
                                        </DataTableRow>
                                    );
                                })}
                            </DataTable>
                        ) : bookings.search || isFiltered ? (
                            <EmptyState
                                icon={SearchX}
                                title={
                                    bookings.search
                                        ? `No booking matches “${bookings.search}”`
                                        : 'No booking matches these filters'
                                }
                                action={
                                    <Button variant="outline" asChild>
                                        <Link href={address} data={{ state }}>
                                            Clear
                                        </Link>
                                    </Button>
                                }
                            />
                        ) : (
                            <EmptyState
                                icon={CalendarCheck}
                                title={
                                    {
                                        next: 'Nobody is expected',
                                        requests: 'Nobody waits for an answer',
                                        today: 'Nobody comes today',
                                        back: 'Nothing to give back',
                                        problem: 'No problems',
                                        all: 'No bookings yet',
                                        test: 'No tests',
                                    }[state]
                                }
                                action={
                                    ['next', 'all'].includes(state) && (
                                        <Button variant="outline" asChild>
                                            {add}
                                        </Button>
                                    )
                                }
                            >
                                {state === 'back' &&
                                    'When a paid booking is cancelled, it waits here until an administrator gives the money back.'}
                            </EmptyState>
                        )}
                    </ListCard>

                    <Pagination list={bookings} label="Bookings" />
                </div>

                {mayExport && (
                    <>
                        <SectionCard
                            icon={FileSpreadsheet}
                            title="File for the books"
                            description="Each amount that came in or went back, by day, without names. It is no invoice and no declaration."
                        >
                            <form
                                action={`${address}/export`}
                                className="flex flex-wrap items-end gap-4"
                            >
                                {(['from', 'to'] as const).map((name) => (
                                    <FieldRow
                                        key={name}
                                        id={`export-${name}`}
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
                        <SectionCard
                            icon={ClipboardList}
                            title="List of who comes"
                            description="All the bookings to come, with names, emails and telephone numbers. Delete the file when you no longer need it."
                            action={
                                <Button variant="outline" asChild>
                                    <a href={`${address}/list`} download>
                                        Download list
                                    </a>
                                </Button>
                            }
                        />
                    </>
                )}
            </Page>
        </>
    );
}

function DateFilter({
    value,
    onChange,
    ...field
}: {
    id: string;
    label: string;
    value: string;
    onChange: (date: string) => void;
}) {
    const [typed, setTyped] = useTyped(value);

    return (
        <Line
            {...field}
            type="date"
            value={typed}
            onChange={(date) => {
                setTyped(date);

                if (date !== value && (date === '' || isDate(date))) {
                    onChange(date);
                }
            }}
        />
    );
}

Bookings.layout = {
    breadcrumbs: [{ title: 'Bookings', href: address }],
};
