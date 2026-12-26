import { Head, Link } from '@inertiajs/react';
import { SearchX, Signpost } from 'lucide-react';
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
import { ListSearch, Pagination } from '@/components/pagination';
import { RelativeTime } from '@/components/relative-time';
import { Button } from '@/components/ui/button';
import { t, tn } from '@/lib/t';
import { cn } from '@/lib/utils';
import type { Paginated } from '@/types';

export type MissingAddress = {
    path: string;
    hits: number;
    /** The path of a page of this site that led there. */
    referrer: string | null;
    lastSeenAt: string;
    /** The path of the page, not published, that would answer: no redirect can start here. */
    draft: string | null;
    /** Null for who cannot add a redirect, and with a draft. */
    redirectUrl: string | null;
};

const address = '/admin/seo/missing';

export default function Missing({
    addresses,
    keepDays,
}: {
    addresses: Paginated<MissingAddress>;
    keepDays: number;
}) {
    return (
        <>
            <Head title={t('Missing addresses')} />

            <Page>
                <PageHeader
                    title={t('Missing addresses')}
                    description={t(
                        'What visitors asked for and did not find. An address leaves the list after :days days without a visit. Nothing is kept about who asked.',
                        { days: keepDays },
                    )}
                />

                <div className="space-y-4">
                    <ListCard
                        label={t('Missing addresses')}
                        search={
                            <ListSearch
                                list={addresses}
                                label={t('Search by path')}
                            />
                        }
                    >
                        {addresses.data.length > 0 ? (
                            <DataTable
                                className={cn(
                                    'min-w-190',
                                    stacked,
                                    'max-lg:min-w-0',
                                )}
                                columns={[
                                    { title: t('Address'), width: '38%' },
                                    {
                                        title: t('Times'),
                                        width: '8%',
                                        numeric: true,
                                    },
                                    { title: t('Last time'), width: '14%' },
                                    {
                                        title: t('From a link in'),
                                        width: '22%',
                                    },
                                    {
                                        title: t('Actions'),
                                        width: '18%',
                                        hidden: true,
                                    },
                                ]}
                            >
                                {addresses.data.map((missing) => (
                                    <MissingRow
                                        key={missing.path}
                                        missing={missing}
                                    />
                                ))}
                            </DataTable>
                        ) : addresses.search ? (
                            <EmptyState
                                icon={SearchX}
                                title={t('No address matches “:search”', {
                                    search: addresses.search,
                                })}
                                action={
                                    <Button variant="outline" asChild>
                                        <Link href={address}>
                                            {t('Clear search')}
                                        </Link>
                                    </Button>
                                }
                            />
                        ) : (
                            <EmptyState
                                icon={Signpost}
                                title={t('No missing addresses')}
                            >
                                {t(
                                    'They appear here when a visitor asks for a page that is not there.',
                                )}
                            </EmptyState>
                        )}
                    </ListCard>

                    <Pagination
                        list={addresses}
                        label={t('Missing addresses')}
                    />
                </div>
            </Page>
        </>
    );
}

function MissingRow({
    missing: { path, hits, referrer, lastSeenAt, draft, redirectUrl },
}: {
    missing: MissingAddress;
}) {
    return (
        <DataTableRow>
            <NameCell
                title={path}
                meta={
                    draft && (
                        <span className="wrap-anywhere">
                            {draft === path
                                ? t(
                                      'The page is a draft: publish it, and this address works',
                                  )
                                : t(
                                      'The page :path is a draft: publish it, and this address works',
                                      { path: draft },
                                  )}
                        </span>
                    )
                }
            />
            <DataCell numeric>
                {hits}
                <span className="lg:hidden"> {tn('time|times', hits)}</span>
            </DataCell>
            <DataCell quiet className="whitespace-nowrap">
                <RelativeTime date={lastSeenAt} />
            </DataCell>
            <DataCell quiet className="wrap-anywhere max-lg:empty:hidden">
                {referrer && (
                    <>
                        <span className="lg:hidden">
                            {t('from a link in')}{' '}
                        </span>
                        {referrer}
                    </>
                )}
            </DataCell>
            <DataCell className="text-right max-lg:ml-auto max-lg:empty:hidden">
                {redirectUrl && (
                    <Button size="sm" variant="outline" asChild>
                        <Link
                            href={redirectUrl}
                            aria-label={t('Create redirect from :path', {
                                path,
                            })}
                        >
                            {t('Create redirect')}
                        </Link>
                    </Button>
                )}
            </DataCell>
        </DataTableRow>
    );
}

Missing.layout = () => ({
    breadcrumbs: [{ title: t('Missing addresses'), href: address }],
});
