import { Head, Link } from '@inertiajs/react';
import { Share2, Wrench } from 'lucide-react';
import {
    DataCell,
    DataTable,
    DataTableRow,
    NameCell,
} from '@/components/data-table';
import { Page } from '@/components/page';
import { SectionCard } from '@/components/section-card';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import {
    AskedChoices,
    channelsAddress,
    ChoiceSegments,
    Why,
} from '@/pages/modules/shop/channel-parts';
import type { Chosen, Problem } from '@/pages/modules/shop/channel-parts';
import {
    productBreadcrumbs,
    ProductHeader,
    textLink,
} from '@/pages/modules/shop/product-parts';
import type { ProductHead } from '@/pages/modules/shop/product-parts';

type ProductChannel = Chosen & {
    name: string;
    title: string;
    connected: boolean;
    /** What was chosen for the category. */
    category: 'in' | 'out' | null;
    problems: Problem[];
};

export type ProductChannelsProps = {
    /** With the name of its category. */
    product: ProductHead & { category: string | null };
    channels: ProductChannel[];
    mayChange: boolean;
};

const isIn = ({ choice, category }: ProductChannel) =>
    (choice === null || choice === 'category' ? category : choice) === 'in';

export default function ProductChannels({
    product,
    channels,
    mayChange,
}: ProductChannelsProps) {
    const rows = repairs(channels, product.id);
    const isInNone = channels.every(({ category }) => category !== 'in');

    return (
        <>
            <Head title={`Channels of ${product.title}`} />

            <Page>
                <ProductHeader head={product} part="channels" />

                <AskedChoices
                    choices={channels.flatMap(({ waiting, choice, title }) =>
                        waiting
                            ? [
                                  {
                                      waiting,
                                      title,
                                      now: choice ?? 'category',
                                      name: product.title,
                                  },
                              ]
                            : [],
                    )}
                    mayChange={mayChange}
                />

                <SectionCard
                    icon={Share2}
                    title="Where it goes"
                    description={
                        <>
                            {product.category === null
                                ? 'It has no category to follow, so it is out unless you choose for this product alone'
                                : `It follows its category, ${product.category}, unless you choose for this product alone`}
                            {product.category !== null && isInNone
                                ? `. ${product.category} is in no channel yet: `
                                : '. Categories are chosen under '}
                            <Link href={channelsAddress} className={textLink}>
                                Sales channels
                            </Link>
                            .
                        </>
                    }
                    flush
                >
                    <DataTable
                        columns={[
                            { title: 'Channel', width: '24%' },
                            { title: 'In or out', width: '32%' },
                            { title: 'State', width: '17%' },
                            { title: 'Why', width: '27%' },
                        ]}
                    >
                        {channels.map((channel) => (
                            <DataTableRow key={channel.name}>
                                <NameCell
                                    title={channel.title}
                                    meta={
                                        channel.connected
                                            ? 'Connected'
                                            : 'Not connected'
                                    }
                                />
                                <DataCell>
                                    <ChoiceSegments
                                        channel={channel}
                                        of={{ product: product.id }}
                                        name={product.title}
                                        choice={channel.choice}
                                        mayChange={mayChange}
                                        label={channel.title}
                                    />
                                </DataCell>
                                <DataCell>
                                    <State channel={channel} />
                                </DataCell>
                                <DataCell>
                                    <Why
                                        chosen={channel}
                                        unchosen={
                                            product.category === null
                                                ? 'It has no category'
                                                : channel.category === null
                                                  ? `${product.category} is not chosen here`
                                                  : `${product.category} is ${channel.category} here`
                                        }
                                    />
                                </DataCell>
                            </DataTableRow>
                        ))}
                    </DataTable>
                </SectionCard>

                <SectionCard
                    icon={Wrench}
                    title="What to repair"
                    description="The check of Narvi, before the channel says it. An error leaves the product out of the file, a warning does not."
                    flush={rows.length > 0}
                >
                    {rows.length === 0 ? (
                        <p className="text-sm/6">
                            The check found nothing to change.
                        </p>
                    ) : (
                        <DataTable
                            columns={[
                                { title: 'Problem', width: '37%' },
                                ...channels.map(({ title }) => ({
                                    title: title.split(' ')[0],
                                    width: '11%',
                                })),
                                { title: 'Repair', hidden: true },
                            ]}
                        >
                            {rows.map((row) => (
                                <DataTableRow key={row.key}>
                                    <NameCell
                                        title={row.title}
                                        meta={row.detail}
                                    />
                                    {channels.map(({ name }) => (
                                        <DataCell
                                            key={name}
                                            className={
                                                row.found[name] === 'error'
                                                    ? 'font-medium [&>span]:text-danger'
                                                    : row.found[name] &&
                                                      'font-medium [&>span]:text-warning'
                                            }
                                        >
                                            {row.found[name] === undefined ? (
                                                <span className="text-muted-foreground">
                                                    Fine
                                                </span>
                                            ) : (
                                                <StatusBadge
                                                    quiet
                                                    state={
                                                        row.found[name] ===
                                                        'error'
                                                            ? 'error'
                                                            : 'improve'
                                                    }
                                                >
                                                    {row.found[name] === 'error'
                                                        ? 'Error'
                                                        : 'Warning'}
                                                </StatusBadge>
                                            )}
                                        </DataCell>
                                    ))}
                                    <DataCell className="text-right">
                                        {row.repair && (
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                asChild
                                            >
                                                <Link href={row.repair.href}>
                                                    {row.repair.label}
                                                </Link>
                                            </Button>
                                        )}
                                    </DataCell>
                                </DataTableRow>
                            ))}
                        </DataTable>
                    )}
                </SectionCard>
            </Page>
        </>
    );
}

function State({ channel }: { channel: ProductChannel }) {
    if (!isIn(channel)) {
        return (
            <StatusBadge state="off" quiet>
                Out
            </StatusBadge>
        );
    }

    if (channel.problems.some(({ severity }) => severity === 'error')) {
        return (
            <StatusBadge state="error" quiet>
                In, but left out
            </StatusBadge>
        );
    }

    return channel.connected ? (
        <StatusBadge state="done" quiet>
            In the file
        </StatusBadge>
    ) : (
        <StatusBadge state="off" quiet>
            In, no file yet
        </StatusBadge>
    );
}

type Repair = {
    key: string;
    title: string;
    detail: string;
    /** The different words of the channels, without their names. */
    said: string[];
    /** By the name of the channel. */
    found: Record<string, Problem['severity']>;
    repair: { label: string; href: string } | null;
};

/** One row for each problem, whichever channels say it. */
function repairs(channels: ProductChannel[], product: number): Repair[] {
    const rows = new Map<string, Repair>();

    for (const { name, title, problems } of channels) {
        for (const problem of problems) {
            // The same words but for the name of the channel.
            const shared = problem.message.replaceAll(title, '');
            // As Feed::warnings() counts them.
            const key = `${problem.field} ${problem.rule}`;
            const row = rows.get(key);

            if (row) {
                row.found[name] = problem.severity;

                if (!row.said.includes(shared)) {
                    // Such as another limit: each says its own.
                    row.said.push(shared);
                    row.detail = `${row.detail} ${problem.message}`;
                } else if (row.said.length === 1) {
                    row.detail = problem.message
                        .replaceAll(title, 'the channel')
                        .replace(/^the channel/, 'The channel');
                }
            } else {
                rows.set(key, {
                    key,
                    title: '',
                    detail: problem.message,
                    said: [shared],
                    found: { [name]: problem.severity },
                    repair: null,
                });
            }

            Object.assign(rows.get(key)!, wordsOf(problem, product));
        }
    }

    return [...rows.values()];
}

/** The short name of a problem, and the field that repairs it. Fields and rules are those of Feed::found(). */
function wordsOf(
    { field, rule, sku }: Problem,
    product: number,
): Partial<Repair> & Pick<Repair, 'title' | 'repair'> {
    const editor = `/admin/shop/products/${product}`;
    const [part, index, own] = field.split('.');
    const at = (id: string, label: string) => ({
        label,
        href: `${editor}#${id}`,
    });

    switch (part) {
        case 'brand':
            return {
                title: 'The brand is missing',
                detail: 'For what you make yourself it is the name of your shop.',
                repair: at('brand', 'Write the brand'),
            };
        case 'title':
            return {
                ...(rule === 'capitals'
                    ? {
                          title: 'The title is in capital letters',
                          detail: 'Channels take them for shouting.',
                      }
                    : {
                          title: 'The title speaks of free shipping',
                          detail: 'A title only says what the product is.',
                      }),
                repair: at('title', 'Change the title'),
            };
        case 'status':
            return {
                title: 'It is a draft',
                detail: 'Visitors cannot open its page.',
                repair: { label: 'Open the product', href: editor },
            };
        case 'link':
            return rule === 'address'
                ? { title: 'The site has no public address', repair: null }
                : {
                      title: 'The site does not have the language of the file',
                      repair: {
                          label: 'Open Integrations',
                          href: '/admin/integrations',
                      },
                  };
        case 'translations':
            return {
                title:
                    own === 'description'
                        ? 'A description is missing'
                        : 'It has no texts in the language of the file',
                repair: at(`${index}-title`, 'Write the texts'),
            };
        case 'description':
            return {
                title: 'The description is missing',
                repair: at('description', 'Write the description'),
            };
        case 'vat_rate':
            return {
                title: 'The VAT rate is missing',
                repair: at('vat_rate', 'Write the rate'),
            };
        case 'options':
            return {
                title: 'An option has no kind',
                repair: at('variants', 'Choose the kind'),
            };
        case 'variants':
            return variantWords(own, index, sku, editor, at);
        default:
            return {
                title:
                    {
                        missing:
                            index === undefined
                                ? 'It has no picture'
                                : 'A picture is gone',
                        dimensions: 'The picture is too small',
                        bytes: 'The picture is too heavy',
                    }[rule] ?? 'The picture cannot be read',
                repair: at('pictures', 'Change the picture'),
            };
    }
}

function variantWords(
    field: string,
    index: string,
    sku: string | null,
    editor: string,
    at: (id: string, label: string) => { label: string; href: string },
): Pick<Repair, 'title' | 'repair'> {
    switch (field) {
        case 'price':
            return {
                title: `${sku ?? 'A variant'} has no price`,
                repair: { label: 'Set the price', href: `${editor}/prices` },
            };
        case 'gtin':
            return {
                title: `The GTIN of ${sku} is wrong`,
                repair: at(`gtin-${index}`, 'Correct the GTIN'),
            };
        case 'options':
            return {
                title: `The title of ${sku} is too long`,
                repair: at('title', 'Change the title'),
            };
        default:
            return {
                title: `${sku} is sold in advance`,
                repair: at('variants', 'Change the variant'),
            };
    }
}

ProductChannels.layout = ({ product }: ProductChannelsProps) => ({
    breadcrumbs: productBreadcrumbs(product, 'Channels'),
});
