import { ChartColumn } from 'lucide-react';
import type { ReactNode } from 'react';
import { Group, More } from '@/components/builder/group';
import TextLink from '@/components/text-link';
import { language, msg, t } from '@/lib/t';

export type Total = {
    event: string;
    count: number;
    /** Null when the days before do not all have numbers. */
    before: number | null;
    change: 'more' | 'less' | 'no clear change' | null;
};

export type Source = {
    tool: string;
    title: string;
    counts: 'agreed' | 'all';
    /** What its numbers do not say. */
    gaps: string | null;
    /** Later than 28 days ago while the earlier days have no numbers. */
    from: string;
    to: string;
    compared: boolean;
    /** Why the last reading failed: the numbers are then older. */
    error: string | null;
    events: Total[];
};

export type ResultsProps = {
    note: string;
    sources: Source[];
    resultsUrl: string;
};

/** The events of schemas/events.json for a person. One that is not here shows its own name. */
const labels: Record<string, string> = {
    page_view: msg('Page views'),
    contact_click: msg('Clicks on a phone, email or message link'),
    outbound_click: msg('Clicks to another site'),
    file_download: msg('Files opened'),
    form_sent: msg('Forms sent'),
    product_view: msg('Products viewed'),
    cart_add: msg('Added to the cart'),
    checkout_start: msg('Checkouts started'),
    purchase: msg('Orders'),
};

export const label = (event: string) =>
    event in labels ? t(labels[event]) : event;

const changes = {
    more: msg('more'),
    less: msg('less'),
    'no clear change': msg('no clear change'),
};

/** What the server says of a difference, in words. */
export const changeName = (change: keyof typeof changes) => t(changes[change]);

export const number = (count: number) => count.toLocaleString(language());

/** A day such as "2026-12-24", in no time zone. */
export const day = (date: string) =>
    new Date(date).toLocaleDateString(language(), {
        dateStyle: 'medium',
        timeZone: 'UTC',
    });

/** The same without the year, for days that stand near each other. */
export const shortDay = (date: string) =>
    new Date(date).toLocaleDateString(language(), {
        month: 'short',
        day: 'numeric',
        timeZone: 'UTC',
    });

export const whom = ({ counts }: Source) =>
    t(
        counts === 'agreed'
            ? 'Only visitors who agreed are counted.'
            : 'Visitors are counted without asking them.',
    );

/** Whose visits a tool counts, and what is missing. */
export function About({ source }: { source: Source }): ReactNode {
    return (
        <>
            {t(':from to :to.', { from: day(source.from), to: day(source.to) })}{' '}
            {whom(source)}{' '}
            {t(
                source.compared
                    ? 'Compared with the 28 days before.'
                    : 'Not all of the 28 days before have numbers, so there is no comparison yet.',
            )}
            {source.gaps && ` ${source.gaps}`}
        </>
    );
}

export function Failed({ source }: { source: Source }) {
    return (
        source.error && (
            <p className="text-sm/6 text-destructive">
                {t(
                    'The last reading failed, so the numbers are not up to date.',
                )}{' '}
                {source.error}
            </p>
        )
    );
}

export function Totals({ events }: { events: Total[] }) {
    return (
        <dl className="divide-y text-sm/6">
            {events.map(({ event, count, before, change }) => (
                <div
                    key={event}
                    className="flex flex-wrap items-baseline justify-between gap-x-4 py-2"
                >
                    <dt>{label(event)}</dt>
                    <dd className="text-right">
                        <span className="font-medium tabular-nums">
                            {number(count)}
                        </span>
                        {before !== null && (
                            <span className="text-muted-foreground">
                                {' '}
                                {change &&
                                    change !== 'no clear change' &&
                                    `${changeName(change)}, `}
                                {t(':count before', { count: number(before) })}
                            </span>
                        )}
                    </dd>
                </div>
            ))}
        </dl>
    );
}

export const capital = (text: string) => text[0].toUpperCase() + text.slice(1);

/** The first of them is the big one. */
const main = ({ events }: Source) =>
    events.find(({ event }) => event === 'page_view') ?? events[0];

/** What was counted on this page, next to where it is changed. */
export default function Results({ note, sources, resultsUrl }: ResultsProps) {
    if (sources.length === 0) {
        return null;
    }

    const first = main(sources[0]);

    return (
        <Group
            icon={ChartColumn}
            title={t('Results')}
            summary={
                first
                    ? `${number(first.count)} ${label(first.event).toLowerCase()}`
                    : t('Nothing counted yet')
            }
        >
            {sources.map((source) => {
                const total = main(source);
                const others = source.events.filter((one) => one !== total);

                return (
                    <div key={source.tool} className="space-y-2">
                        {sources.length > 1 && (
                            <h4 className="font-medium">{source.title}</h4>
                        )}
                        <Failed source={source} />
                        {total && (
                            <div>
                                <p className="text-muted-foreground">
                                    {label(total.event)},{' '}
                                    {t(
                                        ':from to :to',
                                        {
                                            from: day(source.from),
                                            to: day(source.to),
                                        },
                                        'dates',
                                    )}
                                </p>
                                <p className="mt-1 flex flex-wrap items-baseline gap-x-2 tabular-nums">
                                    <strong className="text-2xl/8 font-semibold">
                                        {number(total.count)}
                                    </strong>
                                    {total.before !== null && (
                                        <span className="text-muted-foreground">
                                            {total.change &&
                                                `${capital(changeName(total.change))}, `}
                                            {t(':count in the 28 days before', {
                                                count: number(total.before),
                                            })}
                                        </span>
                                    )}
                                </p>
                            </div>
                        )}
                        {others.length > 0 && <Totals events={others} />}
                    </div>
                );
            })}
            <More label={t('How this is counted')}>
                {sources.map((source) => (
                    <p
                        key={source.tool}
                        className="text-xs/5 text-pretty text-muted-foreground"
                    >
                        {t('By :tool.', { tool: source.title })}{' '}
                        <About source={source} />
                    </p>
                ))}
                <p className="text-xs/5 text-pretty text-muted-foreground">
                    {note}
                </p>
            </More>
            <p>
                <TextLink href={resultsUrl}>
                    {t('Results of the whole site')}
                </TextLink>
            </p>
        </Group>
    );
}
