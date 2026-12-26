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
import { t } from '@/lib/t';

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
            <Head title={t('Trash')} />

            <Page>
                <PageHeader
                    title={t('Trash')}
                    description={
                        pages.total > 0 &&
                        t(
                            'Each page is removed for good :days days after it was deleted.',
                            { days },
                        )
                    }
                />

                <div className="space-y-4">
                    {refused && <Refusal {...refused} />}

                    <ListCard
                        label={t('Deleted pages')}
                        search={
                            (pages.total > 0 || pages.search !== '') && (
                                <ListSearch
                                    list={pages}
                                    label={t('Search by title or path')}
                                />
                            )
                        }
                    >
                        {pages.data.length > 0 ? (
                            <DataTable
                                className={stacked}
                                columns={[
                                    { title: t('Page') },
                                    {
                                        title: t('Removed for good'),
                                        width: '20%',
                                    },
                                    {
                                        title: t('Actions'),
                                        width: '1%',
                                        hidden: true,
                                    },
                                ]}
                            >
                                {pages.data.map((page) => (
                                    <DataTableRow key={page.id}>
                                        <NameCell
                                            title={page.title}
                                            meta={
                                                page.published
                                                    ? t(
                                                          ':path, public again when restored',
                                                          { path: page.path },
                                                      )
                                                    : page.path
                                            }
                                        />
                                        <DataCell quiet>
                                            <span className="lg:hidden">
                                                {t('Removed for good')}{' '}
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
                                                            title: t(
                                                                '“:title” is still in the trash',
                                                                {
                                                                    title: page.title,
                                                                },
                                                            ),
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
                                                                aria-label={t(
                                                                    'Restore :title',
                                                                    {
                                                                        title: page.title,
                                                                    },
                                                                )}
                                                            >
                                                                {t('Restore')}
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
                                                                aria-label={t(
                                                                    'Delete for good: :title',
                                                                    {
                                                                        title: page.title,
                                                                    },
                                                                )}
                                                            >
                                                                {t(
                                                                    'Delete for good',
                                                                )}
                                                            </Button>
                                                        }
                                                        title={t(
                                                            'Delete “:title” for good?',
                                                            {
                                                                title: page.title,
                                                            },
                                                        )}
                                                        description={t(
                                                            'The page that was at :path, its content, its history and the redirects to it are removed. Nobody can bring them back.',
                                                            { path: page.path },
                                                        )}
                                                        confirmLabel={t(
                                                            'Delete for good',
                                                        )}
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
                                title={t('No page matches the search')}
                                action={
                                    <Button variant="outline" asChild>
                                        <Link href={trash()}>
                                            {t('Clear search')}
                                        </Link>
                                    </Button>
                                }
                            />
                        ) : (
                            <EmptyState
                                icon={Trash2}
                                title={t('The trash is empty')}
                            >
                                {t(
                                    'A deleted page waits here for :days days.',
                                    { days },
                                )}
                            </EmptyState>
                        )}
                    </ListCard>

                    <Pagination list={pages} label={t('Deleted pages')} />
                </div>
            </Page>
        </>
    );
}

Trash.layout = () => ({
    breadcrumbs: [
        {
            title: t('Pages'),
            href: index(),
        },
        {
            title: t('Trash'),
            href: trash(),
        },
    ],
});
