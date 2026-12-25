import { Head, Link, useForm } from '@inertiajs/react';
import { Newspaper, Plus, SearchX } from 'lucide-react';
import { useRef, useState } from 'react';
import { opener } from '@/components/confirm-dialog';
import {
    DataCell,
    DataTable,
    DataTableRow,
    ListCard,
    NameCell,
} from '@/components/data-table';
import { EmptyState } from '@/components/empty-state';
import { FieldRow } from '@/components/field-row';
import { Page, PageHeader } from '@/components/page';
import { ListSearch, Pagination } from '@/components/pagination';
import { SaveErrors } from '@/components/save-errors';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { languageName } from '@/lib/language';
import { edit } from '@/routes/admin/pages';
import type { Paginated } from '@/types';
import { CategoriesField, PersonField, written } from './article-fields';
import type { Named } from './article-fields';

type Article = {
    /** Of its page. */
    id: number;
    title: string;
    path: string;
    language: string;
    published: boolean;
    /** An agent left a version of the page for a person to accept. */
    proposed: boolean;
    /** As YYYY-MM-DD. */
    publishedOn: string | null;
    author: string | null;
    categories: string[];
};

type Choices = {
    /** Those of the site, its own first. */
    languages: string[];
    authors: Named[];
    categories: Named[];
};

const address = '/admin/articles';

export default function Articles({
    articles,
    ...choices
}: { articles: Paginated<Article> } & Choices) {
    const [adding, setAdding] = useState(false);
    const hasLanguages = choices.languages.length > 1;

    return (
        <>
            <Head title="Articles" />

            <Page>
                <PageHeader
                    title="Articles"
                    description="The pages that say who wrote them and when, drafts included."
                    actions={
                        <Button onClick={() => setAdding(true)}>
                            <Plus aria-hidden="true" />
                            New article
                        </Button>
                    }
                />

                <div className="space-y-4">
                    <ListCard
                        label="Articles"
                        search={
                            <ListSearch
                                list={articles}
                                label="Search by title or path"
                            />
                        }
                    >
                        {articles.data.length > 0 ? (
                            <DataTable
                                className="min-w-225"
                                columns={[
                                    {
                                        title: 'Article',
                                        width: hasLanguages ? '32%' : '38%',
                                    },
                                    { title: 'Author', width: '16%' },
                                    {
                                        title: 'Categories',
                                        width: hasLanguages ? '16%' : '20%',
                                    },
                                    ...(hasLanguages
                                        ? [{ title: 'Language', width: '10%' }]
                                        : []),
                                    { title: 'State', width: '14%' },
                                    { title: 'Published on', width: '12%' },
                                ]}
                            >
                                {articles.data.map((article) => (
                                    <DataTableRow key={article.id}>
                                        <NameCell
                                            title={
                                                <Link href={edit(article.id)}>
                                                    {article.title}
                                                </Link>
                                            }
                                            meta={article.path}
                                        />
                                        <DataCell
                                            quiet={article.author === null}
                                            className="wrap-anywhere"
                                        >
                                            {article.author ?? 'Nobody yet'}
                                        </DataCell>
                                        <DataCell
                                            quiet
                                            className="wrap-anywhere"
                                        >
                                            {article.categories.join(', ')}
                                        </DataCell>
                                        {hasLanguages && (
                                            <DataCell quiet>
                                                {languageName(article.language)}
                                            </DataCell>
                                        )}
                                        <DataCell>
                                            {article.proposed ? (
                                                <StatusBadge state="waits">
                                                    Version to check
                                                </StatusBadge>
                                            ) : (
                                                <StatusBadge
                                                    state={
                                                        article.published
                                                            ? 'done'
                                                            : 'draft'
                                                    }
                                                >
                                                    {article.published
                                                        ? 'Published'
                                                        : 'Draft'}
                                                </StatusBadge>
                                            )}
                                        </DataCell>
                                        <DataCell quiet>
                                            {article.publishedOn
                                                ? written(article.publishedOn)
                                                : 'Not yet'}
                                        </DataCell>
                                    </DataTableRow>
                                ))}
                            </DataTable>
                        ) : articles.search ? (
                            <EmptyState
                                icon={SearchX}
                                title={`No article matches “${articles.search}”`}
                                action={
                                    <Button variant="outline" asChild>
                                        <Link href={address}>Clear search</Link>
                                    </Button>
                                }
                            />
                        ) : (
                            <EmptyState
                                icon={Newspaper}
                                title="No articles yet"
                                action={
                                    <Button
                                        variant="outline"
                                        onClick={() => setAdding(true)}
                                    >
                                        Write the first article
                                    </Button>
                                }
                            >
                                An article is a page that says who wrote it and
                                when. A new one is a draft until you publish it.
                                A page you already have becomes one in the Page
                                tab of its builder, under Article.
                            </EmptyState>
                        )}
                    </ListCard>

                    <Pagination list={articles} label="Articles" />
                </div>
            </Page>

            <NewArticleDialog
                {...choices}
                open={adding}
                onOpenChange={setAdding}
            />
        </>
    );
}

function NewArticleDialog({
    open,
    onOpenChange,
    ...choices
}: Choices & { open: boolean; onOpenChange: (open: boolean) => void }) {
    const returnTo = useRef<HTMLElement | null>(null);

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                onOpenAutoFocus={() => {
                    returnTo.current = opener();
                }}
                onCloseAutoFocus={(event) => {
                    event.preventDefault();
                    returnTo.current?.focus();
                }}
            >
                <DialogTitle>New article</DialogTitle>
                <DialogDescription>
                    It starts as a draft, and opens in the builder for you to
                    write it.
                </DialogDescription>
                <NewArticleForm {...choices} />
            </DialogContent>
        </Dialog>
    );
}

/** The Latin letters that have no accent to take away. */
const letters: Record<string, string> = {
    ß: 'ss',
    æ: 'ae',
    œ: 'oe',
    ø: 'o',
    ł: 'l',
    đ: 'd',
    ð: 'd',
    þ: 'th',
    ı: 'i',
};

/** A path like those that a person writes. Nothing for a title without Latin letters or digits. */
const pathOf = (title: string, start: string) => {
    const name = title
        .normalize('NFD')
        .replace(/\p{M}/gu, '')
        .toLowerCase()
        .replace(/[ßæœøłđðþı]/g, (letter) => letters[letter])
        .replace(/[^a-z0-9]+/g, '-')
        .slice(0, 200)
        .replace(/^-|-$/g, '');

    return name && `${start}/articles/${name}`;
};

function NewArticleForm({ languages, authors, categories }: Choices) {
    const form = useForm({
        title: '',
        /** Null until somebody types one: it follows the title. */
        path: null as string | null,
        language: languages[0],
        author_id: null as number | null,
        categories: [] as number[],
    });
    const { data, setData, processing } = form;
    const errors = form.errors as Record<string, string>;
    const path =
        data.path ??
        pathOf(
            data.title,
            // As the translation of a page gets it.
            data.language === languages[0]
                ? ''
                : `/${data.language.toLowerCase()}`,
        );

    return (
        <form
            noValidate
            className="space-y-5"
            onSubmit={(event) => {
                event.preventDefault();
                form.transform((data) => ({ ...data, path, blocks: [] }));
                form.post(address);
            }}
        >
            <FieldRow id="title" label="Title" required error={errors.title}>
                {(control) => (
                    <Input
                        {...control}
                        maxLength={255}
                        value={data.title}
                        onChange={({ target }) =>
                            setData('title', target.value)
                        }
                    />
                )}
            </FieldRow>
            <FieldRow id="path" label="Path" required error={errors.path}>
                {(control) => (
                    <Input
                        {...control}
                        maxLength={255}
                        autoCapitalize="none"
                        spellCheck={false}
                        value={path}
                        onChange={({ target }) => setData('path', target.value)}
                    />
                )}
            </FieldRow>
            {languages.length > 1 && (
                <FieldRow
                    id="language"
                    label="Language"
                    hint="It decides which header and footer visitors see."
                    error={errors.language}
                >
                    {(control) => (
                        <Select
                            value={data.language}
                            onValueChange={(language) =>
                                setData('language', language)
                            }
                        >
                            <SelectTrigger {...control} className="w-full">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {languages.map((language) => (
                                    <SelectItem key={language} value={language}>
                                        {languageName(language)}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    )}
                </FieldRow>
            )}
            {authors.length > 0 && (
                <PersonField
                    id="author_id"
                    label="Author"
                    empty="Nobody yet"
                    hint="You can also choose one later, in the Page tab."
                    error={errors.author_id}
                    authors={authors}
                    value={data.author_id}
                    onChange={(id) => setData('author_id', id)}
                />
            )}
            {categories.length > 0 && (
                <CategoriesField
                    categories={categories}
                    chosen={data.categories}
                    errors={errors}
                    onChange={(ids) => setData('categories', ids)}
                />
            )}
            {/* Beside the button: with many categories the fields are out of sight. */}
            <SaveErrors
                errors={errors}
                fields={{
                    title: 'Title',
                    path: 'Path',
                    language: 'Language',
                    author_id: 'Author',
                    categories: 'Categories',
                }}
            />
            <DialogFooter>
                <DialogClose asChild>
                    <Button type="button" variant="outline">
                        Cancel
                    </Button>
                </DialogClose>
                <Button disabled={processing}>Create draft</Button>
            </DialogFooter>
        </form>
    );
}

Articles.layout = {
    breadcrumbs: [{ title: 'Articles', href: address }],
};
