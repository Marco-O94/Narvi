import { Form, Head, Link, usePage } from '@inertiajs/react';
import { ArrowLeft, SearchX, Trash2 } from 'lucide-react';
import { useState } from 'react';
import type { ComponentProps } from 'react';
import PageController from '@/actions/App/Http/Controllers/Admin/PageController';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { DataList, DataRow } from '@/components/data-list';
import { EmptyState } from '@/components/empty-state';
import { Page, PageHeader } from '@/components/page';
import { ListSearch, Pagination } from '@/components/pagination';
import { Refusal } from '@/components/refusal';
import { RelativeTime } from '@/components/relative-time';
import { Toolbar } from '@/components/toolbar';
import { Button } from '@/components/ui/button';
import { index, trash } from '@/routes/admin/pages';
import type { Paginated } from '@/types';

type DeletedPage = {
    id: number;
    title: string;
    path: string;
    published: boolean;
    revision: number;
    deletedAt: string;
};

const after = (date: string, days: number) =>
    new Date(new Date(date).getTime() + days * 86_400_000).toISOString();

export default function Trash({
    pages,
    days,
}: {
    pages: Paginated<DeletedPage>;
    days: number;
}) {
    const { auth } = usePage().props;
    const [refused, setRefused] = useState<ComponentProps<
        typeof Refusal
    > | null>(null);

    return (
        <>
            <Head title="Trash" />

            <Page>
                <PageHeader
                    title="Trash"
                    description={`Visitors cannot see these pages, and another page can take their path. Each is removed for good ${days} days after it was deleted.`}
                    actions={
                        <Button variant="ghost" asChild>
                            <Link href={index()}>
                                <ArrowLeft aria-hidden="true" />
                                Back to pages
                            </Link>
                        </Button>
                    }
                />

                <div className="space-y-4">
                    <Toolbar>
                        <ListSearch
                            list={pages}
                            label="Search by title or path"
                        />
                    </Toolbar>

                    {refused && <Refusal {...refused} />}

                    {pages.data.length > 0 ? (
                        <DataList>
                            {pages.data.map((page) => (
                                <DataRow
                                    key={page.id}
                                    title={page.title}
                                    meta={
                                        <span className="block wrap-anywhere whitespace-normal">
                                            {page.path}, deleted{' '}
                                            <RelativeTime
                                                date={page.deletedAt}
                                            />
                                            , removed{' '}
                                            <RelativeTime
                                                date={after(
                                                    page.deletedAt,
                                                    days,
                                                )}
                                            />
                                            {page.published &&
                                                ', public again when restored'}
                                        </span>
                                    }
                                    actions={
                                        // Both have a name on a phone too, one above the other.
                                        <div className="flex items-center gap-2 max-sm:flex-col max-sm:items-end">
                                            <Form
                                                {...PageController.recover.form(
                                                    page.id,
                                                )}
                                                options={{
                                                    preserveScroll: true,
                                                }}
                                                onSuccess={() =>
                                                    setRefused(null)
                                                }
                                                onError={(errors) =>
                                                    setRefused({
                                                        title: `“${page.title}” is still in the trash`,
                                                        errors,
                                                    })
                                                }
                                            >
                                                {({ processing }) => (
                                                    <>
                                                        <input
                                                            type="hidden"
                                                            name="revision"
                                                            value={
                                                                page.revision
                                                            }
                                                        />
                                                        <Button
                                                            disabled={
                                                                processing
                                                            }
                                                            size="sm"
                                                            variant="outline"
                                                            aria-label={`Restore ${page.title}`}
                                                        >
                                                            Restore
                                                        </Button>
                                                    </>
                                                )}
                                            </Form>
                                            {auth.user.is_admin && (
                                                <ConfirmDialog
                                                    trigger={
                                                        <Button
                                                            size="sm"
                                                            variant="ghost"
                                                            className="text-danger hover:bg-danger-soft hover:text-danger"
                                                            aria-label={`Delete for good: ${page.title}`}
                                                        >
                                                            Delete for good
                                                        </Button>
                                                    }
                                                    title={`Delete “${page.title}” for good?`}
                                                    description={`The page that was at ${page.path}, its content, its history and the redirects to it are removed. Nobody can bring them back.`}
                                                    confirmLabel="Delete for good"
                                                    form={PageController.purge.form(
                                                        page.id,
                                                    )}
                                                    data={{
                                                        revision: page.revision,
                                                    }}
                                                />
                                            )}
                                        </div>
                                    }
                                />
                            ))}
                        </DataList>
                    ) : pages.search ? (
                        <EmptyState
                            icon={SearchX}
                            title="No page matches the search"
                            action={
                                <Button variant="outline" asChild>
                                    <Link href={trash()}>Clear search</Link>
                                </Button>
                            }
                        />
                    ) : (
                        <EmptyState icon={Trash2} title="The trash is empty">
                            A deleted page waits here for {days} days.
                        </EmptyState>
                    )}

                    <Pagination list={pages} label="Deleted pages" />
                </div>
            </Page>
        </>
    );
}

Trash.layout = {
    breadcrumbs: [
        {
            title: 'Pages',
            href: index(),
        },
        {
            title: 'Trash',
            href: trash(),
        },
    ],
};
