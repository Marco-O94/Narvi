import { Head, Link } from '@inertiajs/react';
import { ChartNoAxesColumn } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { Page, PageHeader } from '@/components/page';
import { SectionCard } from '@/components/section-card';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import {
    About,
    day,
    Failed,
    label,
    number,
    Totals,
} from '@/pages/modules/measurement/builder/results';
import type {
    Source,
    Total,
} from '@/pages/modules/measurement/builder/results';

export type SiteSource = Source & {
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

const address = '/admin/measurement/results';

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
    return (
        <>
            <Head title="Results" />

            <Page>
                <PageHeader
                    title="Results"
                    description="What your statistics tools counted, read once a day, next to what changed on the site. Each tool counts in its own way, so do not compare one with another."
                />

                <div className="space-y-6">
                    {silent.map(({ title, error }) => (
                        <p
                            key={title}
                            className={cn(
                                'max-w-prose text-sm/6',
                                error && 'text-destructive',
                            )}
                        >
                            {title} is connected with a key and has given no
                            numbers yet.{' '}
                            {error ?? 'The first ones come the next morning.'}
                        </p>
                    ))}
                    {sources.length > 0 ? (
                        <p className="max-w-prose text-sm/6 text-muted-foreground">
                            {note}
                        </p>
                    ) : silent.length > 0 ? null : (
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
                        <SectionCard
                            key={source.tool}
                            title={source.title}
                            description={<About source={source} />}
                        >
                            <div className="space-y-6">
                                <Failed source={source} />
                                <Totals events={source.events} />
                                {source.pages.length > 0 && (
                                    <div className="space-y-2">
                                        <h3 className="text-sm font-medium">
                                            Most viewed pages
                                        </h3>
                                        <ul className="divide-y text-sm/6">
                                            {source.pages.map(
                                                ({ path, events }) => (
                                                    <li
                                                        key={path}
                                                        className="flex flex-wrap justify-between gap-x-4 py-2"
                                                    >
                                                        <span className="min-w-0 break-all">
                                                            {path}
                                                        </span>
                                                        <span className="text-muted-foreground tabular-nums">
                                                            {line(events)}
                                                        </span>
                                                    </li>
                                                ),
                                            )}
                                        </ul>
                                    </div>
                                )}
                            </div>
                        </SectionCard>
                    ))}

                    {changes.length > 0 && (
                        <SectionCard
                            title="Recent changes"
                            description="What visitors see differently since that day. With a tool, the numbers compare the 7 days after with the 7 days before. They do not say that the change is the cause."
                        >
                            <ul className="divide-y text-sm/6">
                                {changes.map((change) => (
                                    <li
                                        key={`${change.day} ${change.page_id}`}
                                        className="space-y-1 py-3"
                                    >
                                        <p className="font-medium">
                                            {change.page_id === null
                                                ? 'The whole site'
                                                : change.title}
                                            {change.path !== null && (
                                                <span className="font-normal text-muted-foreground">
                                                    {' '}
                                                    {change.path}
                                                </span>
                                            )}
                                        </p>
                                        <p className="break-words text-muted-foreground">
                                            {day(change.day)}:{' '}
                                            {change.summaries.join('; ')}
                                        </p>
                                        {change.numbers.map(
                                            ({ tool, title, events }) => (
                                                <p key={tool}>
                                                    {title}:{' '}
                                                    {events === null
                                                        ? 'not all the days around it have numbers.'
                                                        : events
                                                              .map(moved)
                                                              .join('; ')}
                                                </p>
                                            ),
                                        )}
                                    </li>
                                ))}
                            </ul>
                        </SectionCard>
                    )}
                </div>
            </Page>
        </>
    );
}

function line(events: Record<string, number>): string {
    return Object.entries(events)
        .sort(([, a], [, b]) => b - a)
        .map(([event, count]) => `${label(event)}: ${number(count)}`)
        .join(', ');
}

function moved({ event, count, before, change }: Total): string {
    return `${label(event)} ${number(before ?? 0)} before, ${number(count)} after (${change})`;
}

Results.layout = {
    breadcrumbs: [{ title: 'Results', href: address }],
};
