import { Form, Head, Link } from '@inertiajs/react';
import PageController from '@/actions/App/Http/Controllers/Admin/PageController';
import InputError from '@/components/input-error';
import { AnimatedItem, AnimatedList } from '@/components/motion';
import { ListSearch, Pagination } from '@/components/pagination';
import { Badge } from '@/components/ui/badge';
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
import { create, edit, index, trash } from '@/routes/admin/pages';
import type { Paginated } from '@/types';

type PageRow = {
    id: number;
    title: string;
    path: string;
    published: boolean;
    revision: number;
    updatedAt: string;
};

/** After a conflict, which can be with a change of one's own: Back shows the list as it was before it. */
const refreshed = 'The list is now up to date: check the page, then try again.';

export default function Pages({ pages }: { pages: Paginated<PageRow> }) {
    return (
        <>
            <Head title="Pages" />

            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h1 className="text-xl font-semibold tracking-tight">
                        Pages
                    </h1>
                    <div className="flex flex-wrap gap-2">
                        <Button variant="outline" asChild>
                            <Link href={trash()}>Trash</Link>
                        </Button>
                        <Button asChild>
                            <Link href={create()}>New page</Link>
                        </Button>
                    </div>
                </div>

                <ListSearch list={pages} label="Search by title or path" />

                {pages.data.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        {pages.search
                            ? 'No page matches the search.'
                            : 'No pages yet. A new page is a draft until you publish it.'}
                    </p>
                ) : (
                    <AnimatedList className="divide-y rounded-lg border">
                        {pages.data.map((page) => (
                            <AnimatedItem
                                key={page.id}
                                className="flex flex-wrap items-center justify-between gap-3 p-4"
                            >
                                <div className="min-w-0">
                                    <p className="flex flex-wrap items-center gap-2 font-medium">
                                        <Link
                                            href={edit(page.id)}
                                            className="truncate underline-offset-4 hover:underline"
                                        >
                                            {page.title}
                                        </Link>
                                        <Badge
                                            variant={
                                                page.published
                                                    ? 'default'
                                                    : 'secondary'
                                            }
                                        >
                                            {page.published
                                                ? 'Published'
                                                : 'Draft'}
                                        </Badge>
                                    </p>
                                    <p className="truncate text-sm text-muted-foreground">
                                        {page.path}, updated{' '}
                                        <time dateTime={page.updatedAt}>
                                            {new Date(
                                                page.updatedAt,
                                            ).toLocaleString()}
                                        </time>
                                    </p>
                                </div>

                                <div className="flex flex-wrap gap-2">
                                    {page.published && (
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            asChild
                                        >
                                            <a
                                                href={page.path}
                                                target="_blank"
                                                rel="noreferrer"
                                                aria-label={`View ${page.title} (new tab)`}
                                            >
                                                View
                                            </a>
                                        </Button>
                                    )}
                                    <Form
                                        {...(page.published
                                            ? PageController.unpublish.form(
                                                  page.id,
                                              )
                                            : PageController.publish.form(
                                                  page.id,
                                              ))}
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
                                                    aria-label={`${page.published ? 'Unpublish' : 'Publish'} ${page.title}`}
                                                >
                                                    {page.published
                                                        ? 'Unpublish'
                                                        : 'Publish'}
                                                </Button>
                                                <div role="alert">
                                                    {Object.entries(errors).map(
                                                        ([place, message]) => (
                                                            <InputError
                                                                key={place}
                                                                message={
                                                                    place ===
                                                                    'revision'
                                                                        ? `${message} ${refreshed}`
                                                                        : `${place}: ${message}`
                                                                }
                                                            />
                                                        ),
                                                    )}
                                                </div>
                                            </>
                                        )}
                                    </Form>
                                    <DeletePage page={page} />
                                </div>
                            </AnimatedItem>
                        ))}
                    </AnimatedList>
                )}

                <Pagination list={pages} label="Pages" />
            </div>
        </>
    );
}

function DeletePage({ page }: { page: PageRow }) {
    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button
                    size="sm"
                    variant="ghost"
                    aria-label={`Delete ${page.title}`}
                >
                    Delete
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>Delete “{page.title}”?</DialogTitle>
                <DialogDescription>
                    The page at {page.path} goes to the trash: visitors stop
                    seeing it, and another page can take its path. You can
                    restore it from there for 30 days.
                </DialogDescription>
                <DialogFooter className="gap-2">
                    <DialogClose asChild>
                        <Button variant="secondary">Cancel</Button>
                    </DialogClose>
                    <Form
                        {...PageController.destroy.form(page.id)}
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
                                    variant="destructive"
                                    disabled={processing}
                                >
                                    Delete page
                                </Button>
                                <div role="alert">
                                    <InputError
                                        message={
                                            errors.revision &&
                                            `${errors.revision} ${refreshed}`
                                        }
                                    />
                                </div>
                            </>
                        )}
                    </Form>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

Pages.layout = {
    breadcrumbs: [
        {
            title: 'Pages',
            href: index(),
        },
    ],
};
