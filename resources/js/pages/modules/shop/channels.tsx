import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    ChevronRight,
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
import { msg, t, tn } from '@/lib/t';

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

const variants = (count: number) => tn(':count variant|:count variants', count);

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
            <Head
                title={t('Sales channels: :title', { title: channel.title })}
            />

            <Page>
                <PageHeader title={t('Sales channels')} />
                <nav aria-label={t('Channels')}>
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
                                    className="relative flex h-full flex-col justify-between gap-1 rounded-lg border px-4 py-3 text-sm/5 font-medium transition-colors outline-none after:absolute after:inset-x-4 after:bottom-0 after:hidden after:h-0.5 after:bg-primary hover:bg-card focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-[current]:border-input aria-[current]:bg-card aria-[current]:after:block"
                                >
                                    {title}
                                    <span className="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 font-normal empty:hidden">
                                        {!connected && (
                                            <StatusBadge state="off" quiet>
                                                {t('Not connected')}
                                            </StatusBadge>
                                        )}
                                        {waiting > 0 && (
                                            <StatusBadge state="waits">
                                                {t(':waiting to decide', {
                                                    waiting,
                                                })}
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
                        <SectionCard
                            icon={Plug}
                            title={t(':title is not connected', {
                                title: channel.title,
                            })}
                            description={t(
                                'There is no file until an administrator connects it.',
                            )}
                            action={
                                mayChange && (
                                    <Button variant="outline" asChild>
                                        <Link href="/admin/integrations">
                                            {t('Open Integrations')}
                                        </Link>
                                    </Button>
                                )
                            }
                        />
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
            title={t(
                connected ? 'Products in the file' : 'Check of the products',
            )}
            flush
        >
            {report.in === 0 ? (
                <EmptyState
                    icon={PackageOpen}
                    title={t('No public product goes here yet')}
                >
                    {t(
                        'Put a category in, or one product alone from its own page.',
                    )}
                </EmptyState>
            ) : (
                <p className="px-5 pt-4 pb-2 text-sm/6 md:px-6">
                    {[
                        // How many, what the first one says, and what the others say.
                        [
                            report.sent,
                            msg(
                                connected
                                    ? ':count product in the file|:count products in the file'
                                    : ':count product ready for the file|:count products ready for the file',
                            ),
                            msg(
                                connected
                                    ? ':count in the file|:count in the file'
                                    : ':count ready for the file|:count ready for the file',
                            ),
                        ] as const,
                        [
                            report.left_out,
                            msg(
                                ':count product left out|:count products left out',
                            ),
                            msg(':count left out|:count left out'),
                        ] as const,
                        [
                            report.with_warnings,
                            msg(
                                ':count product to improve|:count products to improve',
                            ),
                            msg(':count to improve|:count to improve'),
                        ] as const,
                    ]
                        .filter(([count]) => count > 0)
                        .map(([count, ...texts], index) =>
                            tn(texts[index === 0 ? 0 : 1], count),
                        )
                        .join(', ')}
                </p>
            )}
            {listed > 0 && (
                <div className="divide-y">
                    {report.products.map((product) => (
                        <article
                            key={product.id}
                            aria-label={product.title}
                            className="relative flex gap-3 px-5 py-4 transition-colors hover:bg-muted/50 md:px-6"
                        >
                            <Picture src={product.picture} />
                            <div className="min-w-0 flex-1 text-sm/5">
                                <div className="flex flex-wrap items-start justify-between gap-x-4 gap-y-1">
                                    <h3 className="font-medium wrap-anywhere">
                                        <Link
                                            href={`/admin/shop/products/${product.id}/channels`}
                                            className="outline-none after:absolute after:inset-0 after:ring-ring/50 after:ring-inset focus-visible:after:ring-[3px]"
                                        >
                                            {product.title}
                                        </Link>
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
                            </div>
                            <ChevronRight
                                aria-hidden="true"
                                className="size-4 shrink-0 self-center text-muted-foreground"
                            />
                        </article>
                    ))}
                </div>
            )}
            {wrong > listed && (
                <p className="border-t px-5 py-3 text-xs/4 text-muted-foreground md:px-6">
                    {t(
                        'These are :listed of :wrong. The others show when these are right.',
                        { listed, wrong },
                    )}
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
    const isCategories = !url.includes('view=products');
    const table = (first: string, rows: ReactNode) => (
        <DataTable
            className="min-w-160"
            columns={[
                { title: first, width: '30%' },
                { title: t('In or out'), width: isCategories ? '22%' : '35%' },
                { title: t('Why') },
            ]}
        >
            {rows}
        </DataTable>
    );

    return (
        <div className="space-y-4">
            <ListCard
                label={t('What goes in')}
                views={
                    <SectionNav
                        label={t('What goes in')}
                        value={isCategories ? 'categories' : 'products'}
                        onSelect={(view) =>
                            router.get(
                                url.split(/[?#]/)[0],
                                view === 'products' ? { view } : {},
                                { preserveScroll: true, preserveState: true },
                            )
                        }
                        items={[
                            {
                                id: 'categories',
                                title: t('Categories'),
                                count:
                                    categories.search === ''
                                        ? categories.total
                                        : undefined,
                            },
                            {
                                id: 'products',
                                title: t('Products with their own choice'),
                                count: products.total,
                            },
                        ]}
                    />
                }
                search={
                    isCategories && (
                        <ListSearch
                            list={categories}
                            label={t('Search by name')}
                        />
                    )
                }
            >
                {isCategories ? (
                    categories.data.length > 0 ? (
                        <>
                            {table(
                                t('Category'),
                                categories.data.map((category) => (
                                    <DataTableRow key={category.slug}>
                                        <NameCell
                                            title={category.name}
                                            meta={tn(
                                                ':count public product|:count public products',
                                                category.products,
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
                                                unchosen={t('Not chosen')}
                                            />
                                        </DataCell>
                                    </DataTableRow>
                                )),
                            )}
                            <p className="border-t px-4 py-3 text-xs/4 text-muted-foreground">
                                {t(
                                    'A category is out until an administrator puts it in. Its products follow it, also those that you add later.',
                                )}
                            </p>
                        </>
                    ) : categories.search ? (
                        <EmptyState
                            icon={SearchX}
                            title={t('No category matches “:search”', {
                                search: categories.search,
                            })}
                        />
                    ) : (
                        <EmptyState
                            icon={Tags}
                            title={t('No categories yet')}
                            action={
                                <Button variant="outline" asChild>
                                    <Link href="/admin/shop/categories">
                                        {t('Open Categories')}
                                    </Link>
                                </Button>
                            }
                        >
                            {t(
                                'One product can also be put in alone, from its own page.',
                            )}
                        </EmptyState>
                    )
                ) : products.data.length > 0 ? (
                    table(
                        t('Product'),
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
                                        unchosen={t('It follows its category')}
                                    />
                                </DataCell>
                            </DataTableRow>
                        )),
                    )
                ) : (
                    <EmptyState
                        icon={Tags}
                        title={t('Every product follows its category here')}
                    >
                        {t(
                            'Choose for one alone from its own page, under Channels.',
                        )}
                    </EmptyState>
                )}
            </ListCard>
            {isCategories ? (
                <Pagination list={categories} label={t('Categories')} />
            ) : (
                <Pagination list={products} label={t('Products')} />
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
                {t(
                    'The new file is much smaller: :held in place of :variants',
                    { held, variants: variants(rows ?? 0) },
                )}
            </AlertTitle>
            <AlertDescription>
                <p>
                    {t(
                        ':title may delete what is no longer in the file, so it still gets the old one, with its old prices and stock. Look at the products below, then decide.',
                        { title },
                    )}
                </p>
                {mayChange && (
                    <ConfirmDialog
                        trigger={
                            <Button
                                size="sm"
                                variant="outline"
                                className="mt-1 text-foreground"
                            >
                                {t('Use the smaller file')}
                            </Button>
                        }
                        title={t('Use the smaller file?')}
                        description={t(
                            ':title gets :variants, and may delete the others.',
                            { title, variants: variants(held) },
                        )}
                        confirmLabel={t('Use the smaller file')}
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
                <SectionCard icon={Info} title={t('Good to know')}>
                    {known}
                </SectionCard>
            )
        );
    }

    return (
        <SectionCard icon={FileText} title={t('The file')}>
            <div className="space-y-4 text-sm/5">
                {channel.held_rows === null &&
                    (error !== null || channel.is_late) && (
                        <Alert variant="destructive">
                            <OctagonAlert aria-hidden="true" />
                            <AlertTitle>
                                {t(
                                    error === null
                                        ? 'The file is old'
                                        : 'The file could not be made',
                                )}
                            </AlertTitle>
                            <AlertDescription>
                                {error ??
                                    t(
                                        'The schedule makes one every hour, and did not for a while. :title reads old prices and stock until it does. Ask who runs the server whether the schedule runs.',
                                        { title },
                                    )}
                            </AlertDescription>
                        </Alert>
                    )}
                {made_at === null ? (
                    <p className="text-muted-foreground">
                        {t(
                            'There is no file yet: no product can go into it, or the next hour did not come.',
                        )}
                    </p>
                ) : (
                    <dl className="space-y-3">
                        {(
                            [
                                [t('Variants'), rows ?? 0],
                                [t('Made'), <RelativeTime date={made_at} />],
                                [
                                    t('Last read'),
                                    read_at === null ? (
                                        t('Not yet')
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
                            label={t('Address for :title', {
                                title: title.split(' ')[0],
                            })}
                            value={url}
                        />
                        <p className="text-xs/4 text-muted-foreground">
                            {t(
                                'Give it only to the channel: who has it reads every price at once.',
                            )}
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
                                    {t(processing ? 'Making…' : 'Make it now')}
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
                                    {t('Change the address')}
                                </Button>
                            }
                            title={t('Give the file a new address?')}
                            description={t(
                                'The old address stops working at once, and :title reads nothing until you give it the new one. Do it when somebody else has the address.',
                                { title },
                            )}
                            confirmLabel={t('Change the address')}
                            form={{
                                action: `${address}/secret`,
                                method: 'post',
                            }}
                        />
                    </div>
                )}
                {known && (
                    <div className="-mx-5 space-y-2 border-t px-5 pt-5 md:-mx-6 md:px-6">
                        <h3 className="font-semibold">{t('Good to know')}</h3>
                        {known}
                    </div>
                )}
            </div>
        </SectionCard>
    );
}

Channels.layout = () => ({
    breadcrumbs: [{ title: t('Sales channels'), href: channelsAddress }],
});
