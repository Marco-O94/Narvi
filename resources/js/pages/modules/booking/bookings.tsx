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
import { t, tn } from '@/lib/t';
import {
    Choice,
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

const views = () =>
    [
        ['next', t('To come')],
        ['requests', t('Requests')],
        ['today', t('Today')],
        ['problem', t('With a problem')],
        ['back', t('To give back')],
        ['all', t('All', {}, 'booking')],
        ['test', t('Tests')],
    ] as const;

type Filters = Partial<
    Record<'offer' | 'resource' | 'from' | 'until' | 'status', string>
>;

export type BookingsProps = {
    bookings: Paginated<BookingRow & { gives_back: boolean }>;
    state: ReturnType<typeof views>[number][0];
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
            {t('New booking')}
        </Link>
    );

    return (
        <>
            <Head title={t('Bookings')} />

            <Page>
                <PageHeader
                    title={t('Bookings')}
                    actions={<Button asChild>{add}</Button>}
                />

                <div className="space-y-4">
                    <ListCard
                        label={t('Bookings')}
                        views={
                            <SectionNav
                                label={t('Views of the bookings')}
                                value={state}
                                items={views()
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
                                label={t('Number or whole email')}
                                filters={{ state }}
                            />
                        }
                    >
                        {(counts.all > 0 || isFiltered) &&
                            bookings.search === '' && (
                                <div
                                    role="group"
                                    aria-label={t('Filters')}
                                    className="flex flex-wrap items-start gap-x-5 gap-y-4 border-b px-4 py-3 *:w-full sm:*:w-48"
                                >
                                    {(offers.length > 1 || filters.offer) && (
                                        <Choice
                                            id="offer"
                                            label={t('Offer')}
                                            none={t('All', {}, 'booking')}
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
                                            label={t('Resource')}
                                            none={t('All', {}, 'booking')}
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
                                            label={t('State')}
                                            none={t('All', {}, 'states')}
                                            value={filters.status ?? ''}
                                            options={[
                                                [
                                                    'requested',
                                                    t('Waits for your answer'),
                                                ],
                                                [
                                                    'pending',
                                                    t('Waits for the payment'),
                                                ],
                                                [
                                                    'confirmed',
                                                    t(
                                                        'Confirmed',
                                                        {},
                                                        'booking',
                                                    ),
                                                ],
                                                [
                                                    'completed',
                                                    t(
                                                        'Completed',
                                                        {},
                                                        'booking',
                                                    ),
                                                ],
                                                [
                                                    'cancelled',
                                                    t(
                                                        'Cancelled',
                                                        {},
                                                        'booking',
                                                    ),
                                                ],
                                                [
                                                    'refused',
                                                    t('Refused', {}, 'booking'),
                                                ],
                                                [
                                                    'expired',
                                                    t(
                                                        'Not paid or answered in time',
                                                    ),
                                                ],
                                            ]}
                                            onChange={(status) =>
                                                filter({ status })
                                            }
                                        />
                                    )}
                                    <DateFilter
                                        id="from"
                                        label={t('From', {}, 'date')}
                                        value={filters.from ?? ''}
                                        onChange={(from) => filter({ from })}
                                    />
                                    <DateFilter
                                        id="until"
                                        label={t('Until', {}, 'date')}
                                        value={filters.until ?? ''}
                                        onChange={(until) => filter({ until })}
                                    />
                                </div>
                            )}
                        {bookings.data.length > 0 ? (
                            <DataTable
                                className="min-w-200"
                                columns={[
                                    { title: t('Booking'), width: '22%' },
                                    { title: t('When'), width: '27%' },
                                    { title: t('What'), width: '21%' },
                                    { title: t('Total'), numeric: true },
                                    { title: t('State'), width: '16%' },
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
                                                        {tn(
                                                            ':count night|:count nights',
                                                            booking.units,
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
                                                    {moneys()[booking.money]}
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
                                        ? t('No booking matches “:search”', {
                                              search: bookings.search,
                                          })
                                        : t('No booking matches these filters')
                                }
                                action={
                                    <Button variant="outline" asChild>
                                        <Link href={address} data={{ state }}>
                                            {t('Clear')}
                                        </Link>
                                    </Button>
                                }
                            />
                        ) : (
                            <EmptyState
                                icon={CalendarCheck}
                                title={
                                    {
                                        next: t('Nobody is expected'),
                                        requests: t(
                                            'Nobody waits for an answer',
                                        ),
                                        today: t('Nobody comes today'),
                                        back: t('Nothing to give back'),
                                        problem: t('No problems'),
                                        all: t('No bookings yet'),
                                        test: t('No tests'),
                                    }[state]
                                }
                            >
                                {state === 'back' &&
                                    t(
                                        'When a paid booking is cancelled, it waits here until an administrator gives the money back.',
                                    )}
                            </EmptyState>
                        )}
                    </ListCard>

                    <Pagination list={bookings} label={t('Bookings')} />
                </div>

                {mayExport && (
                    <>
                        <SectionCard
                            icon={FileSpreadsheet}
                            title={t('File for the books')}
                            description={t(
                                'Each amount that came in or went back, by day, without names. It is no invoice and no declaration.',
                            )}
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
                                                ? t('First day')
                                                : t('Last day')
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
                                <Button variant="outline">
                                    {t('Download CSV')}
                                </Button>
                            </form>
                        </SectionCard>
                        <SectionCard
                            icon={ClipboardList}
                            title={t('List of who comes')}
                            description={t(
                                'All the bookings to come, with names, emails and telephone numbers. Delete the file when you no longer need it.',
                            )}
                            action={
                                <Button variant="outline" asChild>
                                    <a href={`${address}/list`} download>
                                        {t('Download list')}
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

Bookings.layout = () => ({
    breadcrumbs: [{ title: t('Bookings'), href: address }],
});
