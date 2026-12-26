import { Head, Link } from '@inertiajs/react';
import { PenLine, Pencil, SearchX, Trash2 } from 'lucide-react';
import { useState } from 'react';
import {
    DataCell,
    DataTable,
    DataTableRow,
    ListCard,
    NameCell,
} from '@/components/data-table';
import { EmptyState } from '@/components/empty-state';
import { Page, PageHeader } from '@/components/page';
import { ListSearch, Pagination } from '@/components/pagination';
import { RowMenu } from '@/components/row-menu';
import { Button } from '@/components/ui/button';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { msg, t } from '@/lib/t';
import type { Paginated } from '@/types';
import { Face } from './author-preview';
import { DeleteAuthor } from './delete-author';

type Author = {
    id: number;
    name: string;
    role: string | null;
    organization: boolean;
    picture: string | null;
    /** How many name them as author or reviewer, drafts included. */
    articles: number;
    missing: (keyof typeof parts)[];
    editUrl: string;
};

/** What visitors would read of them, and nobody wrote. */
const parts = {
    picture: msg('picture'),
    role: msg('role'),
    about: msg('what they know'),
};

const address = '/admin/articles/authors';

export default function Authors({ authors }: { authors: Paginated<Author> }) {
    return (
        <>
            <Head title={t('Authors')} />

            <Page>
                <PageHeader
                    title={t('Authors')}
                    description={t('They need no account in this panel.')}
                    actions={
                        <Button asChild>
                            <Link href={`${address}/create`}>
                                {t('Add author')}
                            </Link>
                        </Button>
                    }
                />

                <div className="space-y-4">
                    <ListCard
                        label={t('Authors')}
                        search={
                            <ListSearch
                                list={authors}
                                label={t('Search by name or role')}
                            />
                        }
                    >
                        {authors.data.length > 0 ? (
                            <DataTable
                                className="min-w-150"
                                columns={[
                                    { title: t('Author'), width: '46%' },
                                    {
                                        title: t('Articles'),
                                        width: '14%',
                                        numeric: true,
                                    },
                                    {
                                        title: t('Still to write'),
                                        width: '34%',
                                    },
                                    {
                                        title: t('Actions'),
                                        width: '6%',
                                        hidden: true,
                                    },
                                ]}
                            >
                                {authors.data.map((author) => (
                                    <AuthorRow
                                        key={author.id}
                                        author={author}
                                    />
                                ))}
                            </DataTable>
                        ) : authors.search ? (
                            <EmptyState
                                icon={SearchX}
                                title={t('No author matches “:search”', {
                                    search: authors.search,
                                })}
                                action={
                                    <Button variant="outline" asChild>
                                        <Link href={address}>
                                            {t('Clear search')}
                                        </Link>
                                    </Button>
                                }
                            />
                        ) : (
                            <EmptyState
                                icon={PenLine}
                                title={t('No authors yet')}
                            >
                                {t(
                                    'Add the people who write, or your organization for texts that nobody signs. Then choose one in the Page tab of an article.',
                                )}
                            </EmptyState>
                        )}
                    </ListCard>

                    <Pagination list={authors} label={t('Authors')} />
                </div>
            </Page>
        </>
    );
}

function AuthorRow({ author }: { author: Author }) {
    const [deleting, setDeleting] = useState(false);
    const missing = author.missing.map((part) => t(parts[part])).join(', ');

    return (
        <DataTableRow>
            <NameCell
                picture={
                    <Face
                        kind={author.organization ? 'organization' : 'person'}
                        picture={author.picture ?? ''}
                        className="size-10"
                    />
                }
                title={<Link href={author.editUrl}>{author.name}</Link>}
                meta={
                    author.role ??
                    (author.organization ? t('Organization') : undefined)
                }
            />
            <DataCell numeric>{author.articles}</DataCell>
            <DataCell quiet>
                {missing && missing[0].toUpperCase() + missing.slice(1)}
            </DataCell>
            <DataCell className="px-2">
                <RowMenu label={t('Actions for :name', { name: author.name })}>
                    <DropdownMenuItem asChild>
                        <Link href={author.editUrl}>
                            <Pencil aria-hidden="true" />
                            {t('Edit')}
                        </Link>
                    </DropdownMenuItem>
                    <DropdownMenuItem
                        variant="destructive"
                        onSelect={() => setDeleting(true)}
                    >
                        <Trash2 aria-hidden="true" />
                        {t('Delete author')}
                    </DropdownMenuItem>
                </RowMenu>
                <DeleteAuthor
                    id={author.id}
                    name={author.name}
                    articles={author.articles}
                    open={deleting}
                    onOpenChange={setDeleting}
                />
            </DataCell>
        </DataTableRow>
    );
}

Authors.layout = () => ({
    breadcrumbs: [{ title: t('Authors'), href: address }],
});
