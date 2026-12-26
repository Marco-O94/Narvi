import { Head, Link } from '@inertiajs/react';
import { Pencil, SearchX, Tags, Trash2 } from 'lucide-react';
import { useRef, useState } from 'react';
import type { RefObject } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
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
import { DialogClose, DialogFooter } from '@/components/ui/dialog';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Violations } from '@/components/violations';
import { languageName } from '@/lib/language';
import { FormDialog, useDialogs } from '@/components/form-dialog';
import { textLink } from '@/pages/modules/shop/product-parts';
import type { Paginated } from '@/types';

type Category = {
    id: number;
    name: string;
    slug: string;
    /** In the other languages of the site. */
    names: Record<string, string>;
    google_category: string | null;
    revision: number;
    /** How many have it, drafts included. */
    products: number;
    url: string;
};

const address = '/admin/shop/categories';

const counted = (products: number) =>
    products === 1 ? '1 product' : `${products} products`;

export default function Categories({
    categories,
    languages,
}: {
    categories: Paginated<Category>;
    languages: string[];
}) {
    const add = useRef<HTMLButtonElement>(null);
    const { show, dialog } = useDialogs<'add'>();

    return (
        <>
            <Head title="Product categories" />

            <Page>
                <PageHeader
                    title="Product categories"
                    description="Each product has one. They group the products for visitors, and for the channels that show them."
                    actions={
                        <Button ref={add} onClick={() => show('add')}>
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
                                    { title: 'Category', width: '46%' },
                                    {
                                        title: 'Category of Google',
                                        width: '30%',
                                        className: 'max-sm:hidden',
                                    },
                                    {
                                        title: 'Products',
                                        width: '18%',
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
                                        languages={languages}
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
                                Add one when several products belong together.
                            </EmptyState>
                        )}
                    </ListCard>

                    <Pagination list={categories} label="Categories" />
                </div>
            </Page>

            <CategoryDialog languages={languages} {...dialog('add')} />
        </>
    );
}

function CategoryRow({
    category,
    languages,
    addButton,
}: {
    category: Category;
    languages: string[];
    /** Where the keyboard goes once this row is gone. */
    addButton: RefObject<HTMLButtonElement | null>;
}) {
    const { show, dialog } = useDialogs<'edit' | 'delete'>();

    return (
        <DataTableRow>
            <NameCell
                title={
                    <button
                        type="button"
                        className="text-left"
                        onClick={() => show('edit')}
                    >
                        {category.name}
                    </button>
                }
                meta={category.slug}
            />
            <DataCell quiet className="wrap-anywhere max-sm:hidden">
                {category.google_category}
            </DataCell>
            <DataCell numeric>
                <Link
                    href="/admin/shop/products"
                    data={{ category: category.slug }}
                    aria-label={`${counted(category.products)} in ${category.name}`}
                    className={textLink}
                >
                    {category.products}
                </Link>
            </DataCell>
            <DataCell className="px-2">
                <RowMenu label={`Actions for ${category.name}`}>
                    <DropdownMenuItem onSelect={() => show('edit')}>
                        <Pencil aria-hidden="true" />
                        Edit
                    </DropdownMenuItem>
                    <DropdownMenuItem
                        variant="destructive"
                        onSelect={() => show('delete')}
                    >
                        <Trash2 aria-hidden="true" />
                        Delete category
                    </DropdownMenuItem>
                </RowMenu>
                <CategoryDialog
                    category={category}
                    languages={languages}
                    {...dialog('edit')}
                />
                <ConfirmDialog
                    {...dialog('delete')}
                    title={`Delete ${category.name}?`}
                    description={
                        category.products > 0
                            ? `${counted(category.products)} will be without this category. The products stay, and leave the sales channels where only the category put them.`
                            : 'No product has it.'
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
    languages,
    ...dialog
}: {
    category?: Category;
    languages: string[];
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    return (
        <FormDialog
            {...dialog}
            title={category ? `Edit ${category.name}` : 'Add a category'}
            description="Visitors read its name. Add one only when several products will have it."
        >
            <CategoryForm
                category={category}
                languages={languages}
                onDone={() => dialog.onOpenChange(false)}
            />
        </FormDialog>
    );
}

function CategoryForm({
    category,
    languages,
    onDone,
}: {
    category?: Category;
    languages: string[];
    onDone: () => void;
}) {
    // Of when it was opened: a refused save brings the category as it is now, and the fields still hold the old one.
    const [revision] = useState(category?.revision);

    return (
        <Form
            action={category?.url ?? address}
            method={category ? 'put' : 'post'}
            options={{ preserveScroll: true }}
            transform={(data) => ({
                ...data,
                ...(category && { revision }),
            })}
            onSuccess={onDone}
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
                                : 'Such as winter-coats. Leave it empty to make it from the name.'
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
                    {languages.map((language) => (
                        <FieldRow
                            key={language}
                            id={`names-${language}`}
                            label={`Name in ${languageName(language)}`}
                            error={errors[`names.${language}`]}
                        >
                            {(control) => (
                                <Input
                                    {...control}
                                    name={`names[${language}]`}
                                    maxLength={255}
                                    defaultValue={category?.names[language]}
                                />
                            )}
                        </FieldRow>
                    ))}
                    <FieldRow
                        id="google_category"
                        label="Category of Google"
                        hint="Its number or its full path in the product categories of Google, such as 5598. Only for the channels that read it."
                        error={errors.google_category}
                    >
                        {(control) => (
                            <Input
                                {...control}
                                name="google_category"
                                maxLength={255}
                                defaultValue={category?.google_category ?? ''}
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
    );
}

Categories.layout = {
    breadcrumbs: [{ title: 'Categories', href: address }],
};
