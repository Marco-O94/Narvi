import { Head, Link } from '@inertiajs/react';
import { Page, PageHeader } from '@/components/page';
import { SectionCard } from '@/components/section-card';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import {
    channelsAddress,
    ChoiceButtons,
    ChoiceHistory,
    Problems,
    Waiting,
} from '@/pages/modules/shop/channel-parts';
import type { Chosen, Problem } from '@/pages/modules/shop/channel-parts';

export type ProductChannelsProps = {
    product: {
        id: number;
        title: string;
        published: boolean;
        /** The name of its category. */
        category: string | null;
    };
    channels: (Chosen & {
        name: string;
        title: string;
        connected: boolean;
        /** What was chosen for the category. */
        category: 'in' | 'out' | null;
        problems: Problem[];
    })[];
    mayChange: boolean;
};

const address = '/admin/shop/products';

export default function ProductChannels({
    product,
    channels,
    mayChange,
}: ProductChannelsProps) {
    return (
        <>
            <Head title={`Channels of ${product.title}`} />

            <Page>
                <PageHeader
                    title={`Channels of ${product.title}`}
                    description="Where it goes, and what each channel would say about it. It goes where its category goes, unless you choose for this product alone."
                    actions={
                        <>
                            <Button variant="outline" asChild>
                                <Link href={channelsAddress}>
                                    Sales channels
                                </Link>
                            </Button>
                            <Button variant="outline" asChild>
                                <Link href={`${address}/${product.id}`}>
                                    Product
                                </Link>
                            </Button>
                        </>
                    }
                />

                <div className="max-w-3xl space-y-6">
                    {channels.map((channel) => {
                        const isOwn =
                            channel.choice !== null &&
                            channel.choice !== 'category';
                        const isIn =
                            (isOwn ? channel.choice : channel.category) ===
                            'in';
                        const isRefused = channel.problems.some(
                            ({ severity }) => severity === 'error',
                        );

                        return (
                            <SectionCard
                                key={channel.name}
                                title={channel.title}
                                description={
                                    isOwn
                                        ? 'Chosen for this product.'
                                        : product.category === null
                                          ? 'It has no category to follow, so it is out.'
                                          : `It follows its category, ${product.category}.`
                                }
                                action={
                                    <StatusBadge
                                        tone={
                                            !isIn
                                                ? 'neutral'
                                                : isRefused
                                                  ? 'danger'
                                                  : 'positive'
                                        }
                                    >
                                        {!isIn
                                            ? 'Out'
                                            : isRefused
                                              ? 'In, but left out'
                                              : 'In'}
                                    </StatusBadge>
                                }
                                footer={
                                    mayChange && (
                                        <ChoiceButtons
                                            channel={channel}
                                            of={{ product: product.id }}
                                            name={product.title}
                                            choice={channel.choice}
                                        />
                                    )
                                }
                            >
                                <div className="space-y-4">
                                    {!channel.connected && (
                                        <p className="text-sm/6 text-muted-foreground">
                                            Not connected, so it has no file
                                            yet.
                                        </p>
                                    )}
                                    {channel.waiting && (
                                        <Waiting
                                            waiting={channel.waiting}
                                            name={product.title}
                                            title={channel.title}
                                            mayChange={mayChange}
                                        />
                                    )}
                                    {channel.problems.length > 0 ? (
                                        <Problems problems={channel.problems} />
                                    ) : (
                                        <p className="text-sm/6">
                                            The check found nothing to change.
                                        </p>
                                    )}
                                    <ChoiceHistory entries={channel.history} />
                                </div>
                            </SectionCard>
                        );
                    })}
                </div>
            </Page>
        </>
    );
}

ProductChannels.layout = {
    breadcrumbs: [
        { title: 'Products', href: address },
        { title: 'Channels', href: address },
    ],
};
