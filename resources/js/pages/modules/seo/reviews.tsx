import { Form, Head, Link } from '@inertiajs/react';
import { CalendarCheck, SearchX } from 'lucide-react';
import { useState } from 'react';
import { DataList, DataRow } from '@/components/data-list';
import { EmptyState } from '@/components/empty-state';
import { FieldRow } from '@/components/field-row';
import { Page, PageHeader } from '@/components/page';
import { ListSearch, Pagination } from '@/components/pagination';
import { StatusBadge } from '@/components/status-badge';
import { Toolbar } from '@/components/toolbar';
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

/** A day has no time zone: the one of the browser could show the day before. */
const written = (day: string) =>
    new Date(day).toLocaleDateString('en', {
        dateStyle: 'long',
        timeZone: 'UTC',
    });

export default function Reviews({
    pages,
    suggestion,
    tomorrow,
}: {
    pages: Paginated<ReviewedPage>;
    /** The day that the form proposes. */
    suggestion: string;
    tomorrow: string;
}) {
    return (
        <>
            <Head title="Pages to check" />

            <Page>
                <PageHeader
                    title="Pages to check"
                    description="Give a date to a page with prices, times or a season, and the dashboard tells you when to look at it again. Visitors and search engines do not see this date."
                />

                <div className="space-y-4">
                    <Toolbar>
                        <ListSearch
                            list={pages}
                            label="Search by title or path"
                        />
                    </Toolbar>

                    {pages.data.length > 0 ? (
                        <DataList>
                            {pages.data.map((page) => (
                                <DataRow
                                    key={page.id}
                                    title={
                                        <Link href={page.editUrl}>
                                            {page.title}
                                        </Link>
                                    }
                                    meta={[
                                        page.path,
                                        !page.published && 'draft',
                                        page.checkBy &&
                                            `check again by ${written(page.checkBy)}`,
                                    ]
                                        .filter(Boolean)
                                        .join(', ')}
                                    actions={
                                        <>
                                            {page.due && (
                                                <StatusBadge tone="warning">
                                                    Due
                                                </StatusBadge>
                                            )}
                                            <DateDialog
                                                page={page}
                                                suggestion={suggestion}
                                                tomorrow={tomorrow}
                                            />
                                        </>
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
                                    <Link href={address}>Clear search</Link>
                                </Button>
                            }
                        />
                    ) : (
                        <EmptyState icon={CalendarCheck} title="No pages yet" />
                    )}

                    <Pagination list={pages} label="Pages" />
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
    const label = page.due
        ? 'Still right'
        : page.checkBy
          ? 'Change date'
          : 'Set date';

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
                        ? `Is “${page.title}” still right?`
                        : `Check “${page.title}” again`}
                </DialogTitle>
                <DialogDescription>
                    Only this date changes. The page and its dates stay as they
                    are.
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
                                label="Check again by"
                                error={errors.check_by}
                                hint={
                                    page.checkBy
                                        ? 'Leave it empty to stop checking this page.'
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
                                        Cancel
                                    </Button>
                                </DialogClose>
                                <Button disabled={processing}>
                                    {page.due ? 'Still right' : 'Save date'}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

Reviews.layout = {
    breadcrumbs: [{ title: 'Pages to check', href: address }],
};
