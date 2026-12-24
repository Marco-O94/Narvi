import { Head, Link, router } from '@inertiajs/react';
import {
    ExternalLink,
    ImageOff,
    Package,
    Pencil,
    SearchX,
    Tag,
    Undo2,
} from 'lucide-react';
import { useState } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { DataList, DataRow } from '@/components/data-list';
import { EmptyState } from '@/components/empty-state';
import { Page, PageHeader } from '@/components/page';
import { ListSearch, Pagination } from '@/components/pagination';
import { RowMenu } from '@/components/row-menu';
import { StatusBadge } from '@/components/status-badge';
import { Toolbar } from '@/components/toolbar';
import { Button } from '@/components/ui/button';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { digitsOf, priced, written } from '@/pages/modules/shop/amounts';
import type { Paginated } from '@/types';

export type ProductItem = {
    id: number;
    title: string;
    path: string;
    code: string;
    published: boolean;
    deleted: boolean;
    picture: string | null;
    category: string | null;
    variants: number;
    stock: number;
    price: { from: number; to: number; currency: string } | null;
    /** How many prices an agent asked for and nobody confirmed. */
    waiting: number;
    revision: number;
};

type Filters = Partial<
    Record<'state' | 'category' | 'stock' | 'price', string>
>;

const address = '/admin/shop/products';

export default function Products({
    products,
    filters,
    categories,
}: {
    products: Paginated<ProductItem>;
    filters: Filters;
    categories: { slug: string; name: string }[];
}) {
    const isFiltered =
        products.search !== '' || Object.keys(filters).length > 0;

    const filter = (
        name: keyof Filters,
        label: string,
        all: string,
        options: [string, string][],
    ) => (
        <Select
            value={filters[name] ?? 'all'}
            onValueChange={(value) => {
                const { [name]: _, ...others } = filters;
                router.get(
                    address,
                    {
                        ...(products.search && { search: products.search }),
                        ...others,
                        ...(value !== 'all' && { [name]: value }),
                    },
                    { preserveScroll: true, preserveState: true },
                );
            }}
        >
            <SelectTrigger aria-label={label} className="max-sm:flex-1">
                <SelectValue />
            </SelectTrigger>
            <SelectContent>
                <SelectItem value="all">{all}</SelectItem>
                {options.map(([value, text]) => (
                    <SelectItem key={value} value={value}>
                        {text}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );

    return (
        <>
            <Head title="Products" />

            <Page>
                <PageHeader
                    title="Products"
                    description="Each one described once, for the site and for whoever else shows it."
                    actions={
                        <Button asChild>
                            <Link href={`${address}/create`}>Add product</Link>
                        </Button>
                    }
                />

                <div className="space-y-4">
                    <Toolbar>
                        <div className="flex min-w-0 flex-1 max-sm:basis-full">
                            <ListSearch
                                list={products}
                                label="Search by title, brand or code"
                                filters={filters}
                            />
                        </div>
                        {(products.total > 0 || isFiltered) && (
                            <>
                                {filter('state', 'State', 'Any state', [
                                    ['published', 'Published'],
                                    ['draft', 'Draft'],
                                    ['deleted', 'Deleted'],
                                ])}
                                {categories.length > 0 &&
                                    filter(
                                        'category',
                                        'Category',
                                        'Any category',
                                        categories.map(({ slug, name }) => [
                                            slug,
                                            name,
                                        ]),
                                    )}
                                {filter('stock', 'Stock', 'Any stock', [
                                    ['sold_out', 'Something sold out'],
                                ])}
                                {filter('price', 'Price', 'Any price', [
                                    ['waiting', 'Price to confirm'],
                                    ['none', 'Without a price'],
                                ])}
                            </>
                        )}
                    </Toolbar>

                    {products.data.length > 0 ? (
                        <DataList>
                            {products.data.map((product) => (
                                <ProductRow
                                    key={product.id}
                                    product={product}
                                />
                            ))}
                        </DataList>
                    ) : isFiltered ? (
                        <EmptyState
                            icon={SearchX}
                            title="No product matches"
                            action={
                                <Button variant="outline" asChild>
                                    <Link href={address}>Show all</Link>
                                </Button>
                            }
                        />
                    ) : (
                        <EmptyState icon={Package} title="No products yet">
                            A new product is a draft until it has a price and
                            you publish it.
                        </EmptyState>
                    )}

                    <Pagination list={products} label="Products" />
                </div>
            </Page>
        </>
    );
}

function ProductRow({ product }: { product: ProductItem }) {
    const [restoring, setRestoring] = useState(false);
    const edit = `${address}/${product.id}`;
    const { price } = product;

    return (
        <>
            <DataRow
                leading={
                    product.picture ? (
                        <img
                            src={product.picture}
                            alt=""
                            loading="lazy"
                            className="size-10 rounded-md bg-muted object-cover"
                        />
                    ) : (
                        <span className="flex size-10 items-center justify-center rounded-md bg-muted text-muted-foreground">
                            <ImageOff aria-hidden="true" className="size-5" />
                        </span>
                    )
                }
                title={
                    product.deleted ? (
                        product.title
                    ) : (
                        <Link href={edit}>{product.title}</Link>
                    )
                }
                meta={[
                    price === null
                        ? 'No price'
                        : price.from === price.to
                          ? priced(price.from, price.currency)
                          : `${written(price.from, digitsOf(price.currency))} to ${priced(price.to, price.currency)}`,
                    `${product.stock} in stock`,
                    product.variants > 1 && `${product.variants} variants`,
                    product.category,
                    product.waiting > 0 && 'A price waits for you',
                ]
                    .filter(Boolean)
                    .join(', ')}
                actions={
                    <>
                        <StatusBadge
                            tone={
                                product.deleted
                                    ? 'danger'
                                    : product.published
                                      ? 'positive'
                                      : 'neutral'
                            }
                        >
                            {product.deleted
                                ? 'Deleted'
                                : product.published
                                  ? 'Published'
                                  : 'Draft'}
                        </StatusBadge>
                        <RowMenu label={`Actions for ${product.title}`}>
                            {product.deleted ? (
                                <DropdownMenuItem
                                    onSelect={() => setRestoring(true)}
                                >
                                    <Undo2 aria-hidden="true" />
                                    Restore
                                </DropdownMenuItem>
                            ) : (
                                <>
                                    {product.published && (
                                        <DropdownMenuItem asChild>
                                            <a
                                                href={product.path}
                                                target="_blank"
                                                rel="noreferrer"
                                            >
                                                <ExternalLink aria-hidden="true" />
                                                View
                                            </a>
                                        </DropdownMenuItem>
                                    )}
                                    <DropdownMenuItem asChild>
                                        <Link href={edit}>
                                            <Pencil aria-hidden="true" />
                                            Edit
                                        </Link>
                                    </DropdownMenuItem>
                                    <DropdownMenuItem asChild>
                                        <Link href={`${edit}/prices`}>
                                            <Tag aria-hidden="true" />
                                            Prices
                                        </Link>
                                    </DropdownMenuItem>
                                </>
                            )}
                        </RowMenu>
                    </>
                }
            />
            <ConfirmDialog
                open={restoring}
                onOpenChange={setRestoring}
                title={`Restore ${product.title}?`}
                description="It comes back as a draft, with its variants, its codes and its prices."
                confirmLabel="Restore product"
                tone="default"
                data={{ revision: product.revision }}
                form={{ action: `${edit}/restore`, method: 'post' }}
            />
        </>
    );
}

Products.layout = {
    breadcrumbs: [{ title: 'Products', href: address }],
};
