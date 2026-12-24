import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';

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
    page_view: 'Page views',
    contact_click: 'Clicks on a telephone number, email or message link',
    outbound_click: 'Clicks to another site',
    file_download: 'Files opened',
    form_sent: 'Forms sent',
    product_view: 'Products viewed',
    cart_add: 'Added to the cart',
    checkout_start: 'Checkouts started',
    purchase: 'Orders',
};

export const label = (event: string) => labels[event] ?? event;

export const number = (count: number) => count.toLocaleString('en');

/** A day such as "2026-12-24", in no time zone. */
export const day = (date: string) =>
    new Date(date).toLocaleDateString('en', {
        dateStyle: 'medium',
        timeZone: 'UTC',
    });

/** Whose visits a tool counts, and what is missing. */
export function About({ source }: { source: Source }): ReactNode {
    return (
        <>
            {day(source.from)} to {day(source.to)}.{' '}
            {source.counts === 'agreed'
                ? 'Only visitors who agreed are counted.'
                : 'Visitors are counted without asking them.'}
            {source.compared
                ? ' Compared with the 28 days before.'
                : ' Not all of the 28 days before have numbers, so there is no comparison yet.'}
            {source.gaps && ` ${source.gaps}`}
        </>
    );
}

export function Failed({ source }: { source: Source }) {
    return (
        source.error && (
            <p className="text-sm/6 text-destructive">
                The last reading failed, so the numbers are not up to date.{' '}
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
                                {change}, {number(before)} before
                            </span>
                        )}
                    </dd>
                </div>
            ))}
        </dl>
    );
}

/** What was counted on this page, next to where it is changed. */
export default function Results({ note, sources, resultsUrl }: ResultsProps) {
    return (
        sources.length > 0 && (
            <section
                aria-labelledby="measurement-results"
                className="mx-4 mb-4 space-y-3 rounded-md border p-3"
            >
                <h3 id="measurement-results" className="text-sm font-medium">
                    Results of this page
                </h3>
                {sources.map((source) => (
                    <div key={source.tool} className="space-y-1">
                        <h4 className="text-sm font-medium">{source.title}</h4>
                        <Failed source={source} />
                        <Totals events={source.events} />
                        <p className="text-xs/5 text-muted-foreground">
                            <About source={source} />
                        </p>
                    </div>
                ))}
                <p className="text-xs/5 text-muted-foreground">{note}</p>
                <Link href={resultsUrl} className="text-sm underline">
                    Results of the whole site
                </Link>
            </section>
        )
    );
}
