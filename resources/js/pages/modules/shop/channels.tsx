import { Head, Link, usePage } from '@inertiajs/react';
import {
    FileText,
    Info,
    ListChecks,
    OctagonAlert,
    PackageOpen,
    Plug,
    RefreshCw,
    SearchX,
    Tags,
} from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { CopyField } from '@/components/copy-field';
import {
    DataCell,
    DataTable,
    DataTableRow,
    ListCard,
    NameCell,
} from '@/components/data-table';
import { EmptyState } from '@/components/empty-state';
import { Form } from '@/components/form';
import { Columns, Page, PageHeader } from '@/components/page';
import { ListSearch, Pagination } from '@/components/pagination';
import { RelativeTime } from '@/components/relative-time';
import { SectionCard } from '@/components/section-card';
import { SectionNav } from '@/components/section-nav';
import { StatusBadge } from '@/components/status-badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    AskedChoices,
    channelsAddress,
    ChoiceSegments,
    problemsBadge,
    Why,
} from '@/pages/modules/shop/channel-parts';
import type { Chosen, Problem } from '@/pages/modules/shop/channel-parts';
import { Picture } from '@/pages/modules/shop/product-parts';
import type { Paginated } from '@/types';

export type ChannelsProps = {
    channels: {
        name: string;
        title: string;
        connected: boolean;
        /** What waits there for a person. */
        waiting: number;
    }[];
    /** The first of the open one that an agent asked for. */
    asked: {
        total: number;
        choices: (Pick<Chosen, 'choice'> & {
            waiting: NonNullable<Chosen['waiting']>;
            name: string;
        })[];
    };
    channel: {
        name: string;
        title: string;
        connected: boolean;
        /** Null for who is not an administrator, and while it is not connected. */
        url: string | null;
        made_at: string | null;
        read_at: string | null;
        /** The schedule should have made a newer one. */
        is_late: boolean;
        /** Why the last try failed. */
        error: string | null;
        /** The variants in the file. */
        rows: number | null;
        /** Those of a much smaller one that waits for a person. */
        held_rows: number | null;
        notes: string[];
    };
    /** In products. */
    report: {
        in: number;
        sent: number;
        left_out: number;
        with_warnings: number;
        /** The first ones, with those that are left out before the others. */
        products: {
            id: number;
            title: string;
            picture: string | null;
            sent: boolean;
            problems: Problem[];
        }[];
    };
    categories: Paginated<
        Chosen & { slug: string; name: string; products: number }
    >;
    /** Those with a choice of their own. */
    products: Paginated<
        Chosen & { id: number; title: string; picture: string | null }
    >;
    mayChange: boolean;
};

const counted = (count: number, one: string) =>
    count === 1 ? `1 ${one}` : `${count} ${one}s`;

export default function Channels({
    channels,
    channel,
    asked,
    report,
    categories,
    products,
    mayChange,
}: ChannelsProps) {
    return (
        <>
            <Head title={`Sales channels: ${channel.title}`} />

            <Page>
                <PageHeader
                    title="Sales channels"
                    description="Which products go where, and what to repair before a channel refuses them."
                />
                <nav aria-label="Channels">
                    <ul className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                        {channels.map(({ name, title, connected, waiting }) => (
                            <li key={name}>
                                <Link
                                    href={`${channelsAddress}/${name}`}
                                    prefetch
                                    aria-current={
                                        name === channel.name
                                            ? 'page'
                                            : undefined
                                    }
                                    className="relative flex h-full flex-col justify-between gap-1 rounded-lg border px-4 py-3 text-sm/5 font-medium transition-colors outline-none after:absolute after:inset-x-4 after:bottom-0 after:hidden after:h-0.5 after:bg-primary hover:bg-card focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-[current]:border-input aria-[current]:bg-card aria-[current]:font-semibold aria-[current]:after:block"
                                >
                                    {title}
                                    <span className="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 font-normal">
                                        <StatusBadge
                                            state={connected ? 'done' : 'off'}
                                            quiet
                                        >
                                            {connected
                                                ? 'Connected'
                                                : 'Not connected'}
                                        </StatusBadge>
                                        {waiting > 0 && (
                                            <StatusBadge state="waits">
                                                {waiting} to decide
                                            </StatusBadge>
                                        )}
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                </nav>

                <AskedChoices
                    total={asked.total}
                    choices={asked.choices.map(({ choice, ...one }) => ({
                        ...one,
                        now: choice,
                        title: channel.title,
                    }))}
                    mayChange={mayChange}
                />

                {channel.held_rows !== null && (
                    <Smaller
                        channel={channel}
                        held={channel.held_rows}
                        mayChange={mayChange}
                    />
                )}

                <Columns
                    aside={<File channel={channel} mayChange={mayChange} />}
                >
                    {!channel.connected && (
                        <section
                            aria-label={`${channel.title} is not connected`}
                            className="flex flex-wrap items-center gap-4 rounded-lg border bg-card p-5 shadow-card md:p-6"
                        >
                            <span className="flex size-10 items-center justify-center rounded-md bg-muted text-muted-foreground">
                                <Plug aria-hidden="true" className="size-5" />
                            </span>
                            <div className="min-w-0 flex-1 basis-60">
                                <h2 className="text-base/6 font-semibold">
                                    {channel.title} is not connected
                                </h2>
                                <p className="text-sm/6 text-muted-foreground">
                                    There is no file until an administrator
                                    connects it. You can already choose what
                                    goes in, and check it.
                                </p>
                            </div>
                            {mayChange && (
                                <Button variant="outline" asChild>
                                    <Link href="/admin/integrations">
                                        Open Integrations
                                    </Link>
                                </Button>
                            )}
                        </section>
                    )}
                    {(channel.connected || report.in > 0) && (
                        <Report report={report} connected={channel.connected} />
                    )}
                    <Choices
                        channel={channel}
                        categories={categories}
                        products={products}
                        mayChange={mayChange}
                    />
                </Columns>
            </Page>
        </>
    );
}

function Report({
    report,
    connected,
}: Pick<ChannelsProps, 'report'> & { connected: boolean }) {
    const listed = report.products.length;
    const wrong = report.left_out + report.with_warnings;

    return (
        <SectionCard
            icon={ListChecks}
            title={connected ? 'Products in the file' : 'Check of the products'}
            flush
        >
            {report.in === 0 ? (
                <EmptyState
                    icon={PackageOpen}
                    title="No public product goes here yet"
                >
                    Put a category in, or one product alone from its own page.
                </EmptyState>
            ) : (
                <dl className="grid grid-cols-3 gap-4 px-5 py-4 md:px-6">
                    {(
                        [
                            [
                                report.sent,
                                connected
                                    ? 'in the file'
                                    : 'ready for the file',
                            ],
                            [report.left_out, 'left out, with an error'],
                            [report.with_warnings, 'in it, to improve'],
                        ] as const
                    ).map(([count, label]) => (
                        <div
                            key={label}
                            className="flex flex-col-reverse justify-end"
                        >
                            <dt className="text-sm/5 text-muted-foreground">
                                {label}
                            </dt>
                            <dd className="text-2xl/8 font-semibold tabular-nums">
                                {count}
                            </dd>
                        </div>
                    ))}
                </dl>
            )}
            {listed > 0 && (
                <div className="divide-y border-t">
                    {report.products.map((product) => (
                        <article
                            key={product.id}
                            aria-label={product.title}
                            className="flex gap-3 px-5 py-4 md:px-6"
                        >
                            <Picture src={product.picture} />
                            <div className="min-w-0 flex-1 text-sm/5">
                                <div className="flex flex-wrap items-start justify-between gap-x-4 gap-y-1">
                                    <h3 className="font-medium wrap-anywhere">
                                        {product.title}
                                    </h3>
                                    {problemsBadge(product.problems)}
                                </div>
                                <ul className="mt-1 list-disc space-y-1 pl-4 text-muted-foreground">
                                    {product.problems.map(
                                        ({ message }, index) => (
                                            <li
                                                key={`${index}-${message}`}
                                                className="wrap-anywhere"
                                            >
                                                {message}
                                            </li>
                                        ),
                                    )}
                                </ul>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    className="mt-3"
                                    asChild
                                >
                                    <Link
                                        href={`/admin/shop/products/${product.id}/channels`}
                                        aria-label={`Repair the product: ${product.title}`}
                                    >
                                        Repair the product
                                    </Link>
                                </Button>
                            </div>
                        </article>
                    ))}
                </div>
            )}
            {wrong > listed && (
                <p className="border-t px-5 py-3 text-xs/4 text-muted-foreground md:px-6">
                    These are {listed} of {wrong}. The others show when these
                    are right.
                </p>
            )}
        </SectionCard>
    );
}

/** What goes in: by category, and the products that do not follow theirs. */
function Choices({
    channel,
    categories,
    products,
    mayChange,
}: Pick<ChannelsProps, 'channel' | 'categories' | 'products' | 'mayChange'>) {
    const { url } = usePage();
    // The pages of the second list are links.
    const [view, setView] = useState(() =>
        url.includes('products_page=') ? 'products' : 'categories',
    );
    const isCategories = view === 'categories';
    const table = (first: string, rows: ReactNode) => (
        <DataTable
            className="min-w-160"
            columns={[
                { title: first, width: '30%' },
                { title: 'In or out', width: isCategories ? '22%' : '35%' },
                { title: 'Why' },
            ]}
        >
            {rows}
        </DataTable>
    );

    return (
        <div className="space-y-4">
            <ListCard
                label="What goes in"
                views={
                    <SectionNav
                        label="What goes in"
                        value={view}
                        onSelect={setView}
                        items={[
                            {
                                id: 'categories',
                                title: 'Categories',
                                count:
                                    categories.search === ''
                                        ? categories.total
                                        : undefined,
                            },
                            {
                                id: 'products',
                                title: 'Products with their own choice',
                                count: products.total,
                            },
                        ]}
                    />
                }
                search={
                    isCategories && (
                        <ListSearch list={categories} label="Search by name" />
                    )
                }
            >
                {isCategories ? (
                    categories.data.length > 0 ? (
                        <>
                            {table(
                                'Category',
                                categories.data.map((category) => (
                                    <DataTableRow key={category.slug}>
                                        <NameCell
                                            title={category.name}
                                            meta={counted(
                                                category.products,
                                                'public product',
                                            )}
                                        />
                                        <DataCell>
                                            <ChoiceSegments
                                                channel={channel}
                                                of={{ category: category.slug }}
                                                name={category.name}
                                                choice={category.choice}
                                                mayChange={mayChange}
                                            />
                                        </DataCell>
                                        <DataCell>
                                            <Why
                                                chosen={category}
                                                unchosen={
                                                    mayChange
                                                        ? 'Out until you choose'
                                                        : 'Out until an administrator chooses'
                                                }
                                            />
                                        </DataCell>
                                    </DataTableRow>
                                )),
                            )}
                            <p className="border-t px-4 py-3 text-xs/4 text-muted-foreground">
                                A category is out until an administrator puts it
                                in. Its products follow it, also those that you
                                add later.
                            </p>
                        </>
                    ) : categories.search ? (
                        <EmptyState
                            icon={SearchX}
                            title={`No category matches “${categories.search}”`}
                        />
                    ) : (
                        <EmptyState
                            icon={Tags}
                            title="No categories yet"
                            action={
                                <Button variant="outline" asChild>
                                    <Link href="/admin/shop/categories">
                                        Open Categories
                                    </Link>
                                </Button>
                            }
                        >
                            One product can also be put in alone, from its own
                            page.
                        </EmptyState>
                    )
                ) : products.data.length > 0 ? (
                    table(
                        'Product',
                        products.data.map((product) => (
                            <DataTableRow key={product.id}>
                                <NameCell
                                    picture={<Picture src={product.picture} />}
                                    title={
                                        <Link
                                            href={`/admin/shop/products/${product.id}/channels`}
                                        >
                                            {product.title}
                                        </Link>
                                    }
                                />
                                <DataCell>
                                    <ChoiceSegments
                                        channel={channel}
                                        of={{ product: product.id }}
                                        name={product.title}
                                        choice={product.choice}
                                        mayChange={mayChange}
                                    />
                                </DataCell>
                                <DataCell>
                                    <Why
                                        chosen={product}
                                        unchosen="It follows its category"
                                    />
                                </DataCell>
                            </DataTableRow>
                        )),
                    )
                ) : (
                    <EmptyState
                        icon={Tags}
                        title="Every product follows its category here"
                    >
                        Choose for one alone from its own page, under Channels.
                    </EmptyState>
                )}
            </ListCard>
            {isCategories ? (
                <Pagination list={categories} label="Categories" />
            ) : (
                <Pagination list={products} label="Products" />
            )}
        </div>
    );
}

function Smaller({
    channel: { name, title, rows },
    held,
    mayChange,
}: Pick<ChannelsProps, 'channel' | 'mayChange'> & { held: number }) {
    return (
        <Alert>
            <AlertTitle>
                The new file is much smaller: {held} in place of{' '}
                {counted(rows ?? 0, 'variant')}
            </AlertTitle>
            <AlertDescription>
                <p>
                    {title} may delete what is no longer in the file, so it
                    still gets the old one, with its old prices and stock. Look
                    at the products below, then decide.
                </p>
                {mayChange && (
                    <ConfirmDialog
                        trigger={
                            <Button
                                size="sm"
                                variant="outline"
                                className="mt-1 text-foreground"
                            >
                                Use the smaller file
                            </Button>
                        }
                        title="Use the smaller file?"
                        description={`${title} gets ${counted(held, 'variant')}, and may delete the others.`}
                        confirmLabel="Use the smaller file"
                        data={{ accepted: held }}
                        form={{
                            action: `${channelsAddress}/${name}/file`,
                            method: 'post',
                        }}
                    />
                )}
            </AlertDescription>
        </Alert>
    );
}

function File({
    channel,
    mayChange,
}: Pick<ChannelsProps, 'channel' | 'mayChange'>) {
    const { title, url, made_at, read_at, error, rows, notes } = channel;
    const address = `${channelsAddress}/${channel.name}`;
    const known = notes.length > 0 && (
        <div className="space-y-2 text-sm/5 text-muted-foreground">
            {notes.map((note) => (
                <p key={note}>{note}</p>
            ))}
        </div>
    );

    if (!channel.connected) {
        return (
            known && (
                <SectionCard icon={Info} title="Good to know">
                    {known}
                </SectionCard>
            )
        );
    }

    return (
        <SectionCard icon={FileText} title="The file">
            <div className="space-y-4 text-sm/5">
                {channel.held_rows === null &&
                    (error !== null || channel.is_late) && (
                        <Alert variant="destructive">
                            <OctagonAlert aria-hidden="true" />
                            <AlertTitle>
                                {error === null
                                    ? 'The file is old'
                                    : 'The file could not be made'}
                            </AlertTitle>
                            <AlertDescription>
                                {error ??
                                    `The schedule makes one every hour, and did not for a while. ${title} reads old prices and stock until it does. Ask who runs the server whether the schedule runs.`}
                            </AlertDescription>
                        </Alert>
                    )}
                {made_at === null ? (
                    <p className="text-muted-foreground">
                        There is no file yet: no product can go into it, or the
                        next hour did not come.
                    </p>
                ) : (
                    <dl className="space-y-3">
                        {(
                            [
                                ['Variants', rows ?? 0],
                                ['Made', <RelativeTime date={made_at} />],
                                [
                                    'Last read',
                                    read_at === null ? (
                                        'Not yet'
                                    ) : (
                                        <RelativeTime date={read_at} />
                                    ),
                                ],
                            ] as [string, ReactNode][]
                        ).map(([name, value]) => (
                            <div
                                key={name}
                                className="flex justify-between gap-4"
                            >
                                <dt className="text-muted-foreground">
                                    {name}
                                </dt>
                                <dd className="tabular-nums">{value}</dd>
                            </div>
                        ))}
                    </dl>
                )}
                {url !== null && (
                    <div className="space-y-2">
                        <CopyField
                            label={`Address for ${title.split(' ')[0]}`}
                            value={url}
                        />
                        <p className="text-xs/4 text-muted-foreground">
                            Give it only to the channel: who has it reads every
                            price at once.
                        </p>
                    </div>
                )}
                {mayChange && (
                    <div className="flex flex-wrap gap-2">
                        <Form
                            action={`${address}/file`}
                            method="post"
                            options={{ preserveScroll: true }}
                        >
                            {({ processing }) => (
                                <Button
                                    size="sm"
                                    variant="outline"
                                    disabled={processing}
                                >
                                    <RefreshCw aria-hidden="true" />
                                    {processing ? 'Making…' : 'Make it now'}
                                </Button>
                            )}
                        </Form>
                        <ConfirmDialog
                            trigger={
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    className="px-2"
                                >
                                    Change the address
                                </Button>
                            }
                            title="Give the file a new address?"
                            description={`The old address stops working at once, and ${title} reads nothing until you give it the new one. Do it when somebody else has the address.`}
                            confirmLabel="Change the address"
                            form={{
                                action: `${address}/secret`,
                                method: 'post',
                            }}
                        />
                    </div>
                )}
                {known && (
                    <div className="-mx-5 space-y-2 border-t px-5 pt-5 md:-mx-6 md:px-6">
                        <h3 className="font-semibold">Good to know</h3>
                        {known}
                    </div>
                )}
            </div>
        </SectionCard>
    );
}

Channels.layout = {
    breadcrumbs: [{ title: 'Sales channels', href: channelsAddress }],
};
