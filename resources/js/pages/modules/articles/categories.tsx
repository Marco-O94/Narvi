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
import type { Paginated } from '@/types';

type Category = {
    id: number;
    name: string;
    slug: string;
    revision: number;
    /** How many have it, drafts included. */
    articles: number;
    url: string;
};

const address = '/admin/articles/categories';

const counted = (articles: number) =>
    articles === 1 ? '1 article' : `${articles} articles`;

export default function Categories({
    categories,
}: {
    categories: Paginated<Category>;
}) {
    const add = useRef<HTMLButtonElement>(null);

    return (
        <>
            <Head title="Article categories" />

            <Page>
                <PageHeader
                    title="Article categories"
                    description="They group the articles for visitors. Choose those of an article in the Page tab of its builder."
                    actions={
                        <CategoryDialog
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
                                    meta={`${category.slug}, ${counted(category.articles)}`}
                                    actions={
                                        <>
                                            <CategoryDialog
                                                category={category}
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
                                                    category.articles > 0
                                                        ? `${counted(category.articles)} will be without this category. The articles stay.`
                                                        : 'No article has it.'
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
    trigger,
}: {
    category?: Category;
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
                    Visitors read its name. Add one only when several articles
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
    breadcrumbs: [{ title: 'Article categories', href: address }],
};
