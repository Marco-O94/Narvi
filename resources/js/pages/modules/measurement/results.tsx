import { Head, Link } from '@inertiajs/react';
import {
    ArrowDownRight,
    ArrowUpRight,
    ChartColumn,
    ChartNoAxesColumn,
    FileText,
    History as HistoryIcon,
    Minus,
    OctagonAlert,
} from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { Disclosure } from '@/components/builder/group';
import {
    DataCell,
    DataTable,
    DataTableRow,
    ListCard,
    NameCell,
} from '@/components/data-table';
import { EmptyState } from '@/components/empty-state';
import { Page, PageHeader } from '@/components/page';
import { SectionCard } from '@/components/section-card';
import { SectionNav } from '@/components/section-nav';
import TextLink from '@/components/text-link';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import {
    day,
    label,
    number,
    shortDay,
    whom,
} from '@/pages/modules/measurement/builder/results';
import type {
    Source,
    Total,
} from '@/pages/modules/measurement/builder/results';
import {
    MarkButton,
    ResultsChart,
} from '@/pages/modules/measurement/results-chart';
import type { Day, Mark } from '@/pages/modules/measurement/results-chart';

export type SiteSource = Source & {
    /** The page views of each day, the oldest first. With those of the 28 days before when they are compared. */
    days: Day[];
    pages: { path: string; events: Record<string, number> }[];
};

export type Change = {
    day: string;
    /** Null for the whole site. */
    page_id: number | null;
    path: string | null;
    title: string | null;
    summaries: string[];
    /** Null until all the days around it have numbers. */
    numbers: { tool: string; title: string; events: Total[] | null }[];
};

/** With its number in the charts. Null when its day is in none of them. */
type Numbered = Change & { mark: Mark | null };

const address = '/admin/measurement/results';

const pageViews = (events: Total[] | null | undefined) =>
    events?.find(({ event }) => event === 'page_view');

const around = (change: Change, tool: string | undefined) =>
    change.numbers.find((one) => one.tool === tool)?.events;

const capital = (text: string) => text[0].toUpperCase() + text.slice(1);

const nameOf = (change: Change) =>
    change.page_id === null ? 'The whole site' : (change.title ?? '');

/** The changes come with the newest first, and the oldest is number 1. */
function numbered(changes: Change[], sources: SiteSource[]): Numbered[] {
    const isCharted = (change: Change) =>
        sources.some(({ days }) => days.some(({ day }) => day === change.day));
    let next = changes.filter(isCharted).length;

    return changes.map((change) => ({
        ...change,
        mark: isCharted(change)
            ? { number: next--, day: change.day, title: nameOf(change) }
            : null,
    }));
}

export default function Results({
    note,
    sources,
    silent,
    changes,
    connectUrl,
}: {
    note: string;
    sources: SiteSource[];
    /** Connected with a key, and without numbers so far. */
    silent: { title: string; error: string | null }[];
    changes: Change[];
    /** Null for who cannot connect a service. */
    connectUrl: string | null;
}) {
    const rows = numbered(changes, sources);
    const [tool, setTool] = useState(sources[0]?.tool);
    const chosen = sources.find((source) => source.tool === tool) ?? sources[0];
    // The newest one that made a clear difference says the most.
    const [picked, setPicked] = useState(
        () =>
            rows.find((row) => {
                const change = pageViews(around(row, chosen?.tool))?.change;

                return row.mark && (change === 'more' || change === 'less');
            })?.mark?.number ?? null,
    );
    const pick = (number: number) =>
        setPicked((current) => (current === number ? null : number));
    const tools = sources.length > 1 && (
        <SectionNav
            label="Tools"
            value={chosen.tool}
            items={sources.map(({ tool, title }) => ({ id: tool, title }))}
            onSelect={setTool}
        />
    );

    return (
        <>
            <Head title="Results" />

            <Page>
                <PageHeader
                    title="Results"
                    description="What your statistics tools counted, read once a day, next to what changed on the site."
                />

                <div className="space-y-6">
                    {silent.map(({ title, error }) => (
                        <p
                            key={title}
                            className={cn(
                                'max-w-prose text-sm/6',
                                error && 'text-danger',
                            )}
                        >
                            {title} is connected with a key and has given no
                            numbers yet.{' '}
                            {error ?? 'The first ones come the next morning.'}
                        </p>
                    ))}
                    {sources.length === 0 && silent.length === 0 && (
                        <EmptyState
                            icon={ChartNoAxesColumn}
                            title="No numbers yet"
                            action={
                                connectUrl && (
                                    <Button variant="outline" asChild>
                                        <Link href={connectUrl}>
                                            Open integrations
                                        </Link>
                                    </Button>
                                )
                            }
                        >
                            Connect a statistics tool under Integrations and add
                            the key with which its numbers are read. The first
                            ones come the next morning.
                        </EmptyState>
                    )}

                    {sources.map((source) => (
                        <SourceCard
                            key={source.tool}
                            source={source}
                            note={note}
                            changes={rows}
                            picked={picked}
                            onPick={pick}
                            connectUrl={connectUrl}
                        />
                    ))}

                    <div className="grid gap-6 xl:grid-cols-[minmax(0,1.75fr)_minmax(0,1fr)]">
                        {rows.length > 0 && (
                            <Changes
                                rows={rows}
                                source={chosen}
                                tools={tools}
                                picked={picked}
                                onPick={pick}
                            />
                        )}
                        {chosen && chosen.pages.length > 0 && (
                            <Pages source={chosen} tools={tools} />
                        )}
                    </div>
                </div>
            </Page>
        </>
    );
}

/** What one tool counted. Two tools never count the same, so each has its own. */
function SourceCard({
    source,
    note,
    changes,
    picked,
    onPick,
    connectUrl,
}: {
    source: SiteSource;
    note: string;
    changes: Numbered[];
    picked: number | null;
    onPick: (number: number) => void;
    connectUrl: string | null;
}) {
    const { title, from, to, compared, events, days, gaps, error } = source;
    const total = pageViews(events);
    const others = events.filter((one) => one !== total);
    const shown = changes.find(
        ({ mark }) => mark !== null && mark.number === picked,
    );
    const isSameYear = from.slice(0, 4) === to.slice(0, 4);

    return (
        <div className="space-y-4">
            {error && (
                <Alert variant="destructive">
                    <OctagonAlert aria-hidden="true" />
                    <AlertTitle>The last reading of {title} failed</AlertTitle>
                    <AlertDescription>
                        <p>
                            {error} The numbers below end on {day(to)}.
                            {connectUrl && (
                                <>
                                    {' '}
                                    <TextLink href={connectUrl}>
                                        Open its settings
                                    </TextLink>
                                </>
                            )}
                        </p>
                    </AlertDescription>
                </Alert>
            )}
            <SectionCard
                icon={ChartColumn}
                title={title}
                description={
                    <>
                        {isSameYear ? shortDay(from) : day(from)} to {day(to)}.{' '}
                        {whom(source)}
                        {!compared &&
                            ' Not all of the 28 days before have numbers, so there is no comparison yet.'}
                    </>
                }
                action={
                    total && (
                        <p className="flex flex-wrap items-baseline gap-x-3 text-sm/5 text-muted-foreground tabular-nums">
                            {label(total.event)}{' '}
                            <strong className="text-2xl/8 font-semibold text-foreground">
                                {number(total.count)}
                            </strong>{' '}
                            <Movement change={total.change} />{' '}
                            {total.before !== null && (
                                <span>{number(total.before)} before</span>
                            )}
                        </p>
                    )
                }
            >
                {/* To the edges of the card: the chart scrolls, and the rows under it have lines across. */}
                <div className="-mx-5 -mb-5 text-sm/5 md:-mx-6 md:-mb-6">
                    {days.length > 0 && (
                        <ResultsChart
                            days={days}
                            from={from}
                            marks={changes.flatMap(({ mark }) => mark ?? [])}
                            picked={picked}
                            onPick={onPick}
                        />
                    )}
                    <p
                        aria-live="polite"
                        className="border-t px-5 py-3 text-pretty text-muted-foreground empty:sr-only md:px-6"
                    >
                        {shown?.mark && (
                            <>
                                <span className="mr-2 font-medium text-foreground">
                                    {shown.mark.number}. {shortDay(shown.day)},{' '}
                                    {nameOf(shown)}
                                </span>
                                {capital(shown.summaries.join('; '))}.{' '}
                                <Around events={around(shown, source.tool)} />
                            </>
                        )}
                    </p>
                    {others.length > 0 && (
                        <dl className="grid grid-cols-[repeat(auto-fit,minmax(11.25rem,1fr))] gap-x-6 gap-y-5 border-t px-5 py-4 md:px-6">
                            {others.map(({ event, count, before, change }) => (
                                <div
                                    key={event}
                                    className="flex flex-col justify-between gap-1 text-muted-foreground"
                                >
                                    <dt>{label(event)}</dt>
                                    <dd className="space-y-1 tabular-nums">
                                        <p>
                                            <span className="text-lg/6 font-semibold text-foreground">
                                                {number(count)}
                                            </span>
                                            {before !== null &&
                                                ` ${number(before)} before`}
                                        </p>
                                        <Movement change={change} />
                                    </dd>
                                </div>
                            ))}
                        </dl>
                    )}
                    <Disclosure label="The numbers of each day">
                        <DaysTable source={source} />
                    </Disclosure>
                    <Disclosure label="How this is counted">
                        <ul className="max-w-[72ch] list-disc space-y-1.5 pr-6 pb-5 pl-14 text-pretty text-muted-foreground">
                            <li>{note}</li>
                            {gaps && <li>{gaps}</li>}
                            <li>
                                Each tool counts in its own way, so do not
                                compare one with another.
                            </li>
                        </ul>
                    </Disclosure>
                </div>
            </SectionCard>
        </div>
    );
}

/** A shape and a word. Nothing without days to compare with. */
function Movement({ change }: { change: Total['change'] }): ReactNode {
    if (change === null) {
        return null;
    }

    const isClear = change !== 'no clear change';
    const Icon = !isClear
        ? Minus
        : change === 'more'
          ? ArrowUpRight
          : ArrowDownRight;

    return (
        <span
            className={cn(
                'inline-flex items-center gap-1.5 whitespace-nowrap',
                isClear
                    ? 'font-medium text-foreground'
                    : 'text-muted-foreground',
            )}
        >
            <Icon aria-hidden="true" className="size-3.5 shrink-0" />
            {capital(change)}
        </span>
    );
}

/** The page views around a change, then what else clearly moved. */
function Around({ events }: { events: Total[] | null | undefined }) {
    const views = pageViews(events);

    if (!events || !views) {
        return 'Not all the days around it have numbers yet.';
    }

    return [
        `${number(views.before ?? 0)} page views in the 7 days before, ${number(views.count)} in the 7 days after.`,
        ...events
            .filter(
                ({ event, change }) =>
                    event !== 'page_view' && change !== 'no clear change',
            )
            .map(
                ({ event, count, before }) =>
                    `${label(event)}: ${number(before ?? 0)} before, ${number(count)} after.`,
            ),
    ].join(' ');
}

function DaysTable({ source: { title, days, from } }: { source: SiteSource }) {
    const start = days.findIndex(({ day }) => day >= from);
    const isCompared = start > 0;

    return (
        <div
            role="region"
            aria-label={`The numbers of each day of ${title}`}
            // Whoever has no mouse scrolls it with the arrows.
            // eslint-disable-next-line jsx-a11y/no-noninteractive-tabindex
            tabIndex={0}
            className="max-h-80 overflow-auto border-t outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:ring-inset [&>div]:overflow-visible"
        >
            <DataTable
                className={isCompared ? 'min-w-120' : 'min-w-0'}
                columns={[
                    { title: 'Day' },
                    { title: 'Page views', numeric: true },
                    ...(isCompared
                        ? [
                              { title: '28 days before it' },
                              { title: 'Page views then', numeric: true },
                          ]
                        : []),
                ]}
            >
                {days
                    .slice(start)
                    .map((one, index) => [one, days[index]] as const)
                    .reverse()
                    .map(([one, before]) => (
                        <DataTableRow key={one.day}>
                            <NameCell title={day(one.day)} />
                            <DataCell numeric>{number(one.count)}</DataCell>
                            {isCompared && (
                                <>
                                    <DataCell quiet>{day(before.day)}</DataCell>
                                    <DataCell numeric>
                                        {number(before.count)}
                                    </DataCell>
                                </>
                            )}
                        </DataTableRow>
                    ))}
            </DataTable>
        </div>
    );
}

function Changes({
    rows,
    source,
    tools,
    picked,
    onPick,
}: {
    rows: Numbered[];
    source: SiteSource | undefined;
    tools: ReactNode;
    picked: number | null;
    onPick: (number: number) => void;
}) {
    return (
        <ListCard
            icon={HistoryIcon}
            label="Recent changes"
            description={
                source
                    ? 'Page views of the 7 days before and after. The change need not be the cause.'
                    : 'What visitors see differently since that day.'
            }
            views={tools}
        >
            <DataTable
                className={source ? 'min-w-160' : 'min-w-0'}
                columns={[
                    { title: 'Day', width: '17%' },
                    { title: 'What changed', width: '41%' },
                    ...(source
                        ? [
                              { title: 'Before', width: '11%', numeric: true },
                              { title: 'After', width: '11%', numeric: true },
                              { title: 'Difference', width: '20%' },
                          ]
                        : []),
                ]}
            >
                {rows.map((row) => {
                    const views = pageViews(around(row, source?.tool));

                    return (
                        <DataTableRow key={`${row.day} ${row.page_id}`}>
                            <DataCell className="whitespace-nowrap">
                                <span className="flex items-center gap-2">
                                    {row.mark ? (
                                        <MarkButton
                                            mark={row.mark}
                                            isPicked={
                                                row.mark.number === picked
                                            }
                                            onPick={onPick}
                                        />
                                    ) : (
                                        source && <span className="size-6" />
                                    )}
                                    {shortDay(row.day)}
                                </span>
                            </DataCell>
                            <NameCell
                                title={nameOf(row)}
                                meta={
                                    <span className="wrap-anywhere">
                                        {capital(row.summaries.join('; '))}
                                        {row.path && `, ${row.path}`}
                                    </span>
                                }
                            />
                            {source && (
                                <>
                                    <DataCell numeric>
                                        {views && number(views.before ?? 0)}
                                    </DataCell>
                                    <DataCell numeric>
                                        {views && number(views.count)}
                                    </DataCell>
                                    <DataCell>
                                        {views ? (
                                            <Movement change={views.change} />
                                        ) : (
                                            <span className="text-xs/4 text-muted-foreground">
                                                Days without numbers
                                            </span>
                                        )}
                                    </DataCell>
                                </>
                            )}
                        </DataTableRow>
                    );
                })}
            </DataTable>
        </ListCard>
    );
}

function Pages({ source, tools }: { source: SiteSource; tools: ReactNode }) {
    const { pages, from, to } = source;
    const viewsOf = (events: Record<string, number>) => events.page_view ?? 0;
    const most = Math.max(...pages.map(({ events }) => viewsOf(events)), 1);
    const others = [
        ...new Set(pages.flatMap(({ events }) => Object.keys(events))),
    ].filter((event) => event !== 'page_view');

    return (
        <ListCard
            icon={FileText}
            label="Most viewed pages"
            description={`${shortDay(from)} to ${shortDay(to)}.`}
            views={tools}
        >
            <DataTable
                className="min-w-0"
                columns={[
                    {
                        title: 'Page',
                        width: others.length > 0 ? undefined : '74%',
                    },
                    { title: label('page_view'), numeric: true },
                    ...others.map((event) => ({
                        title: label(event),
                        numeric: true,
                    })),
                ]}
            >
                {pages.map(({ path, events }) => (
                    <DataTableRow key={path}>
                        <th
                            scope="row"
                            className="min-w-40 px-4 py-2 text-left font-normal"
                        >
                            <span className="wrap-anywhere">{path}</span>
                            <span
                                aria-hidden="true"
                                className="mt-1 block h-1 rounded-full bg-ring"
                                style={{
                                    width: `${(viewsOf(events) / most) * 100}%`,
                                }}
                            />
                        </th>
                        <DataCell numeric>{number(viewsOf(events))}</DataCell>
                        {others.map((event) => (
                            <DataCell key={event} numeric>
                                {number(events[event] ?? 0)}
                            </DataCell>
                        ))}
                    </DataTableRow>
                ))}
            </DataTable>
        </ListCard>
    );
}

Results.layout = {
    breadcrumbs: [{ title: 'Results', href: address }],
};
