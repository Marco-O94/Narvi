import { Form, Head, Link } from '@inertiajs/react';
import { SearchX, Tags } from 'lucide-react';
import { useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { DataList, DataRow } from '@/components/data-list';
import { EmptyState } from '@/components/empty-state';
import { FieldRow } from '@/components/field-row';
import { Page, PageHeader } from '@/components/page';
import { ListSearch, Pagination } from '@/components/pagination';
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
import { Violations } from '@/components/violations';
import { languageName } from '@/lib/language';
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

    return (
        <>
            <Head title="Product categories" />

            <Page>
                <PageHeader
                    title="Product categories"
                    description="Each product has one. They group the products for visitors, and for the channels that show them."
                    actions={
                        <CategoryDialog
                            languages={languages}
                            trigger={<Button ref={add}>Add category</Button>}
                        />
                    }
                />

                <div className="space-y-4">
                    <Toolbar>
                        <ListSearch list={categories} label="Search by name" />
                    </Toolbar>

                    {categories.data.length > 0 ? (
                        <DataList>
                            {categories.data.map((category) => (
                                <DataRow
                                    key={category.id}
                                    title={category.name}
                                    meta={`${category.slug}, ${counted(category.products)}`}
                                    actions={
                                        <>
                                            <CategoryDialog
                                                category={category}
                                                languages={languages}
                                                trigger={
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        aria-label={`Edit ${category.name}`}
                                                    >
                                                        Edit
                                                    </Button>
                                                }
                                            />
                                            <ConfirmDialog
                                                trigger={
                                                    <Button
                                                        size="sm"
                                                        variant="ghost"
                                                        className="text-danger hover:bg-danger-soft hover:text-danger"
                                                        aria-label={`Delete ${category.name}`}
                                                    >
                                                        Delete
                                                    </Button>
                                                }
                                                title={`Delete ${category.name}?`}
                                                description={
                                                    category.products > 0
                                                        ? `${counted(category.products)} will be without this category. The products stay, and leave the sales channels where only the category put them.`
                                                        : 'No product has it.'
                                                }
                                                confirmLabel="Delete category"
                                                form={{
                                                    action: category.url,
                                                    method: 'delete',
                                                }}
                                                fallbackFocus={add}
                                            />
                                        </>
                                    }
                                />
                            ))}
                        </DataList>
                    ) : categories.search ? (
                        <EmptyState
                            icon={SearchX}
                            title="No category matches the search"
                            action={
                                <Button variant="outline" asChild>
                                    <Link href={address}>Clear search</Link>
                                </Button>
                            }
                        />
                    ) : (
                        <EmptyState icon={Tags} title="No categories yet" />
                    )}

                    <Pagination list={categories} label="Categories" />
                </div>
            </Page>
        </>
    );
}

/** Adds a category, or changes the one it is given. */
function CategoryDialog({
    category,
    languages,
    trigger,
}: {
    category?: Category;
    languages: string[];
    trigger: ReactNode;
}) {
    const [open, setOpen] = useState(false);
    // Of when it was opened: a refused save brings the category as it is now, and the fields still hold the old one.
    const [revision, setRevision] = useState(category?.revision);

    return (
        <Dialog
            open={open}
            onOpenChange={(open) => {
                setOpen(open);
                setRevision(category?.revision);
            }}
        >
            <DialogTrigger asChild>{trigger}</DialogTrigger>
            <DialogContent>
                <DialogTitle>
                    {category ? `Edit ${category.name}` : 'Add a category'}
                </DialogTitle>
                <DialogDescription>
                    Visitors read its name. Add one only when several products
                    will have it.
                </DialogDescription>
                <Form
                    action={category?.url ?? address}
                    method={category ? 'put' : 'post'}
                    options={{ preserveScroll: true }}
                    transform={(data) => ({
                        ...data,
                        ...(category && { revision }),
                    })}
                    onSuccess={() => setOpen(false)}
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
                                            defaultValue={
                                                category?.names[language]
                                            }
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
                                        defaultValue={
                                            category?.google_category ?? ''
                                        }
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
    breadcrumbs: [{ title: 'Product categories', href: address }],
};
