import { Head, Link, router } from '@inertiajs/react';
import { CalendarCheck, SearchX } from 'lucide-react';
import { useState } from 'react';
import {
    DataCell,
    DataTable,
    DataTableRow,
    ListCard,
    NameCell,
    stacked,
} from '@/components/data-table';
import { EmptyState } from '@/components/empty-state';
import { FieldRow } from '@/components/field-row';
import { Form } from '@/components/form';
import { Page, PageHeader } from '@/components/page';
import { ListSearch, Pagination } from '@/components/pagination';
import { SectionNav } from '@/components/section-nav';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { language, msg, t } from '@/lib/t';
import { cn } from '@/lib/utils';
import type { Paginated } from '@/types';

export type ReviewedPage = {
    id: number;
    title: string;
    path: string;
    published: boolean;
    /** As YYYY-MM-DD. */
    checkBy: string | null;
    due: boolean;
    editUrl: string;
    updateUrl: string;
};

const address = '/admin/seo/reviews';

const views = [
    ['due', msg('Due')],
    ['later', msg('Later')],
    ['none', msg('No date')],
] as const;

type View = (typeof views)[number][0];

const nothing: Record<View, [title: string, text?: string]> = {
    due: [
        msg('No page is due'),
        msg(
            'Under “No date”, choose a day for a page with prices, times or a season.',
        ),
    ],
    later: [
        msg('No page has a date to come'),
        msg('Give one under “No date”.'),
    ],
    none: [msg('No page without a date')],
};

/** A day has no time zone: the one of the browser could show the day before. */
const written = (day: string) =>
    new Date(day).toLocaleDateString(language(), {
        dateStyle: 'medium',
        timeZone: 'UTC',
    });

export default function Reviews({
    pages,
    view,
    counts,
    suggestion,
    tomorrow,
}: {
    pages: Paginated<ReviewedPage>;
    view: View;
    counts: Record<View, number>;
    /** The day that the form proposes. */
    suggestion: string;
    tomorrow: string;
}) {
    return (
        <>
            <Head title={t('Page reviews')} />

            <Page>
                <PageHeader
                    title={t('Page reviews')}
                    description={t(
                        'The dashboard tells you when a page is due. Visitors and search engines do not see the date.',
                    )}
                />

                <div className="space-y-4">
                    <ListCard
                        label={t('Page reviews')}
                        views={
                            <SectionNav
                                label={t('Views of the pages')}
                                value={view}
                                items={views.map(([id, title]) => ({
                                    id,
                                    title: t(title),
                                    count: counts[id],
                                }))}
                                onSelect={(id) =>
                                    router.get(
                                        address,
                                        {
                                            view: id,
                                            ...(pages.search && {
                                                search: pages.search,
                                            }),
                                        },
                                        {
                                            preserveScroll: true,
                                            preserveState: true,
                                        },
                                    )
                                }
                            />
                        }
                        search={
                            <ListSearch
                                list={pages}
                                label={t('Search by title or path')}
                                filters={{ view }}
                            />
                        }
                    >
                        {pages.data.length > 0 ? (
                            <DataTable
                                className={cn(
                                    'min-w-150',
                                    stacked,
                                    'max-lg:min-w-0',
                                )}
                                columns={[
                                    { title: t('Page'), width: '56%' },
                                    {
                                        title: t('Check again by'),
                                        width: '24%',
                                    },
                                    {
                                        title: t('Actions'),
                                        width: '20%',
                                        hidden: true,
                                    },
                                ]}
                            >
                                {pages.data.map((page) => (
                                    <DataTableRow key={page.id}>
                                        <NameCell
                                            title={
                                                <Link href={page.editUrl}>
                                                    {page.title}
                                                </Link>
                                            }
                                            meta={
                                                <span className="wrap-anywhere">
                                                    {page.path}
                                                    {!page.published &&
                                                        `, ${t('draft')}`}
                                                </span>
                                            }
                                        />
                                        <DataCell
                                            alert={page.due}
                                            className="tabular-nums max-lg:empty:hidden"
                                        >
                                            {page.checkBy &&
                                                written(page.checkBy)}
                                        </DataCell>
                                        <DataCell className="text-right max-lg:ml-auto">
                                            <DateDialog
                                                page={page}
                                                suggestion={suggestion}
                                                tomorrow={tomorrow}
                                            />
                                        </DataCell>
                                    </DataTableRow>
                                ))}
                            </DataTable>
                        ) : pages.search ? (
                            <EmptyState
                                icon={SearchX}
                                title={t('No page matches “:search” here', {
                                    search: pages.search,
                                })}
                                action={
                                    <Button variant="outline" asChild>
                                        <Link href={address} data={{ view }}>
                                            {t('Clear search')}
                                        </Link>
                                    </Button>
                                }
                            >
                                {t('It may be in another view.')}
                            </EmptyState>
                        ) : (
                            <EmptyState
                                icon={CalendarCheck}
                                title={t(nothing[view][0])}
                            >
                                {nothing[view][1] && t(nothing[view][1])}
                            </EmptyState>
                        )}
                    </ListCard>

                    <Pagination list={pages} label={t('Pages')} />
                </div>
            </Page>
        </>
    );
}

function DateDialog({
    page,
    suggestion,
    tomorrow,
}: {
    page: ReviewedPage;
    suggestion: string;
    tomorrow: string;
}) {
    const [open, setOpen] = useState(false);
    const label = t(
        page.due ? 'Still right' : page.checkBy ? 'Change date' : 'Set date',
    );

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button
                    size="sm"
                    variant="outline"
                    aria-label={`${label}: ${page.title}`}
                >
                    {label}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>
                    {page.due
                        ? t('Is “:title” still right?', { title: page.title })
                        : t('Check “:title” again', { title: page.title })}
                </DialogTitle>
                <DialogDescription>
                    {t('The page itself does not change.')}
                </DialogDescription>
                <Form
                    action={page.updateUrl}
                    method="put"
                    options={{ preserveScroll: true }}
                    onSuccess={() => setOpen(false)}
                    noValidate
                    className="space-y-5"
                >
                    {({ processing, errors }) => (
                        <>
                            <FieldRow
                                id="check-by"
                                label={t('Check again by')}
                                error={errors.check_by}
                                hint={
                                    page.checkBy
                                        ? t(
                                              'Leave it empty to stop checking this page.',
                                          )
                                        : undefined
                                }
                            >
                                {(control) => (
                                    <Input
                                        {...control}
                                        type="date"
                                        name="check_by"
                                        min={tomorrow}
                                        defaultValue={
                                            page.due || !page.checkBy
                                                ? suggestion
                                                : page.checkBy
                                        }
                                    />
                                )}
                            </FieldRow>
                            <DialogFooter>
                                <DialogClose asChild>
                                    <Button type="button" variant="outline">
                                        {t('Cancel')}
                                    </Button>
                                </DialogClose>
                                <Button disabled={processing}>
                                    {t(page.due ? 'Still right' : 'Save date')}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

Reviews.layout = () => ({
    breadcrumbs: [{ title: t('Page reviews'), href: address }],
});
