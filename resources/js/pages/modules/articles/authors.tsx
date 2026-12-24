import { Head, Link } from '@inertiajs/react';
import { Building2, PenLine, SearchX, UserRound } from 'lucide-react';
import { DataList, DataRow } from '@/components/data-list';
import { EmptyState } from '@/components/empty-state';
import { Page, PageHeader } from '@/components/page';
import { ListSearch, Pagination } from '@/components/pagination';
import { Toolbar } from '@/components/toolbar';
import { Button } from '@/components/ui/button';
import type { Paginated } from '@/types';

type Author = {
    id: number;
    name: string;
    role: string | null;
    organization: boolean;
    picture: string | null;
    editUrl: string;
};

const address = '/admin/articles/authors';

export default function Authors({ authors }: { authors: Paginated<Author> }) {
    const add = (
        <Button asChild>
            <Link href={`${address}/create`}>Add author</Link>
        </Button>
    );

    return (
        <>
            <Head title="Authors" />

            <Page>
                <PageHeader
                    title="Authors"
                    description="Who signs your articles. They are not users of this panel, and need no account."
                    actions={add}
                />

                <div className="space-y-4">
                    <Toolbar>
                        <ListSearch
                            list={authors}
                            label="Search by name or role"
                        />
                    </Toolbar>

                    {authors.data.length > 0 ? (
                        <DataList>
                            {authors.data.map((author) => {
                                const Icon = author.organization
                                    ? Building2
                                    : UserRound;

                                return (
                                    <DataRow
                                        key={author.id}
                                        leading={
                                            author.picture ? (
                                                <img
                                                    src={author.picture}
                                                    alt=""
                                                    className="size-10 rounded-full bg-muted object-cover"
                                                />
                                            ) : (
                                                <span className="flex size-10 items-center justify-center rounded-full bg-muted text-muted-foreground">
                                                    <Icon
                                                        aria-hidden="true"
                                                        className="size-5"
                                                    />
                                                </span>
                                            )
                                        }
                                        title={
                                            <Link href={author.editUrl}>
                                                {author.name}
                                            </Link>
                                        }
                                        meta={
                                            author.role ??
                                            (author.organization
                                                ? 'Organization'
                                                : undefined)
                                        }
                                    />
                                );
                            })}
                        </DataList>
                    ) : authors.search ? (
                        <EmptyState
                            icon={SearchX}
                            title="No author matches the search"
                            action={
                                <Button variant="outline" asChild>
                                    <Link href={address}>Clear search</Link>
                                </Button>
                            }
                        />
                    ) : (
                        <EmptyState icon={PenLine} title="No authors yet">
                            Add the people who write, or your organization for
                            texts that nobody signs. Then choose one in the Page
                            tab of an article.
                        </EmptyState>
                    )}

                    <Pagination list={authors} label="Authors" />
                </div>
            </Page>
        </>
    );
}

Authors.layout = {
    breadcrumbs: [{ title: 'Authors', href: address }],
};
