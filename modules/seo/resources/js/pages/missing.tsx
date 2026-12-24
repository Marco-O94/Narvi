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
            <Head title="Missing addresses" />

            <Page>
                <PageHeader
                    title="Missing addresses"
                    description={`What visitors asked for and did not find, the most asked for first. Send an old address to the page that took its place. One that nobody asks for in ${keepDays} days leaves the list. Nothing is kept about who asked.`}
                />

                <div className="space-y-4">
                    <ListCard
                        label="Missing addresses"
                        search={
                            <ListSearch
                                list={addresses}
                                label="Search by path"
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
                                    { title: 'Address', width: '38%' },
                                    {
                                        title: 'Times',
                                        width: '8%',
                                        numeric: true,
                                    },
                                    { title: 'Last time', width: '14%' },
                                    { title: 'From a link in', width: '22%' },
                                    {
                                        title: 'Actions',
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
                                title={`No address matches “${addresses.search}”`}
                                action={
                                    <Button variant="outline" asChild>
                                        <Link href={address}>Clear search</Link>
                                    </Button>
                                }
                            />
                        ) : (
                            <EmptyState
                                icon={Signpost}
                                title="No missing addresses"
                            >
                                They appear here when a visitor asks for a page
                                that is not there.
                            </EmptyState>
                        )}
                    </ListCard>

                    <Pagination list={addresses} label="Missing addresses" />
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
                            {draft === path ? 'The page' : `The page ${draft}`}{' '}
                            is a draft: publish it, and this address works
                        </span>
                    )
                }
            />
            <DataCell numeric>
                {hits}
                <span className="lg:hidden">
                    {hits === 1 ? ' time' : ' times'}
                </span>
            </DataCell>
            <DataCell quiet className="whitespace-nowrap">
                <RelativeTime date={lastSeenAt} />
            </DataCell>
            <DataCell quiet className="wrap-anywhere max-lg:empty:hidden">
                {referrer && (
                    <>
                        <span className="lg:hidden">from a link in </span>
                        {referrer}
                    </>
                )}
            </DataCell>
            <DataCell className="text-right max-lg:ml-auto max-lg:empty:hidden">
                {redirectUrl && (
                    <Button size="sm" variant="outline" asChild>
                        <Link
                            href={redirectUrl}
                            aria-label={`Create redirect from ${path}`}
                        >
                            Create redirect
                        </Link>
                    </Button>
                )}
            </DataCell>
        </DataTableRow>
    );
}

Missing.layout = {
    breadcrumbs: [{ title: 'Missing addresses', href: address }],
};
