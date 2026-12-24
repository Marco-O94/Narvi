import { Form, Head, Link } from '@inertiajs/react';
import { SearchX, Tags } from 'lucide-react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { CopyField } from '@/components/copy-field';
import { EmptyState } from '@/components/empty-state';
import { AnimatedItem, AnimatedList } from '@/components/motion';
import { Page, PageHeader } from '@/components/page';
import { ListSearch, Pagination } from '@/components/pagination';
import { RelativeTime } from '@/components/relative-time';
import { SectionCard } from '@/components/section-card';
import { SectionNav } from '@/components/section-nav';
import { StatusBadge } from '@/components/status-badge';
import { Toolbar } from '@/components/toolbar';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    channelsAddress,
    ChoiceBadge,
    ChoiceButtons,
    ChoiceHistory,
    Problems,
    Waiting,
} from '@/pages/modules/shop/channel-parts';
import type { Chosen, Problem } from '@/pages/modules/shop/channel-parts';
import type { Paginated } from '@/types';

export type ChannelsProps = {
    channels: { name: string; title: string }[];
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
            sent: boolean;
            problems: Problem[];
        }[];
    };
    categories: Paginated<
        Chosen & { slug: string; name: string; products: number }
    >;
    /** Those with a choice of their own. */
    products: Paginated<Chosen & { id: number; title: string }>;
    mayChange: boolean;
};

const counted = (count: number, one: string) =>
    count === 1 ? `1 ${one}` : `${count} ${one}s`;

export default function Channels({
    channels,
    channel,
    report,
    categories,
    products,
    mayChange,
}: ChannelsProps) {
    const listed = report.products.length;
    const wrong = report.left_out + report.with_warnings;

    return (
        <>
            <Head title={`Sales channels: ${channel.title}`} />

            <Page>
                <PageHeader
                    title="Sales channels"
                    description="Which products go to each channel, and what is wrong with them. A channel reads them from a file that the site makes every hour."
                />
                <SectionNav
                    label="Channels"
                    value={channel.name}
                    items={channels.map(({ name, title }) => ({
                        id: name,
                        title,
                        href: `${channelsAddress}/${name}`,
                    }))}
                />

                <div className="max-w-3xl space-y-6">
                    <File channel={channel} mayChange={mayChange} />

                    <SectionCard
                        title="Check"
                        description="What the channel would refuse or show badly, before it says so itself. A product with an error is not in the file, and the others are."
                        action={
                            report.left_out > 0 && (
                                <StatusBadge tone="danger">
                                    {report.left_out} left out
                                </StatusBadge>
                            )
                        }
                    >
                        <p className="text-sm/6">
                            {report.in === 0
                                ? 'No public product was chosen for this channel.'
                                : `${counted(report.in, 'product')} chosen: ${report.sent} in the file, ${report.left_out} left out, ${report.with_warnings} in it with a warning.`}
                        </p>
                        {listed > 0 && (
                            <ul className="mt-4 divide-y border-t">
                                {report.products.map((product) => (
                                    <li
                                        key={product.id}
                                        className="space-y-2 py-4"
                                    >
                                        <Link
                                            href={`/admin/shop/products/${product.id}/channels`}
                                            className="font-medium underline-offset-4 hover:underline"
                                        >
                                            {product.title}
                                        </Link>
                                        <Problems problems={product.problems} />
                                    </li>
                                ))}
                            </ul>
                        )}
                        {wrong > listed && (
                            <p className="text-sm/6 text-muted-foreground">
                                These are {listed} of {wrong}. The others show
                                when these are right.
                            </p>
                        )}
                    </SectionCard>

                    <SectionCard
                        title="Categories"
                        description="A category is out until an administrator puts it in, and its products follow it, also those that are added later."
                    >
                        <div className="space-y-4">
                            <Toolbar>
                                <ListSearch
                                    list={categories}
                                    label="Search by name"
                                />
                            </Toolbar>
                            {categories.data.length > 0 ? (
                                <AnimatedList className="divide-y rounded-lg border">
                                    {categories.data.map((category) => (
                                        <Row
                                            key={category.slug}
                                            chosen={category}
                                            name={category.name}
                                            meta={counted(
                                                category.products,
                                                'public product',
                                            )}
                                            of={{ category: category.slug }}
                                            channel={channel}
                                            mayChange={mayChange}
                                        />
                                    ))}
                                </AnimatedList>
                            ) : categories.search ? (
                                <EmptyState
                                    icon={SearchX}
                                    title="No category matches the search"
                                />
                            ) : (
                                <EmptyState
                                    icon={Tags}
                                    title="No categories yet"
                                >
                                    Add them under Product categories. One
                                    product can also be put in alone, from its
                                    own page.
                                </EmptyState>
                            )}
                            <Pagination list={categories} label="Categories" />
                        </div>
                    </SectionCard>

                    {products.data.length > 0 && (
                        <SectionCard
                            title="Products with a choice of their own"
                            description="They do not follow their category."
                        >
                            <div className="space-y-4">
                                <AnimatedList className="divide-y rounded-lg border">
                                    {products.data.map((product) => (
                                        <Row
                                            key={product.id}
                                            chosen={product}
                                            name={product.title}
                                            of={{ product: product.id }}
                                            channel={channel}
                                            mayChange={mayChange}
                                        />
                                    ))}
                                </AnimatedList>
                                <Pagination list={products} label="Products" />
                            </div>
                        </SectionCard>
                    )}
                </div>
            </Page>
        </>
    );
}

function Row({
    chosen,
    name,
    meta,
    of,
    channel,
    mayChange,
}: {
    chosen: Chosen;
    name: string;
    meta?: string;
    of: { category: string } | { product: number };
    channel: ChannelsProps['channel'];
    mayChange: boolean;
}) {
    return (
        <AnimatedItem className="space-y-3 px-4 py-3">
            <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
                <div className="min-w-0 flex-1 basis-40 text-sm/6">
                    <p className="font-medium wrap-anywhere">{name}</p>
                    {meta && <p className="text-muted-foreground">{meta}</p>}
                </div>
                <ChoiceBadge choice={chosen.choice} />
                {mayChange && (
                    <div className="flex flex-wrap gap-2">
                        <ChoiceButtons
                            channel={channel}
                            of={of}
                            name={name}
                            choice={chosen.choice}
                        />
                    </div>
                )}
            </div>
            {chosen.waiting && (
                <Waiting
                    waiting={chosen.waiting}
                    name={name}
                    title={channel.title}
                    mayChange={mayChange}
                />
            )}
            <ChoiceHistory entries={chosen.history} />
        </AnimatedItem>
    );
}

function File({
    channel,
    mayChange,
}: Pick<ChannelsProps, 'channel' | 'mayChange'>) {
    const {
        title,
        connected,
        url,
        made_at,
        read_at,
        is_late,
        error,
        rows,
        held_rows,
        notes,
    } = channel;
    const address = `${channelsAddress}/${channel.name}`;

    return (
        <SectionCard
            title="File"
            description={
                !connected
                    ? `An administrator connects ${title} under Integrations. Until then there is no file, and you can already choose and check the products.`
                    : made_at === null
                      ? 'There is no file yet: no product can go into it, or the next hour did not come.'
                      : undefined
            }
            action={
                <StatusBadge tone={connected ? 'positive' : 'neutral'}>
                    {connected ? 'Connected' : 'Not connected'}
                </StatusBadge>
            }
            footer={
                mayChange &&
                (connected ? (
                    <>
                        <ConfirmDialog
                            trigger={
                                <Button variant="ghost" size="sm">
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
                                    {processing
                                        ? 'Making…'
                                        : 'Make the file now'}
                                </Button>
                            )}
                        </Form>
                    </>
                ) : (
                    <Button size="sm" asChild>
                        <Link href="/admin/integrations">Integrations</Link>
                    </Button>
                ))
            }
        >
            <div className="space-y-4 text-sm/6">
                {held_rows !== null && (
                    <Alert>
                        <AlertTitle>
                            The new file is much smaller: {held_rows} in place
                            of {counted(rows ?? 0, 'variant')}
                        </AlertTitle>
                        <AlertDescription>
                            <p>
                                {title} may delete what is no longer in the
                                file, so it still gets the old one, with its old
                                prices and stock. Look at the check below, then
                                decide.
                            </p>
                            {mayChange && (
                                <ConfirmDialog
                                    trigger={
                                        <Button size="sm" className="mt-1">
                                            Use the smaller file
                                        </Button>
                                    }
                                    title="Use the smaller file?"
                                    description={`${title} gets ${counted(held_rows, 'variant')}, and may delete the others.`}
                                    confirmLabel="Use the smaller file"
                                    data={{ accepted: held_rows }}
                                    form={{
                                        action: `${address}/file`,
                                        method: 'post',
                                    }}
                                />
                            )}
                        </AlertDescription>
                    </Alert>
                )}
                {held_rows === null && (error !== null || is_late) && (
                    <Alert variant="destructive">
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
                {made_at !== null && (
                    <p>
                        {counted(rows ?? 0, 'variant')}, made{' '}
                        <RelativeTime date={made_at} />.{' '}
                        {read_at === null ? (
                            'Nobody read it yet.'
                        ) : (
                            <>
                                Last read <RelativeTime date={read_at} />.
                            </>
                        )}
                    </p>
                )}
                {url !== null && (
                    <div className="space-y-2">
                        <CopyField label={`Address for ${title}`} value={url} />
                        <p className="text-muted-foreground">
                            Give it only to the channel: who has it reads every
                            price at once.
                        </p>
                    </div>
                )}
                <ul className="list-disc space-y-1 pl-5 text-muted-foreground">
                    {notes.map((note) => (
                        <li key={note}>{note}</li>
                    ))}
                </ul>
            </div>
        </SectionCard>
    );
}

Channels.layout = {
    breadcrumbs: [{ title: 'Sales channels', href: channelsAddress }],
};
