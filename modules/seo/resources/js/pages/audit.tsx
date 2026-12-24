import { Head, Link, router } from '@inertiajs/react';
import { CircleCheck, CircleHelp, TriangleAlert } from 'lucide-react';
import {
    DataCell,
    DataTable,
    DataTableRow,
    ListCard,
    NameCell,
    stacked,
} from '@/components/data-table';
import { EmptyState } from '@/components/empty-state';
import { Page, PageHeader } from '@/components/page';
import { Pagination } from '@/components/pagination';
import { SectionNav } from '@/components/section-nav';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import type { Paginated } from '@/types';

type Finding = {
    question: boolean;
    /** Null for a rule of another module that has only its message. */
    name: string | null;
    text: string;
    /** Where a person says that a page is still right. Null for another finding. */
    reviewsUrl: string | null;
};

/** A page, the header, the footer or the whole site. */
export type Place = {
    title: string;
    path: string | null;
    /** Where it is changed. Null for what this user cannot change. */
    action: { label: string; href: string } | null;
    findings: Finding[];
};

const address = '/admin/seo/audit';

const views = [
    ['all', 'All'],
    ['improve', 'To improve'],
    ['questions', 'Questions'],
] as const;

export default function Audit({
    places,
    view,
    counts,
}: {
    places: Paginated<Place>;
    view: (typeof views)[number][0];
    counts: Record<(typeof views)[number][0], number>;
}) {
    return (
        <>
            <Head title="SEO check" />

            <Page>
                <PageHeader
                    title="SEO check"
                    description="What makes the published pages hard to find or to trust. A question may be right as it is: only you know. There is no score, because the text is for people."
                />

                <div className="space-y-4">
                    <ListCard
                        label="Findings by page"
                        views={
                            counts.all > 0 && (
                                <SectionNav
                                    label="Views of the findings"
                                    value={view}
                                    items={views.map(([id, title]) => ({
                                        id,
                                        title,
                                        count: counts[id],
                                    }))}
                                    onSelect={(id) =>
                                        router.get(
                                            address,
                                            id === 'all' ? {} : { view: id },
                                            {
                                                preserveScroll: true,
                                                preserveState: true,
                                            },
                                        )
                                    }
                                />
                            )
                        }
                        search={
                            counts.all > 0 && (
                                <p className="py-2 text-xs/4 text-muted-foreground sm:ml-auto">
                                    Read again each time you open this screen.
                                </p>
                            )
                        }
                    >
                        {view === 'questions' && counts.questions > 0 && (
                            <p className="border-b px-4 py-3 text-sm/5 text-muted-foreground">
                                It may be right as it is: only you know.
                            </p>
                        )}
                        {places.data.length > 0 ? (
                            <DataTable
                                className={cn(
                                    'min-w-190 [&_tbody_:is(th,td)]:align-top lg:[&_tbody_:is(th,td)]:py-3 lg:[&_tbody_th]:pt-4! lg:[&_tbody_th>div]:min-h-0',
                                    stacked,
                                    'max-lg:min-w-0',
                                )}
                                columns={[
                                    { title: 'Page', width: '27%' },
                                    { title: 'What to look at', width: '57%' },
                                    {
                                        title: 'Where to change it',
                                        width: '16%',
                                        hidden: true,
                                    },
                                ]}
                            >
                                {places.data.map((place) => (
                                    <PlaceRow
                                        key={place.path ?? place.title}
                                        place={place}
                                    />
                                ))}
                            </DataTable>
                        ) : (
                            <EmptyState
                                icon={CircleCheck}
                                title={
                                    counts.all === 0
                                        ? 'Nothing to report'
                                        : view === 'improve'
                                          ? 'Nothing to improve'
                                          : 'No questions'
                                }
                            >
                                The check reads the published pages each time
                                you open this screen.
                            </EmptyState>
                        )}
                    </ListCard>

                    <Pagination list={places} label="Findings" />
                </div>
            </Page>
        </>
    );
}

function PlaceRow({ place }: { place: Place }) {
    const { title, path, action, findings } = place;

    return (
        <DataTableRow>
            <NameCell
                title={title}
                meta={path && <span className="wrap-anywhere">{path}</span>}
            />
            <DataCell className="max-lg:basis-full">
                <ul role="list" className="space-y-4 lg:py-1">
                    {findings.map((finding, index) => (
                        <FindingItem key={index} finding={finding} />
                    ))}
                </ul>
            </DataCell>
            <DataCell className="text-right max-lg:empty:hidden">
                {action && (
                    <Button size="sm" variant="outline" asChild>
                        <Link
                            href={action.href}
                            aria-label={`${action.label}: ${title}`}
                        >
                            {action.label}
                        </Link>
                    </Button>
                )}
            </DataCell>
        </DataTableRow>
    );
}

function FindingItem({
    finding: { question, name, text, reviewsUrl },
}: {
    finding: Finding;
}) {
    const Icon = question ? CircleHelp : TriangleAlert;
    const state = question ? 'Question' : 'To improve';

    return (
        <li className="flex items-start gap-2">
            <span
                role="img"
                aria-label={state}
                title={state}
                className={cn(
                    'pt-0.5',
                    question ? 'text-muted-foreground' : 'text-warning',
                )}
            >
                <Icon aria-hidden="true" className="size-4" />
            </span>
            <div className="min-w-0 wrap-anywhere">
                {name && <p className="font-medium">{name}</p>}
                <p className="max-w-[72ch] text-pretty text-muted-foreground">
                    {text}
                    {reviewsUrl && (
                        <>
                            {' '}
                            <TextLink href={reviewsUrl}>
                                Pages to check
                            </TextLink>
                        </>
                    )}
                </p>
            </div>
        </li>
    );
}

Audit.layout = {
    breadcrumbs: [{ title: 'SEO check', href: address }],
};
