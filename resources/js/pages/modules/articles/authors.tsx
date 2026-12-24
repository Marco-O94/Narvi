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
    picture: 'picture',
    role: 'role',
    about: 'what they know',
};

const address = '/admin/articles/authors';

export default function Authors({ authors }: { authors: Paginated<Author> }) {
    return (
        <>
            <Head title="Authors" />

            <Page>
                <PageHeader
                    title="Authors"
                    description="Who signs your articles. They are not users of this panel, and need no account."
                    actions={
                        <Button asChild>
                            <Link href={`${address}/create`}>Add author</Link>
                        </Button>
                    }
                />

                <div className="space-y-4">
                    <ListCard
                        label="Authors"
                        search={
                            <ListSearch
                                list={authors}
                                label="Search by name or role"
                            />
                        }
                    >
                        {authors.data.length > 0 ? (
                            <DataTable
                                className="min-w-150"
                                columns={[
                                    { title: 'Author', width: '46%' },
                                    {
                                        title: 'Articles',
                                        width: '14%',
                                        numeric: true,
                                    },
                                    { title: 'Still to write', width: '34%' },
                                    {
                                        title: 'Actions',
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
                                title={`No author matches “${authors.search}”`}
                                action={
                                    <Button variant="outline" asChild>
                                        <Link href={address}>Clear search</Link>
                                    </Button>
                                }
                            />
                        ) : (
                            <EmptyState
                                icon={PenLine}
                                title="No authors yet"
                                action={
                                    <Button variant="outline" asChild>
                                        <Link href={`${address}/create`}>
                                            Add author
                                        </Link>
                                    </Button>
                                }
                            >
                                Add the people who write, or your organization
                                for texts that nobody signs. Then choose one in
                                the Page tab of an article.
                            </EmptyState>
                        )}
                    </ListCard>

                    <Pagination list={authors} label="Authors" />
                </div>
            </Page>
        </>
    );
}

function AuthorRow({ author }: { author: Author }) {
    const [deleting, setDeleting] = useState(false);
    const missing = author.missing.map((part) => parts[part]).join(', ');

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
                    (author.organization ? 'Organization' : undefined)
                }
            />
            <DataCell numeric>{author.articles}</DataCell>
            <DataCell quiet>
                {missing
                    ? missing[0].toUpperCase() + missing.slice(1)
                    : 'Nothing'}
            </DataCell>
            <DataCell className="px-2">
                <RowMenu label={`Actions for ${author.name}`}>
                    <DropdownMenuItem asChild>
                        <Link href={author.editUrl}>
                            <Pencil aria-hidden="true" />
                            Edit
                        </Link>
                    </DropdownMenuItem>
                    <DropdownMenuItem
                        variant="destructive"
                        onSelect={() => setDeleting(true)}
                    >
                        <Trash2 aria-hidden="true" />
                        Delete author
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

Authors.layout = {
    breadcrumbs: [{ title: 'Authors', href: address }],
};
