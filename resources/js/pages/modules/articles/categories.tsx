import { Head, Link } from '@inertiajs/react';
import { Pencil, SearchX, Tags, Trash2 } from 'lucide-react';
import { useRef, useState } from 'react';
import type { RefObject } from 'react';
import { ConfirmDialog, opener } from '@/components/confirm-dialog';
import {
    DataCell,
    DataTable,
    DataTableRow,
    ListCard,
    NameCell,
} from '@/components/data-table';
import { EmptyState } from '@/components/empty-state';
import { FieldRow } from '@/components/field-row';
import { Form } from '@/components/form';
import { Page, PageHeader } from '@/components/page';
import { ListSearch, Pagination } from '@/components/pagination';
import { RowMenu } from '@/components/row-menu';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Violations } from '@/components/violations';
import type { Paginated } from '@/types';

type Category = {
    id: number;
    name: string;
    slug: string;
    /** Of the page with its articles, in the language of the site. */
    path: string;
    revision: number;
    /** How many have it, drafts included. */
    articles: number;
    url: string;
};

const address = '/admin/articles/categories';

export default function Categories({
    categories,
}: {
    categories: Paginated<Category>;
}) {
    const add = useRef<HTMLButtonElement>(null);
    const [adding, setAdding] = useState(false);

    return (
        <>
            <Head title="Article categories" />

            <Page>
                <PageHeader
                    title="Article categories"
                    description="They group the articles for visitors. Choose those of an article in the Page tab of its builder."
                    actions={
                        <Button ref={add} onClick={() => setAdding(true)}>
                            Add category
                        </Button>
                    }
                />

                <div className="space-y-4">
                    <ListCard
                        label="Categories"
                        search={
                            <ListSearch
                                list={categories}
                                label="Search by name"
                            />
                        }
                    >
                        {categories.data.length > 0 ? (
                            <DataTable
                                className="min-w-0"
                                columns={[
                                    { title: 'Category', width: '74%' },
                                    {
                                        title: 'Articles',
                                        width: '20%',
                                        numeric: true,
                                    },
                                    {
                                        title: 'Actions',
                                        width: '6%',
                                        hidden: true,
                                    },
                                ]}
                            >
                                {categories.data.map((category) => (
                                    <CategoryRow
                                        key={category.id}
                                        category={category}
                                        addButton={add}
                                    />
                                ))}
                            </DataTable>
                        ) : categories.search ? (
                            <EmptyState
                                icon={SearchX}
                                title={`No category matches “${categories.search}”`}
                                action={
                                    <Button variant="outline" asChild>
                                        <Link href={address}>Clear search</Link>
                                    </Button>
                                }
                            />
                        ) : (
                            <EmptyState icon={Tags} title="No categories yet">
                                Add one when several articles are about the same
                                thing.
                            </EmptyState>
                        )}
                    </ListCard>

                    <Pagination list={categories} label="Categories" />
                </div>
            </Page>

            <CategoryDialog open={adding} onOpenChange={setAdding} />
        </>
    );
}

function CategoryRow({
    category,
    addButton,
}: {
    category: Category;
    /** Where the keyboard goes once this row is gone. */
    addButton: RefObject<HTMLButtonElement | null>;
}) {
    const [open, setOpen] = useState<'edit' | 'delete' | null>(null);
    const dialog = (name: 'edit' | 'delete') => ({
        open: open === name,
        onOpenChange: (isOpen: boolean) => setOpen(isOpen ? name : null),
    });

    return (
        <DataTableRow>
            <NameCell
                title={
                    <button
                        type="button"
                        className="text-left"
                        onClick={() => setOpen('edit')}
                    >
                        {category.name}
                    </button>
                }
                meta={category.path}
            />
            <DataCell numeric>{category.articles}</DataCell>
            <DataCell className="px-2">
                <RowMenu label={`Actions for ${category.name}`}>
                    <DropdownMenuItem onSelect={() => setOpen('edit')}>
                        <Pencil aria-hidden="true" />
                        Edit
                    </DropdownMenuItem>
                    <DropdownMenuItem
                        variant="destructive"
                        onSelect={() => setOpen('delete')}
                    >
                        <Trash2 aria-hidden="true" />
                        Delete category
                    </DropdownMenuItem>
                </RowMenu>
                <CategoryDialog category={category} {...dialog('edit')} />
                <ConfirmDialog
                    {...dialog('delete')}
                    title={`Delete ${category.name}?`}
                    description={
                        category.articles > 0
                            ? `${category.articles === 1 ? '1 article' : `${category.articles} articles`} will be without this category. The articles stay.`
                            : 'No article has it.'
                    }
                    confirmLabel="Delete category"
                    form={{ action: category.url, method: 'delete' }}
                    fallbackFocus={addButton}
                />
            </DataCell>
        </DataTableRow>
    );
}

/** Adds a category, or changes the one it is given. */
function CategoryDialog({
    category,
    open,
    onOpenChange,
}: {
    category?: Category;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const returnTo = useRef<HTMLElement | null>(null);
    // Of when it was opened: a refused save brings the category as it is now, and the fields still hold the old one.
    const revision = useRef(category?.revision);

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                onOpenAutoFocus={() => {
                    returnTo.current = opener();
                    revision.current = category?.revision;
                }}
                onCloseAutoFocus={(event) => {
                    event.preventDefault();
                    returnTo.current?.focus();
                }}
            >
                <DialogTitle>
                    {category ? `Edit ${category.name}` : 'Add a category'}
                </DialogTitle>
                <DialogDescription>
                    Visitors read its name. Add one only when several articles
                    will have it.
                </DialogDescription>
                <Form
                    action={category?.url ?? address}
                    method={category ? 'put' : 'post'}
                    options={{ preserveScroll: true }}
                    transform={(data) => ({
                        ...data,
                        ...(category && { revision: revision.current }),
                    })}
                    onSuccess={() => onOpenChange(false)}
                    noValidate
                    className="space-y-5"
                >
                    {({ processing, errors }) => (
                        <>
                            <FieldRow
                                id="name"
                                label="Name"
                                required
                                error={errors.name}
                            >
                                {(control) => (
                                    <Input
                                        {...control}
                                        name="name"
                                        maxLength={255}
                                        defaultValue={category?.name}
                                    />
                                )}
                            </FieldRow>
                            <FieldRow
                                id="slug"
                                label="Name in addresses"
                                error={errors.slug}
                                hint={
                                    category
                                        ? 'When it changes, links that hold the old one stop working.'
                                        : 'Such as travel-tips. Leave it empty to make it from the name.'
                                }
                            >
                                {(control) => (
                                    <Input
                                        {...control}
                                        name="slug"
                                        maxLength={255}
                                        autoCapitalize="none"
                                        spellCheck={false}
                                        defaultValue={category?.slug}
                                    />
                                )}
                            </FieldRow>
                            {errors.revision && (
                                <Violations
                                    errors={{
                                        revision: `${errors.revision} Close this and open it again.`,
                                    }}
                                />
                            )}
                            <DialogFooter>
                                <DialogClose asChild>
                                    <Button type="button" variant="outline">
                                        Cancel
                                    </Button>
                                </DialogClose>
                                <Button disabled={processing}>
                                    {category ? 'Save' : 'Add category'}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

Categories.layout = {
    breadcrumbs: [{ title: 'Categories', href: address }],
};
