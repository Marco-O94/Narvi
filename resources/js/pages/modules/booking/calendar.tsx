import { Head, Link, router } from '@inertiajs/react';
import {
    CalendarSync,
    ChevronLeft,
    ChevronRight,
    DoorOpen,
    Hourglass,
    OctagonAlert,
    Plus,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { ListCard } from '@/components/data-table';
import { EmptyState } from '@/components/empty-state';
import { Page, PageHeader } from '@/components/page';
import { SectionNav } from '@/components/section-nav';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { language, t, tn } from '@/lib/t';
import { cn } from '@/lib/utils';
import {
    dayName,
    dayText,
    isDate,
    nameOf,
    partyOf,
    StateOf,
    useTyped,
    whenOf,
} from '@/pages/modules/booking/parts';
import type { BookingRow } from '@/pages/modules/booking/parts';

export type Shown = BookingRow & {
    /** Seconds, as everything below that is a moment. */
    from: number;
    until: number;
    /** With the time to make them ready. */
    places: { resource: number; units: number; from: number; until: number }[];
};

/** Busy in the calendar of another place, such as a portal. */
export type Elsewhere = {
    id: string;
    elsewhere: true;
    /** Of that calendar. */
    name: string;
    /** "night" for what is drawn in days. */
    unit: 'night' | 'slot';
    first_date: string;
    /** The first one that is free again. */
    last_date: string;
    starts: string;
    ends: string;
    from: number;
    until: number;
    places: Shown['places'];
    url: string;
};

type Item = Shown | Elsewhere;

const isElsewhere = (item: Item): item is Elsewhere => 'elsewhere' in item;

type Resource = {
    id: number;
    name: string;
    capacity: number;
    is_active: boolean;
    /** The days on which it is closed all day. */
    closed: string[];
};

export type CalendarProps = {
    view: 'month' | 'week' | 'day';
    date: string;
    today: string;
    /** The dates that show the period before and after. */
    before: string;
    after: string;
    dates: string[];
    resources: Resource[];
    bookings: Shown[];
    elsewhere: Elsewhere[];
    /** The full hours of a day. The last one is the end. */
    hours: { at: number; label: string; date: string }[];
    hasOffers: boolean;
};

const address = '/admin/booking/calendar';

const at = (view: string, date: string) =>
    `${address}?${new URLSearchParams({ view, date })}`;

const create = (preset: Record<string, string>) =>
    `/admin/booking/bookings/create?${new URLSearchParams(preset)}`;

const views = () => [
    { id: 'month', title: t('Month') },
    { id: 'week', title: t('Week') },
    { id: 'day', title: t('Day') },
];

/** Closed is drawn in stripes, so that it is seen without colour. */
const striped =
    'bg-[repeating-linear-gradient(135deg,transparent_0_5px,var(--border)_5px_6px)]';

const chip = (booking: Item) =>
    cn(
        'block overflow-hidden rounded-md border px-1.5 py-1 text-xs/4 text-foreground outline-none hover:border-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50',
        isElsewhere(booking)
            ? 'border-border bg-card text-muted-foreground'
            : booking.problem
              ? 'border-danger bg-danger-soft'
              : ['requested', 'pending'].includes(booking.status)
                ? 'border-dashed border-input bg-card'
                : 'border-input bg-muted',
    );

/** All of it, for whoever cannot see where it stands. */
const said = (booking: Item) =>
    (isElsewhere(booking)
        ? [t('Busy in :name', { name: booking.name }), elsewhereWhen(booking)]
        : [
              booking.name ?? nameOf(booking),
              whenOf(booking),
              partyOf(booking),
              booking.title,
              booking.status === 'requested' && t('waits for your answer'),
              booking.status === 'pending' && t('waits for the payment'),
              booking.problem && t('with a problem'),
              booking.is_test && t('a test'),
          ]
    )
        .filter(Boolean)
        .join(', ');

const elsewhereWhen = (item: Elsewhere) =>
    item.unit === 'night'
        ? t(':day, :time, until free again on :last', {
              day: dayText(item.first_date),
              time: item.starts,
              last: dayText(item.last_date),
          })
        : t(':day, :from to :until', {
              day: dayText(item.first_date),
              from: item.starts,
              until: item.ends,
          });

const hasProblem = (item: Item) => !isElsewhere(item) && !!item.problem;

/** "2 bookings and 1 from another calendar". */
const counted = (items: Item[]) => {
    const others = items.filter(isElsewhere).length;
    const own = items.length - others;

    const theirs = t(':count from another calendar', { count: others });

    if (own === 0) {
        return theirs;
    }

    const ours = tn(':count booking|:count bookings', own);

    return others > 0 ? t(':ours and :theirs', { ours, theirs }) : ours;
};

const Label = ({ booking }: { booking: Item }) =>
    isElsewhere(booking) ? (
        <span className="flex items-center gap-1">
            <CalendarSync aria-hidden="true" className="size-3 shrink-0" />
            <span className="truncate font-medium">{booking.name}</span>
        </span>
    ) : (
        <span className="flex items-center gap-1">
            {booking.problem ? (
                <OctagonAlert
                    aria-hidden="true"
                    className="size-3 shrink-0 text-danger"
                />
            ) : (
                ['requested', 'pending'].includes(booking.status) && (
                    <Hourglass aria-hidden="true" className="size-3 shrink-0" />
                )
            )}
            <span className="truncate font-medium">
                {booking.is_test
                    ? t('Test')
                    : (booking.name ?? nameOf(booking))}
            </span>
            <span className="shrink-0 tabular-nums">{booking.people}</span>
        </span>
    );

/** It opens when somebody asks for it, and not while a date is typed. */
function GoTo({ view, date }: Pick<CalendarProps, 'view' | 'date'>) {
    const [typed, setTyped] = useTyped(date);

    return (
        <form
            className="flex w-full gap-2"
            onSubmit={(event) => {
                event.preventDefault();

                if (isDate(typed) && typed !== date) {
                    router.get(
                        at(view, typed),
                        {},
                        { preserveScroll: true, preserveState: true },
                    );
                }
            }}
        >
            <Input
                type="date"
                aria-label={t('Go to the day')}
                className="min-w-0 flex-1"
                value={typed}
                onChange={({ target }) => setTyped(target.value)}
            />
            <Button variant="outline">{t('Go')}</Button>
        </form>
    );
}

/** "Sat, Jun 19, today". */
const dayOr = (date: string, today: string) =>
    date === today ? t(':day, today', { day: dayText(date) }) : dayText(date);

/** The first day of the period on which it is there. */
const firstOf = (booking: Item, dates: string[]) =>
    booking.first_date < dates[0] ? dates[0] : booking.first_date;

export default function Calendar(props: CalendarProps) {
    const { view, date, today, before, after, dates, resources } = props;
    const title =
        view === 'day'
            ? dayName(date)
            : view === 'week'
              ? t(':from to :until', {
                    from: dayText(dates[0]),
                    until: dayText(dates.at(-1)!),
                })
              : new Date(`${dates[0]}T00:00:00Z`).toLocaleDateString(
                    language(),
                    {
                        month: 'long',
                        year: 'numeric',
                        timeZone: 'UTC',
                    },
                );

    return (
        <>
            <Head title={t('Calendar')} />

            <Page>
                <PageHeader
                    title={t('Calendar')}
                    actions={
                        props.hasOffers && (
                            <Button asChild>
                                <Link href={create({ date })}>
                                    {t('New booking')}
                                </Link>
                            </Button>
                        )
                    }
                />

                <ListCard
                    label={t('Calendar')}
                    views={
                        <SectionNav
                            label={t('Length of the calendar')}
                            value={view}
                            items={views().map((item) => ({
                                ...item,
                                href: at(item.id, date),
                            }))}
                        />
                    }
                    search={
                        resources.length > 0 && <GoTo view={view} date={date} />
                    }
                >
                    {resources.length === 0 ? (
                        <EmptyState
                            icon={DoorOpen}
                            title={t('Nothing to show yet')}
                            action={
                                <Button variant="outline" asChild>
                                    <Link href="/admin/booking/resources/create">
                                        <Plus aria-hidden="true" />
                                        {t('Add resource')}
                                    </Link>
                                </Button>
                            }
                        >
                            {t(
                                'The calendar has a row for each room, table or person that can be booked.',
                            )}
                        </EmptyState>
                    ) : (
                        <>
                            <div className="flex flex-wrap items-center gap-2 border-b px-4 py-2">
                                <Button variant="outline" size="icon" asChild>
                                    <Link
                                        href={at(view, before)}
                                        aria-label={t('Before')}
                                        preserveScroll
                                    >
                                        <ChevronLeft />
                                    </Link>
                                </Button>
                                <Button variant="outline" size="icon" asChild>
                                    <Link
                                        href={at(view, after)}
                                        aria-label={t('After')}
                                        preserveScroll
                                    >
                                        <ChevronRight />
                                    </Link>
                                </Button>
                                <Button variant="outline" asChild>
                                    <Link href={at(view, today)} preserveScroll>
                                        {t('Today')}
                                    </Link>
                                </Button>
                                <h2 className="ml-2 text-base/6 font-semibold">
                                    {title}
                                </h2>
                            </div>
                            <div className="max-md:hidden">
                                {view === 'day' ? (
                                    <Hours {...props} />
                                ) : (
                                    <Days {...props} />
                                )}
                            </div>
                            <ByDay {...props} />
                            <ul className="flex flex-wrap items-center gap-x-5 gap-y-2 border-t px-4 py-3 text-xs/5 text-muted-foreground max-md:hidden">
                                <li className="flex items-center gap-1.5">
                                    <OctagonAlert
                                        aria-hidden="true"
                                        className="size-3 text-danger"
                                    />
                                    {t('Problem')}
                                </li>
                                <li className="flex items-center gap-1.5">
                                    <CalendarSync
                                        aria-hidden="true"
                                        className="size-3"
                                    />
                                    {t('Another calendar')}
                                </li>
                                <li className="flex items-center gap-1.5">
                                    <span
                                        aria-hidden="true"
                                        className="flex size-5 items-center justify-center rounded-sm border border-dashed border-input text-foreground"
                                    >
                                        <Hourglass className="size-3" />
                                    </span>
                                    {t('Waiting for payment or answer')}
                                </li>
                                <li className="flex items-center gap-1.5">
                                    <span
                                        aria-hidden="true"
                                        className={cn(
                                            'size-5 rounded-sm border',
                                            striped,
                                        )}
                                    />
                                    {t('Closed')}
                                </li>
                                {props.hasOffers && (
                                    <li>
                                        {t('Click a free cell to book it.')}
                                    </li>
                                )}
                            </ul>
                        </>
                    )}
                </ListCard>
            </Page>
        </>
    );
}

const rowHead =
    'sticky left-0 z-10 w-40 min-w-40 border-r bg-card px-4 py-2 text-left align-top text-sm/5 font-medium';

const RowHead = ({ resource }: { resource: Resource }) => (
    <>
        <Link
            href={`/admin/booking/resources/${resource.id}`}
            className="rounded-sm underline-offset-4 outline-none hover:underline focus-visible:ring-[3px] focus-visible:ring-ring/50"
        >
            {resource.name}
        </Link>
        {(resource.capacity > 1 || !resource.is_active) && (
            <span className="block text-xs/4 font-normal text-muted-foreground">
                {resource.is_active
                    ? tn(':count place|:count places', resource.capacity)
                    : t('Off', {}, 'resource')}
            </span>
        )}
    </>
);

/** A click on what is free. The keyboard has the button above, and not hundreds of stops. */
const Free = ({
    preset,
    label,
}: {
    preset: Record<string, string>;
    label: string;
}) => (
    <Link
        href={create(preset)}
        tabIndex={-1}
        aria-label={t('Book :what', { what: label })}
        className="group flex h-full min-h-8 w-full items-center justify-center text-muted-foreground hover:bg-muted"
    >
        <Plus
            aria-hidden="true"
            className="size-3.5 opacity-0 group-hover:opacity-100"
        />
    </Link>
);

function Days({
    view,
    today,
    dates,
    resources,
    bookings,
    elsewhere,
    hasOffers,
}: CalendarProps) {
    const isMonth = view === 'month';
    /** The night of the last day is not theirs. What is not by the night stands on the day on which it begins. */
    const isOn = (booking: Item, date: string) =>
        booking.unit === 'night'
            ? booking.first_date <= date && date < booking.last_date
            : firstOf(booking, dates) === date;

    return (
        <div className="overflow-x-auto">
            <table
                className={cn(
                    'w-full table-fixed border-separate border-spacing-0 text-sm/5',
                    isMonth ? 'min-w-[68rem]' : 'min-w-[56rem]',
                )}
            >
                <thead>
                    <tr>
                        <th
                            scope="col"
                            className="sticky left-0 z-10 w-40 border-r border-b bg-muted px-4 py-2 text-left text-xs/4 font-medium text-muted-foreground"
                        >
                            {t('Resource')}
                        </th>
                        {dates.map((date) => (
                            <th
                                key={date}
                                scope="col"
                                aria-current={
                                    date === today ? 'date' : undefined
                                }
                                className="border-b bg-muted p-0 text-center text-xs/4 font-medium text-muted-foreground aria-[current]:font-semibold aria-[current]:text-foreground"
                            >
                                <Link
                                    href={at('day', date)}
                                    aria-label={dayName(date)}
                                    className="block px-0.5 py-2 outline-none hover:underline focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:ring-inset"
                                >
                                    {isMonth ? (
                                        <>
                                            <span className="block">
                                                {dayText(date).slice(0, 2)}
                                            </span>
                                            <span
                                                className={cn(
                                                    'mx-auto mt-0.5 block size-5 rounded-full leading-5 tabular-nums',
                                                    date === today &&
                                                        'bg-primary text-primary-foreground',
                                                )}
                                            >
                                                {Number(date.slice(8))}
                                            </span>
                                        </>
                                    ) : (
                                        dayOr(date, today)
                                    )}
                                </Link>
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {resources.map((resource) => {
                        const own = [...bookings, ...elsewhere].filter(
                            ({ places }) =>
                                places.some(
                                    (place) => place.resource === resource.id,
                                ),
                        );
                        const on = dates.map((date) =>
                            own.filter((booking) => isOn(booking, date)),
                        );
                        const cells: ReactNode[] = [];

                        for (let index = 0; index < dates.length; index++) {
                            const date = dates[index];
                            const here = on[index];
                            const isClosed = resource.closed.includes(date);
                            const cell = cn(
                                'h-11 border-b border-l p-0.5 align-top',
                                isClosed && striped,
                            );

                            // A stay alone is one bar over all its nights.
                            if (here.length === 1 && here[0].unit === 'night') {
                                const [stay] = here;
                                let nights = 1;

                                while (
                                    on[index + nights]?.length === 1 &&
                                    on[index + nights][0] === stay
                                ) {
                                    nights++;
                                }

                                cells.push(
                                    <td
                                        key={date}
                                        colSpan={nights}
                                        className={cell}
                                    >
                                        <Link
                                            href={stay.url}
                                            title={said(stay)}
                                            aria-label={said(stay)}
                                            className={cn(chip(stay), 'h-10')}
                                        >
                                            <Label booking={stay} />
                                            <span className="block truncate text-muted-foreground">
                                                {isElsewhere(stay)
                                                    ? t('Another calendar')
                                                    : stay.title}
                                            </span>
                                        </Link>
                                    </td>,
                                );
                                index += nights - 1;

                                continue;
                            }

                            cells.push(
                                <td key={date} className={cell}>
                                    {here.length === 0 ? (
                                        isClosed ? (
                                            <span className="sr-only">
                                                {t('Closed')}
                                            </span>
                                        ) : (
                                            hasOffers &&
                                            date >= today && (
                                                <Free
                                                    preset={{
                                                        resource: String(
                                                            resource.id,
                                                        ),
                                                        date,
                                                    }}
                                                    label={`${resource.name}, ${dayText(date)}`}
                                                />
                                            )
                                        )
                                    ) : isMonth ? (
                                        <Link
                                            href={at('day', date)}
                                            aria-label={[
                                                counted(here),
                                                here.some(hasProblem) &&
                                                    t('with a problem'),
                                                resource.name,
                                                dayText(date),
                                            ]
                                                .filter(Boolean)
                                                .join(', ')}
                                            title={here.map(said).join('\n')}
                                            className={cn(
                                                'flex h-10 items-center justify-center gap-1 rounded-md border border-input bg-muted text-xs font-medium tabular-nums outline-none hover:border-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50',
                                                here.some(hasProblem) &&
                                                    'border-danger bg-danger-soft',
                                            )}
                                        >
                                            {here.some(hasProblem) && (
                                                <OctagonAlert
                                                    aria-hidden="true"
                                                    className="size-3 shrink-0 text-danger"
                                                />
                                            )}
                                            {here.length}
                                        </Link>
                                    ) : (
                                        <ul className="space-y-0.5">
                                            {here.slice(0, 4).map((booking) => (
                                                <li key={booking.id}>
                                                    <Link
                                                        href={booking.url}
                                                        title={said(booking)}
                                                        aria-label={said(
                                                            booking,
                                                        )}
                                                        className={chip(
                                                            booking,
                                                        )}
                                                    >
                                                        {booking.unit ===
                                                            'slot' && (
                                                            <span className="block text-muted-foreground tabular-nums">
                                                                {booking.starts}
                                                            </span>
                                                        )}
                                                        <Label
                                                            booking={booking}
                                                        />
                                                    </Link>
                                                </li>
                                            ))}
                                            {here.length > 4 && (
                                                <li>
                                                    <Link
                                                        href={at('day', date)}
                                                        className="block rounded-md px-1.5 py-1 text-xs/4 underline underline-offset-4 outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                                    >
                                                        {t(':count more', {
                                                            count:
                                                                here.length - 4,
                                                        })}
                                                    </Link>
                                                </li>
                                            )}
                                        </ul>
                                    )}
                                </td>,
                            );
                        }

                        return (
                            <tr key={resource.id}>
                                <th
                                    scope="row"
                                    className={cn(rowHead, 'border-b')}
                                >
                                    <RowHead resource={resource} />
                                </th>
                                {cells}
                            </tr>
                        );
                    })}
                </tbody>
            </table>
        </div>
    );
}

const laneHeight = 44;

function Hours({
    date,
    resources,
    bookings,
    elsewhere,
    hours,
    hasOffers,
}: CalendarProps) {
    const [first, last] = [hours[0].at, hours.at(-1)!.at];
    const left = (at: number) =>
        ((Math.min(Math.max(at, first), last) - first) / (last - first)) * 100;
    const cells = hours.slice(0, -1);
    const columns = { gridTemplateColumns: `repeat(${cells.length}, 1fr)` };

    return (
        <div className="overflow-x-auto">
            <div style={{ minWidth: 160 + cells.length * 72 }}>
                <div className="flex border-b bg-muted text-xs/4 font-medium text-muted-foreground">
                    <div className="sticky left-0 z-20 w-40 shrink-0 border-r bg-muted px-4 py-2">
                        {t('Resource')}
                    </div>
                    <div className="grid flex-1 tabular-nums" style={columns}>
                        {cells.map(({ at, label }) => (
                            <div key={at} className="border-l px-1.5 py-2">
                                {label}
                            </div>
                        ))}
                    </div>
                </div>
                {resources.map((resource) => {
                    const isClosed = resource.closed.includes(date);
                    /** Who has it together with somebody else stands below. */
                    const lanes: number[] = [];
                    const own = [...bookings, ...elsewhere].flatMap((booking) =>
                        booking.places
                            .filter(
                                (place) =>
                                    place.resource === resource.id &&
                                    place.from < last &&
                                    place.until > first,
                            )
                            .map((place) => {
                                const free = lanes.findIndex(
                                    (until) => until <= place.from,
                                );
                                const lane = free < 0 ? lanes.length : free;
                                lanes[lane] = place.until;

                                return { booking, place, lane };
                            }),
                    );

                    return (
                        <div
                            key={resource.id}
                            role="group"
                            aria-label={resource.name}
                            className="flex border-b last:border-b-0"
                        >
                            <div className={cn(rowHead, 'shrink-0')}>
                                <RowHead resource={resource} />
                            </div>
                            <div
                                className={cn(
                                    'relative flex-1',
                                    isClosed && striped,
                                )}
                                style={{
                                    minHeight:
                                        Math.max(1, lanes.length) * laneHeight +
                                        8,
                                }}
                            >
                                {isClosed && (
                                    <span className="sr-only">
                                        {t('Closed')}
                                    </span>
                                )}
                                <div
                                    className="absolute inset-0 grid"
                                    style={columns}
                                >
                                    {cells.map(({ at, label, date }) => (
                                        <div key={at} className="border-l">
                                            {hasOffers &&
                                                !isClosed &&
                                                at * 1000 > Date.now() && (
                                                    <Free
                                                        preset={{
                                                            resource: String(
                                                                resource.id,
                                                            ),
                                                            date,
                                                            time: label.slice(
                                                                0,
                                                                5,
                                                            ),
                                                        }}
                                                        label={`${resource.name}, ${label}`}
                                                    />
                                                )}
                                        </div>
                                    ))}
                                </div>
                                {own.map(({ booking, place, lane }) => {
                                    const from = left(place.from);
                                    const top = lane * laneHeight + 4;

                                    return (
                                        <div key={booking.id}>
                                            {/* Made ready before and after. */}
                                            <span
                                                aria-hidden="true"
                                                className="absolute rounded-md bg-border/60"
                                                style={{
                                                    left: `${from}%`,
                                                    width: `${left(place.until) - from}%`,
                                                    top,
                                                    height: laneHeight - 4,
                                                }}
                                            />
                                            <Link
                                                href={booking.url}
                                                title={said(booking)}
                                                aria-label={said(booking)}
                                                className={cn(
                                                    chip(booking),
                                                    'absolute',
                                                )}
                                                style={{
                                                    left: `${left(booking.from)}%`,
                                                    width: `${left(booking.until) - left(booking.from)}%`,
                                                    top,
                                                    height: laneHeight - 4,
                                                }}
                                            >
                                                <Label booking={booking} />
                                                <span className="block truncate text-muted-foreground tabular-nums">
                                                    {isElsewhere(booking)
                                                        ? t('Another calendar')
                                                        : booking.unit ===
                                                            'night'
                                                          ? t('Until :day', {
                                                                day: dayText(
                                                                    booking.last_date,
                                                                ),
                                                            })
                                                          : t(
                                                                ':from to :until',
                                                                {
                                                                    from: booking.starts,
                                                                    until: booking.ends,
                                                                },
                                                            )}
                                                </span>
                                            </Link>
                                        </div>
                                    );
                                })}
                            </div>
                        </div>
                    );
                })}
            </div>
        </div>
    );
}

/** A phone has no room for a table: who comes, day after day. */
function ByDay({
    dates,
    today,
    resources,
    bookings,
    elsewhere,
}: CalendarProps) {
    const days = dates
        .map((date) => ({
            date,
            own: [...bookings, ...elsewhere].filter(
                (booking) => firstOf(booking, dates) === date,
            ),
        }))
        .filter(({ own }) => own.length > 0);

    return (
        <div className="divide-y md:hidden">
            {days.length === 0 && (
                <p className="px-4 py-6 text-sm/6 text-muted-foreground">
                    {t('Nothing is booked.')}
                </p>
            )}
            {days.map(({ date, own }) => (
                <section key={date} aria-label={dayName(date)}>
                    <h3 className="bg-muted px-4 py-2 text-xs/4 font-medium text-muted-foreground">
                        {dayOr(date, today)}
                    </h3>
                    <ul className="divide-y">
                        {own.map((booking) => (
                            <li key={booking.id}>
                                <Link
                                    href={booking.url}
                                    className="grid gap-1 px-4 py-3 text-sm/5 outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:ring-inset"
                                >
                                    {isElsewhere(booking) ? (
                                        <>
                                            <Label booking={booking} />
                                            <span className="tabular-nums">
                                                {elsewhereWhen(booking)}
                                            </span>
                                            <span className="text-xs/4 text-muted-foreground">
                                                {[
                                                    t('Another calendar'),
                                                    resources.find(
                                                        ({ id }) =>
                                                            id ===
                                                            booking.places[0]
                                                                .resource,
                                                    )?.name,
                                                ]
                                                    .filter(Boolean)
                                                    .join(', ')}
                                            </span>
                                        </>
                                    ) : (
                                        <>
                                            <span className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
                                                <span className="font-medium">
                                                    {booking.name ??
                                                        nameOf(booking)}
                                                </span>
                                                <StateOf booking={booking} />
                                            </span>
                                            <span className="tabular-nums">
                                                {whenOf(booking)}
                                            </span>
                                            <span className="text-xs/4 text-muted-foreground">
                                                {[
                                                    partyOf(booking),
                                                    booking.title,
                                                    ...booking.resources,
                                                ].join(', ')}
                                            </span>
                                        </>
                                    )}
                                </Link>
                            </li>
                        ))}
                    </ul>
                </section>
            ))}
        </div>
    );
}

Calendar.layout = () => ({
    breadcrumbs: [{ title: t('Calendar'), href: address }],
});
