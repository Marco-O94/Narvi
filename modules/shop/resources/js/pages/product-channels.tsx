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
import { t, tx } from '@/lib/t';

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
            <Head title={t('Channels of :title', { title: product.title })} />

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
                    title={t('Where it goes')}
                    description={
                        product.category === null
                            ? t(
                                  'It has no category, so it is out unless you choose here.',
                              )
                            : isInNone
                              ? tx(
                                    ':category is in no channel yet. Choose under <channels>Sales channels</channels>.',
                                    {
                                        category: product.category,
                                        channels: (words) => (
                                            <Link
                                                href={channelsAddress}
                                                className={textLink}
                                            >
                                                {words}
                                            </Link>
                                        ),
                                    },
                                )
                              : undefined
                    }
                    flush
                >
                    <DataTable
                        columns={[
                            { title: t('Channel'), width: '24%' },
                            { title: t('In or out'), width: '32%' },
                            { title: t('State'), width: '17%' },
                            { title: t('Why'), width: '27%' },
                        ]}
                    >
                        {channels.map((channel) => (
                            <DataTableRow key={channel.name}>
                                <NameCell
                                    title={channel.title}
                                    meta={
                                        channel.connected
                                            ? undefined
                                            : t('Not connected')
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
                                                ? ''
                                                : channel.category === null
                                                  ? t(
                                                        ':category is not chosen here',
                                                        {
                                                            category:
                                                                product.category,
                                                        },
                                                    )
                                                  : t(
                                                        channel.category ===
                                                            'in'
                                                            ? ':category is in here'
                                                            : ':category is out here',
                                                        {
                                                            category:
                                                                product.category,
                                                        },
                                                    )
                                        }
                                    />
                                </DataCell>
                            </DataTableRow>
                        ))}
                    </DataTable>
                </SectionCard>

                <SectionCard
                    icon={Wrench}
                    title={t('What to repair')}
                    description={
                        rows.length > 0 &&
                        t('An error leaves the product out of the file.')
                    }
                    flush={rows.length > 0}
                >
                    {rows.length === 0 ? (
                        <p className="text-sm/6">
                            {t('The check found nothing to change.')}
                        </p>
                    ) : (
                        <DataTable
                            columns={[
                                { title: t('Problem'), width: '37%' },
                                ...channels.map(({ title }) => ({
                                    title: title.split(' ')[0],
                                    width: '11%',
                                })),
                                { title: t('Repair'), hidden: true },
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
                                                <span className="sr-only">
                                                    {t('Fine')}
                                                </span>
                                            ) : (
                                                <span>
                                                    {t(
                                                        row.found[name] ===
                                                            'error'
                                                            ? 'Error'
                                                            : 'Warning',
                                                    )}
                                                </span>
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
        return null;
    }

    if (channel.problems.some(({ severity }) => severity === 'error')) {
        return (
            <StatusBadge state="error" quiet>
                {t('Left out')}
            </StatusBadge>
        );
    }

    return channel.connected ? (
        <StatusBadge state="done" quiet>
            {t('In the file')}
        </StatusBadge>
    ) : (
        <StatusBadge state="off" quiet>
            {t('No file yet')}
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
                    row.detail = problem.message.replaceAll(
                        title,
                        (_, at: number) =>
                            t(at === 0 ? 'The channel' : 'the channel'),
                    );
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
                title: t('The brand is missing'),
                detail: t(
                    'For what you make yourself it is the name of your shop.',
                ),
                repair: at('brand', t('Write the brand')),
            };
        case 'title':
            return {
                ...(rule === 'capitals'
                    ? {
                          title: t('The title is in capital letters'),
                          detail: t('Channels take them for shouting.'),
                      }
                    : {
                          title: t('The title speaks of free shipping'),
                          detail: t('A title only says what the product is.'),
                      }),
                repair: at('title', t('Change the title')),
            };
        case 'status':
            return {
                title: t('It is a draft'),
                detail: t('Visitors cannot open its page.'),
                repair: { label: t('Open the product'), href: editor },
            };
        case 'link':
            return rule === 'address'
                ? { title: t('The site has no public address'), repair: null }
                : {
                      title: t(
                          'The site does not have the language of the file',
                      ),
                      repair: {
                          label: t('Open Integrations'),
                          href: '/admin/integrations',
                      },
                  };
        case 'translations':
            return {
                title: t(
                    own === 'description'
                        ? 'A description is missing'
                        : 'It has no texts in the language of the file',
                ),
                repair: at(`${index}-title`, t('Write the texts')),
            };
        case 'description':
            return {
                title: t('The description is missing'),
                repair: at('description', t('Write the description')),
            };
        case 'vat_rate':
            return {
                title: t('The VAT rate is missing'),
                repair: at('vat_rate', t('Write the rate')),
            };
        case 'options':
            return {
                title: t('An option has no kind'),
                repair: at('variants', t('Choose the kind')),
            };
        case 'variants':
            return variantWords(own, index, sku, editor, at);
        default:
            return {
                title:
                    {
                        missing:
                            index === undefined
                                ? t('It has no picture')
                                : t('A picture is gone'),
                        dimensions: t('The picture is too small'),
                        bytes: t('The picture is too heavy'),
                    }[rule] ?? t('The picture cannot be read'),
                repair: at('pictures', t('Change the picture')),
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
                title:
                    sku === null
                        ? t('A variant has no price')
                        : t(':sku has no price', { sku }),
                repair: { label: t('Set the price'), href: `${editor}/prices` },
            };
        case 'gtin':
            return {
                title: t('The GTIN of :sku is wrong', { sku: String(sku) }),
                repair: at(`gtin-${index}`, t('Correct the GTIN')),
            };
        case 'options':
            return {
                title: t('The title of :sku is too long', { sku: String(sku) }),
                repair: at('title', t('Change the title')),
            };
        default:
            return {
                title: t(':sku is sold in advance', { sku: String(sku) }),
                repair: at('variants', t('Change the variant')),
            };
    }
}

ProductChannels.layout = ({ product }: ProductChannelsProps) => ({
    breadcrumbs: productBreadcrumbs(product, 'Channels'),
});
