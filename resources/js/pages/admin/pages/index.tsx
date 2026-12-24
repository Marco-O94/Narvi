import { Head, Link, router } from '@inertiajs/react';
import {
    ExternalLink,
    FileText,
    GitCompare,
    Globe,
    GlobeLock,
    Languages,
    Pencil,
    SearchX,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';
import PageController from '@/actions/App/Http/Controllers/Admin/PageController';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { DataList, DataRow } from '@/components/data-list';
import { EmptyState } from '@/components/empty-state';
import { Page, PageHeader } from '@/components/page';
import { ListSearch, Pagination } from '@/components/pagination';
import { Refusal } from '@/components/refusal';
import { RelativeTime } from '@/components/relative-time';
import { RowMenu } from '@/components/row-menu';
import { StatusBadge } from '@/components/status-badge';
import { Toolbar } from '@/components/toolbar';
import { Button } from '@/components/ui/button';
import {
    DropdownMenuItem,
    DropdownMenuSeparator,
} from '@/components/ui/dropdown-menu';
import { languageName } from '@/lib/language';
import { create, edit, index, trash } from '@/routes/admin/pages';
import { show as proposal } from '@/routes/admin/pages/proposal';
import type { Paginated } from '@/types';

type PageItem = {
    id: number;
    title: string;
    path: string;
    published: boolean;
    /** An agent left a version of it for a person to accept. */
    proposed: boolean;
    /** Null on a site with one language. */
    language: string | null;
    versions: { id: number; language: string; published: boolean }[];
    revision: number;
    updatedAt: string;
};

type Refused = { title: string; errors: Record<string, string> };

/** After a conflict, which can be with a change of one's own: Back shows the list as it was before it. */
const refreshed = 'The list is now up to date: check the page, then try again.';

export default function Pages({ pages }: { pages: Paginated<PageItem> }) {
    const [refused, setRefused] = useState<Refused | null>(null);

    return (
        <>
            <Head title="Pages" />

            <Page>
                <PageHeader
                    title="Pages"
                    description="What visitors can open, and what is still a draft."
                    actions={
                        <>
                            <Button variant="ghost" asChild>
                                <Link href={trash()}>
                                    <Trash2 aria-hidden="true" />
                                    Trash
                                </Link>
                            </Button>
                            <Button asChild>
                                <Link href={create()}>New page</Link>
                            </Button>
                        </>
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
                                <PageRow
                                    key={page.id}
                                    page={page}
                                    onRefused={setRefused}
                                />
                            ))}
                        </DataList>
                    ) : pages.search ? (
                        <EmptyState
                            icon={SearchX}
                            title="No page matches the search"
                            action={
                                <Button variant="outline" asChild>
                                    <Link href={index()}>Clear search</Link>
                                </Button>
                            }
                        />
                    ) : (
                        <EmptyState
                            icon={FileText}
                            title="No pages yet"
                            action={
                                <Button variant="outline" asChild>
                                    <Link href={create()}>
                                        Create the first page
                                    </Link>
                                </Button>
                            }
                        >
                            A new page is a draft until you publish it.
                        </EmptyState>
                    )}

                    <Pagination list={pages} label="Pages" />
                </div>
            </Page>
        </>
    );
}

function PageRow({
    page,
    onRefused,
}: {
    page: PageItem;
    onRefused: (refused: Refused | null) => void;
}) {
    const [asking, setAsking] = useState<'unpublish' | 'delete' | null>(null);

    const publish = () =>
        router.visit(PageController.publish(page.id), {
            data: { revision: page.revision },
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => onRefused(null),
            onError: ({ revision, ...others }) =>
                onRefused({
                    title: `“${page.title}” is still a draft`,
                    errors: revision
                        ? { revision: `${revision} ${refreshed}` }
                        : Object.fromEntries(
                              Object.entries(others).map(([place, message]) => [
                                  place,
                                  `${place}: ${message}`,
                              ]),
                          ),
                }),
        });

    const dialog = (name: typeof asking) => ({
        open: asking === name,
        onOpenChange: (open: boolean) => setAsking(open ? name : null),
        data: { revision: page.revision },
        conflictHint: refreshed,
    });

    return (
        <>
            <DataRow
                title={<Link href={edit(page.id)}>{page.title}</Link>}
                meta={
                    <>
                        <span className="mr-3 wrap-anywhere">{page.path}</span>{' '}
                        {page.language && (
                            <span className="mr-3">
                                {[
                                    languageName(page.language),
                                    ...page.versions.map(
                                        ({ language, published }) =>
                                            `also in ${languageName(language)}${published ? '' : ' (draft)'}`,
                                    ),
                                ].join(', ')}
                            </span>
                        )}{' '}
                        Updated <RelativeTime date={page.updatedAt} />
                        {page.proposed && '. A proposed version waits for you'}
                    </>
                }
                actions={
                    <>
                        <StatusBadge
                            tone={page.published ? 'positive' : 'neutral'}
                        >
                            {page.published ? 'Published' : 'Draft'}
                        </StatusBadge>
                        <RowMenu label={`Actions for ${page.title}`}>
                            <DropdownMenuItem asChild>
                                <Link href={edit(page.id)}>
                                    <Pencil aria-hidden="true" />
                                    Edit
                                </Link>
                            </DropdownMenuItem>
                            {page.versions.map(({ id, language }) => (
                                <DropdownMenuItem key={id} asChild>
                                    <Link href={edit(id)}>
                                        <Languages aria-hidden="true" />
                                        Edit in {languageName(language)}
                                    </Link>
                                </DropdownMenuItem>
                            ))}
                            {page.proposed && (
                                <DropdownMenuItem asChild>
                                    <Link href={proposal(page.id)}>
                                        <GitCompare aria-hidden="true" />
                                        Review the proposed version
                                    </Link>
                                </DropdownMenuItem>
                            )}
                            {page.published ? (
                                <>
                                    <DropdownMenuItem asChild>
                                        <a
                                            href={page.path}
                                            target="_blank"
                                            rel="noreferrer"
                                        >
                                            <ExternalLink aria-hidden="true" />
                                            View
                                            <span className="sr-only">
                                                {' '}
                                                (new tab)
                                            </span>
                                        </a>
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        onSelect={() => setAsking('unpublish')}
                                    >
                                        <GlobeLock aria-hidden="true" />
                                        Unpublish
                                    </DropdownMenuItem>
                                </>
                            ) : (
                                <DropdownMenuItem onSelect={publish}>
                                    <Globe aria-hidden="true" />
                                    Publish
                                </DropdownMenuItem>
                            )}
                            <DropdownMenuSeparator />
                            <DropdownMenuItem
                                variant="destructive"
                                onSelect={() => setAsking('delete')}
                            >
                                <Trash2 aria-hidden="true" />
                                Delete
                            </DropdownMenuItem>
                        </RowMenu>
                    </>
                }
            />
            <ConfirmDialog
                {...dialog('unpublish')}
                title={`Unpublish “${page.title}”?`}
                description={`Visitors who open ${page.path} get “not found”. The page stays here as a draft, and you can publish it again.`}
                confirmLabel="Unpublish page"
                tone="default"
                form={{
                    ...PageController.unpublish.form(page.id),
                    onSuccess: () => onRefused(null),
                }}
            />
            <ConfirmDialog
                {...dialog('delete')}
                title={`Delete “${page.title}”?`}
                description={`The page at ${page.path} goes to the trash: visitors stop seeing it, and another page can take its path. You can restore it from there for 30 days.`}
                confirmLabel="Delete page"
                form={{
                    ...PageController.destroy.form(page.id),
                    onSuccess: () => onRefused(null),
                }}
            />
        </>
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
