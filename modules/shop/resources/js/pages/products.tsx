import { Head, Link, router } from '@inertiajs/react';
import {
    ExternalLink,
    Package,
    Pencil,
    Plus,
    SearchX,
    Tag,
    Undo2,
} from 'lucide-react';
import { useState } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import {
    DataCell,
    DataTable,
    DataTableRow,
    ListCard,
    NameCell,
} from '@/components/data-table';
import { EmptyState } from '@/components/empty-state';
import { Leave } from '@/components/motion';
import { Page, PageHeader } from '@/components/page';
import { ListSearch, Pagination } from '@/components/pagination';
import { RowMenu } from '@/components/row-menu';
import { SectionNav } from '@/components/section-nav';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { digitsOf, priced, written } from '@/pages/modules/shop/amounts';
import { AskedPrices } from '@/pages/modules/shop/asked-prices';
import type { AskedPrice } from '@/pages/modules/shop/asked-prices';
import { Picture, textLink } from '@/pages/modules/shop/product-parts';
import type { Paginated } from '@/types';

export type ProductItem = {
    id: number;
    title: string;
    path: string;
    code: string;
    published: boolean;
    deleted: boolean;
    picture: string | null;
    category: { slug: string; name: string } | null;
    variants: number;
    stock: number;
    price: { from: number; to: number; currency: string } | null;
    on_sale: boolean;
    /** There is none, and it can be ordered all the same. */
    in_advance: boolean;
    has_vat_rate: boolean;
    /** How many prices an agent asked for and nobody confirmed. */
    waiting: number;
    /** Of the connected sales channels that get it. */
    problems: { field: string; severity: 'error' | 'warning' }[];
    revision: number;
};

type Filters = Partial<
    Record<'state' | 'category' | 'stock' | 'price', string>
>;

export type ProductsProps = {
    products: Paginated<ProductItem>;
    filters: Filters;
    /** By filter and value, such as "state.draft", and "all". */
    counts: Record<string, number>;
    categories: { slug: string; name: string }[];
    currency: string;
    /** The first prices that an agent asked for. */
    asked: { total: number; prices: AskedPrice[] };
    mayChange: boolean;
};

const address = '/admin/shop/products';

const views: [id: string, title: string][] = [
    ['all', 'All'],
    ['state.published', 'Published'],
    ['state.draft', 'Drafts'],
    ['price.sale', 'On sale'],
    ['stock.none', 'No stock'],
];

/** Only there when they hold something. */
const exceptions: [id: string, title: string][] = [
    ['price.waiting', 'Price to confirm'],
    ['stock.sold_out', 'Something sold out'],
    ['price.none', 'Without a price'],
    ['state.deleted', 'Deleted'],
];

export default function Products({
    products,
    filters,
    counts,
    categories,
    currency,
    asked,
    mayChange,
}: ProductsProps) {
    const isFiltered =
        products.search !== '' || Object.keys(filters).length > 0;
    const { category, ...others } = filters;
    const [filter] = Object.entries(others);
    const view = filter ? filter.join('.') : 'all';
    const known = [
        ...views,
        ...exceptions.filter(([id]) => counts[id] > 0 || id === view),
    ];

    return (
        <>
            <Head title="Products" />

            <Page>
                <PageHeader
                    title="Products"
                    description="Each one described once, for the site and for the sales channels."
                    actions={
                        <Button asChild>
                            <Link href={`${address}/create`}>
                                <Plus aria-hidden="true" />
                                Add product
                            </Link>
                        </Button>
                    }
                />

                <Leave>
                    {asked.total > 0 && (
                        <AskedPrices
                            {...asked}
                            currency={currency}
                            mayChange={mayChange}
                        />
                    )}
                </Leave>

                <div className="space-y-4">
                    <ListCard
                        label="Products"
                        views={
                            <SectionNav
                                label="Views of the products"
                                value={view}
                                items={known.map(([id, title]) => ({
                                    id,
                                    title,
                                    // They are of all the categories.
                                    count: category ? undefined : counts[id],
                                }))}
                                onSelect={(id) => {
                                    const [name, value] = id.split('.');
                                    router.get(
                                        address,
                                        {
                                            ...(products.search && {
                                                search: products.search,
                                            }),
                                            ...(category && { category }),
                                            ...(value && { [name]: value }),
                                        },
                                        {
                                            preserveScroll: true,
                                            preserveState: true,
                                        },
                                    );
                                }}
                            />
                        }
                        search={
                            <ListSearch
                                list={products}
                                label="Search by title, brand or code"
                                filters={filters}
                            />
                        }
                    >
                        {category && (
                            <p className="flex flex-wrap items-center gap-x-3 border-b px-4 py-2.5 text-sm/5">
                                <span>
                                    Only in{' '}
                                    <strong className="font-semibold">
                                        {
                                            categories.find(
                                                ({ slug }) => slug === category,
                                            )?.name
                                        }
                                    </strong>
                                </span>
                                <Link
                                    href={address}
                                    data={{
                                        ...(products.search && {
                                            search: products.search,
                                        }),
                                        ...others,
                                    }}
                                    preserveScroll
                                    className={textLink}
                                >
                                    Show all categories
                                </Link>
                            </p>
                        )}
                        {products.data.length > 0 ? (
                            <DataTable
                                columns={[
                                    { title: 'Product', width: '38%' },
                                    { title: 'Category', width: '18%' },
                                    {
                                        title: `Price, ${currency}`,
                                        width: '15%',
                                        numeric: true,
                                    },
                                    {
                                        title: 'In stock',
                                        width: '10%',
                                        numeric: true,
                                    },
                                    { title: 'State', width: '14%' },
                                    {
                                        title: 'Actions',
                                        width: '5%',
                                        hidden: true,
                                    },
                                ]}
                            >
                                {products.data.map((product) => (
                                    <ProductRow
                                        key={product.id}
                                        product={product}
                                        currency={currency}
                                    />
                                ))}
                            </DataTable>
                        ) : isFiltered ? (
                            <EmptyState
                                icon={SearchX}
                                title={
                                    products.search === ''
                                        ? 'No product here'
                                        : `No product matches “${products.search}”`
                                }
                                action={
                                    <Button variant="outline" asChild>
                                        <Link href={address}>Show all</Link>
                                    </Button>
                                }
                            />
                        ) : (
                            <EmptyState
                                icon={Package}
                                title="No products yet"
                                action={
                                    <Button variant="outline" asChild>
                                        <Link href={`${address}/create`}>
                                            <Plus aria-hidden="true" />
                                            Add product
                                        </Link>
                                    </Button>
                                }
                            >
                                Describe one, with its pictures, stock and
                                price. It stays a draft until you publish it.
                            </EmptyState>
                        )}
                    </ListCard>

                    <Pagination list={products} label="Products" />
                </div>
            </Page>
        </>
    );
}

function State({ product }: { product: ProductItem }) {
    const errors = product.problems.filter(
        ({ severity }) => severity === 'error',
    ).length;
    const count = errors || product.problems.length;

    if (product.deleted) {
        return <StatusBadge state="error">Deleted</StatusBadge>;
    }

    if (product.waiting > 0) {
        return <StatusBadge state="waits">Price to confirm</StatusBadge>;
    }

    if (!product.published) {
        return <StatusBadge state="draft">Draft</StatusBadge>;
    }

    if (count > 0) {
        const word = errors > 0 ? 'problem' : 'warning';

        return (
            <StatusBadge state={errors > 0 ? 'error' : 'improve'}>
                {count} {count === 1 ? word : `${word}s`}
            </StatusBadge>
        );
    }

    return <StatusBadge state="done">Published</StatusBadge>;
}

/** The one thing that helps to know the product, or that stops it. */
function about(product: ProductItem): string {
    if (!product.published && !product.has_vat_rate) {
        return 'No VAT rate yet';
    }

    if (product.problems.some(({ field }) => field === 'title')) {
        return 'Sales channels want another title';
    }

    const facts = [
        product.variants > 1 && `${product.variants} variants`,
        product.on_sale && 'on sale',
        product.in_advance && 'can be ordered in advance',
    ]
        .filter(Boolean)
        .join(', ');

    return facts.charAt(0).toUpperCase() + facts.slice(1);
}

function ProductRow({
    product,
    currency,
}: {
    product: ProductItem;
    currency: string;
}) {
    const [restoring, setRestoring] = useState(false);
    const edit = `${address}/${product.id}`;
    const { price, category } = product;
    const digits = price && digitsOf(price.currency);

    return (
        <DataTableRow>
            <NameCell
                picture={<Picture src={product.picture} />}
                title={
                    product.deleted ? (
                        product.title
                    ) : (
                        <Link href={edit}>{product.title}</Link>
                    )
                }
                meta={about(product)}
            />
            <DataCell quiet>
                {category && (
                    <Link
                        href={address}
                        data={{ category: category.slug }}
                        preserveScroll
                        className="rounded-sm underline-offset-4 outline-none hover:underline focus-visible:ring-[3px] focus-visible:ring-ring/50"
                    >
                        {category.name}
                    </Link>
                )}
            </DataCell>
            <DataCell numeric alert={price === null}>
                {price === null
                    ? 'None'
                    : [
                          price.from !== price.to &&
                              `${written(price.from, digits!)} to `,
                          // The unit is in the head of the column.
                          price.currency === currency
                              ? written(price.to, digits!)
                              : priced(price.to, price.currency),
                      ]}
            </DataCell>
            <DataCell numeric alert={product.stock === 0}>
                {product.stock}
            </DataCell>
            <DataCell>
                <State product={product} />
            </DataCell>
            <DataCell className="px-2">
                <RowMenu label={`Actions for ${product.title}`}>
                    {product.deleted ? (
                        <DropdownMenuItem onSelect={() => setRestoring(true)}>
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
            </DataCell>
        </DataTableRow>
    );
}

Products.layout = {
    breadcrumbs: [{ title: 'Products', href: address }],
};
