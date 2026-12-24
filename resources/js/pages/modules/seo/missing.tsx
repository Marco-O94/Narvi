import { Head, Link } from '@inertiajs/react';
import { SearchX, Signpost } from 'lucide-react';
import { DataList, DataRow } from '@/components/data-list';
import { EmptyState } from '@/components/empty-state';
import { Page, PageHeader } from '@/components/page';
import { ListSearch, Pagination } from '@/components/pagination';
import { RelativeTime } from '@/components/relative-time';
import { Toolbar } from '@/components/toolbar';
import { Button } from '@/components/ui/button';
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
                    <Toolbar>
                        <ListSearch list={addresses} label="Search by path" />
                    </Toolbar>

                    {addresses.data.length > 0 ? (
                        <DataList>
                            {addresses.data.map((missing) => (
                                <DataRow
                                    key={missing.path}
                                    title={
                                        <span className="inline-block wrap-anywhere whitespace-normal">
                                            {missing.path}
                                        </span>
                                    }
                                    meta={
                                        <span className="inline-block wrap-anywhere whitespace-normal">
                                            {missing.hits === 1
                                                ? 'Asked for once'
                                                : `Asked for ${missing.hits} times`}
                                            , last{' '}
                                            <RelativeTime
                                                date={missing.lastSeenAt}
                                            />
                                            {missing.referrer &&
                                                `, from a link in ${missing.referrer}`}
                                            {missing.draft &&
                                                `. The page ${missing.draft} is a draft: publish it, and this address works`}
                                        </span>
                                    }
                                    actions={
                                        missing.redirectUrl && (
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                asChild
                                            >
                                                <Link
                                                    href={missing.redirectUrl}
                                                    aria-label={`Create redirect from ${missing.path}`}
                                                >
                                                    Create redirect
                                                </Link>
                                            </Button>
                                        )
                                    }
                                />
                            ))}
                        </DataList>
                    ) : addresses.search ? (
                        <EmptyState
                            icon={SearchX}
                            title="No address matches the search"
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
                            They appear here when a visitor asks for a page that
                            is not there.
                        </EmptyState>
                    )}

                    <Pagination list={addresses} label="Missing addresses" />
                </div>
            </Page>
        </>
    );
}

Missing.layout = {
    breadcrumbs: [{ title: 'Missing addresses', href: address }],
};
