import { Head, Link, usePage } from '@inertiajs/react';
import { SearchX, Trash2 } from 'lucide-react';
import type { ComponentProps } from 'react';
import PageController from '@/actions/App/Http/Controllers/Admin/PageController';
import { ConfirmDialog } from '@/components/confirm-dialog';
import {
    DataCell,
    DataTable,
    DataTableRow,
    ListCard,
    NameCell,
    stacked,
} from '@/components/data-table';
import { EmptyState } from '@/components/empty-state';
import { Form } from '@/components/form';
import { Page, PageHeader } from '@/components/page';
import { ListSearch, Pagination } from '@/components/pagination';
import { Refusal } from '@/components/refusal';
import { RelativeTime } from '@/components/relative-time';
import { Button } from '@/components/ui/button';
import { useLastResult } from '@/hooks/use-last-result';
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
    const [refused, setRefused] =
        useLastResult<ComponentProps<typeof Refusal>>();

    return (
        <>
            <Head title="Trash" />

            <Page>
                <PageHeader
                    title="Trash"
                    description={
                        pages.total > 0 &&
                        `Each page is removed for good ${days} days after it was deleted.`
                    }
                />

                <div className="space-y-4">
                    {refused && <Refusal {...refused} />}

                    <ListCard
                        label="Deleted pages"
                        search={
                            (pages.total > 0 || pages.search !== '') && (
                                <ListSearch
                                    list={pages}
                                    label="Search by title or path"
                                />
                            )
                        }
                    >
                        {pages.data.length > 0 ? (
                            <DataTable
                                className={stacked}
                                columns={[
                                    { title: 'Page' },
                                    { title: 'Removed for good', width: '20%' },
                                    {
                                        title: 'Actions',
                                        width: '1%',
                                        hidden: true,
                                    },
                                ]}
                            >
                                {pages.data.map((page) => (
                                    <DataTableRow key={page.id}>
                                        <NameCell
                                            title={page.title}
                                            meta={`${page.path}${page.published ? ', public again when restored' : ''}`}
                                        />
                                        <DataCell quiet>
                                            <span className="lg:hidden">
                                                Removed for good{' '}
                                            </span>
                                            <RelativeTime
                                                date={after(
                                                    page.deletedAt,
                                                    days,
                                                )}
                                            />
                                        </DataCell>
                                        <DataCell>
                                            <div className="flex items-center gap-2 lg:justify-end">
                                                <Form
                                                    {...PageController.recover.form(
                                                        page.id,
                                                    )}
                                                    options={{
                                                        preserveScroll: true,
                                                    }}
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
                                                            revision:
                                                                page.revision,
                                                        }}
                                                    />
                                                )}
                                            </div>
                                        </DataCell>
                                    </DataTableRow>
                                ))}
                            </DataTable>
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
                            <EmptyState
                                icon={Trash2}
                                title="The trash is empty"
                            >
                                A deleted page waits here for {days} days.
                            </EmptyState>
                        )}
                    </ListCard>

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
