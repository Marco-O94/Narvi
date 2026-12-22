import { Form, Head, usePage } from '@inertiajs/react';
import PageController from '@/actions/App/Http/Controllers/Admin/PageController';
import { AnimatedItem, AnimatedList } from '@/components/motion';
import { ListSearch, Pagination } from '@/components/pagination';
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
import { Violations } from '@/components/violations';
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

export default function Trash({
    pages,
    days,
}: {
    pages: Paginated<DeletedPage>;
    days: number;
}) {
    const { auth } = usePage().props;

    return (
        <>
            <Head title="Trash" />

            <div className="space-y-6 p-4">
                <div className="space-y-2">
                    <h1 className="text-xl font-semibold tracking-tight">
                        Trash
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Visitors cannot see these pages, and another page can
                        take their path. Each is removed for good {days} days
                        after it was deleted.
                    </p>
                </div>

                <ListSearch list={pages} label="Search by title or path" />

                {pages.data.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        {pages.search
                            ? 'No page matches the search.'
                            : 'The trash is empty.'}
                    </p>
                ) : (
                    <AnimatedList className="divide-y rounded-lg border">
                        {pages.data.map((page) => (
                            <AnimatedItem
                                key={page.id}
                                className="flex flex-wrap items-center justify-between gap-3 p-4"
                            >
                                <div className="min-w-0">
                                    <p className="truncate font-medium">
                                        {page.title}
                                    </p>
                                    <p className="truncate text-sm text-muted-foreground">
                                        {page.path}, deleted{' '}
                                        <time dateTime={page.deletedAt}>
                                            {new Date(
                                                page.deletedAt,
                                            ).toLocaleString()}
                                        </time>
                                        {page.published &&
                                            ', public again when restored'}
                                    </p>
                                </div>

                                <div className="flex flex-wrap gap-2">
                                    <Form
                                        {...PageController.recover.form(
                                            page.id,
                                        )}
                                        options={{ preserveScroll: true }}
                                    >
                                        {({ processing, errors }) => (
                                            <>
                                                <input
                                                    type="hidden"
                                                    name="revision"
                                                    value={page.revision}
                                                />
                                                <Button
                                                    disabled={processing}
                                                    size="sm"
                                                    variant="outline"
                                                    aria-label={`Restore ${page.title}`}
                                                >
                                                    Restore
                                                </Button>
                                                <Violations
                                                    title="Not restored."
                                                    errors={errors}
                                                />
                                            </>
                                        )}
                                    </Form>
                                    {auth.user.is_admin && (
                                        <PurgePage page={page} />
                                    )}
                                </div>
                            </AnimatedItem>
                        ))}
                    </AnimatedList>
                )}

                <Pagination list={pages} label="Deleted pages" />
            </div>
        </>
    );
}

function PurgePage({ page }: { page: DeletedPage }) {
    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button
                    size="sm"
                    variant="ghost"
                    aria-label={`Delete for good: ${page.title}`}
                >
                    Delete for good
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>Delete “{page.title}” for good?</DialogTitle>
                <DialogDescription>
                    The page that was at {page.path}, its content, its history
                    and the redirects to it are removed. Nobody can bring them
                    back.
                </DialogDescription>
                <Form
                    {...PageController.purge.form(page.id)}
                    options={{ preserveScroll: true }}
                >
                    {({ processing, errors }) => (
                        <>
                            <input
                                type="hidden"
                                name="revision"
                                value={page.revision}
                            />
                            <Violations title="Not deleted." errors={errors} />
                            <DialogFooter className="mt-4 gap-2">
                                <DialogClose asChild>
                                    <Button type="button" variant="secondary">
                                        Cancel
                                    </Button>
                                </DialogClose>
                                <Button
                                    variant="destructive"
                                    disabled={processing}
                                >
                                    Delete for good
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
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
