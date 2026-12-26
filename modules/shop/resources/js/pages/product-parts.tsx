import { CircleAlert, ExternalLink, Trash2 } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { PageHeader } from '@/components/page';
import { Picture } from '@/components/picture';
import { RowMenu } from '@/components/row-menu';
import { SectionNav } from '@/components/section-nav';
import { StatusBadge } from '@/components/status-badge';
import { textLink } from '@/components/text-link';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { t, tn, tx } from '@/lib/t';

export { Picture } from '@/components/picture';
export { textLink } from '@/components/text-link';

/** What the three screens of a product have in common. */
export type ProductHead = {
    id: number;
    title: string;
    /** That of its page, once it is published. */
    path: string;
    published: boolean;
    revision: number;
    picture: string | null;
    /** What visitors are asked now. */
    price: { from: number; to: number; currency: string } | null;
    /** How many prices an agent asked for and nobody confirmed. */
    waiting: number;
    /** What to repair for the connected sales channels that get it. */
    problems: number;
};

const address = '/admin/shop/products';

/** The product and its three parts. Its first button is in "actions". */
export function ProductHeader({
    head,
    part,
    revision = head.revision,
    menu,
    publish,
    actions,
}: {
    head: ProductHead;
    part: 'product' | 'prices' | 'channels';
    /** What is open, when the server may know a later one. */
    revision?: number;
    /** More items of the menu, before the one that deletes. */
    menu?: ReactNode;
    /** For a draft, in the place of the link to its page. */
    publish?: ReactNode;
    actions?: ReactNode;
}) {
    const [deleting, setDeleting] = useState(false);
    const own = `${address}/${head.id}`;

    return (
        <div className="contents [&>[data-bar]]:border-transparent [&>nav]:mt-2 [&>nav]:mb-6">
            <PageHeader
                sticky
                media={
                    <Picture
                        src={head.picture}
                        className="size-14 max-sm:size-10"
                    />
                }
                title={head.title}
                description={
                    <StatusBadge
                        state={head.published ? 'done' : 'draft'}
                        quiet
                    >
                        {head.published
                            ? t('Published', {}, 'product')
                            : t('Draft')}
                    </StatusBadge>
                }
                actions={
                    <>
                        <RowMenu
                            label={t('More actions for :title', {
                                title: head.title,
                            })}
                            boxed
                        >
                            {menu}
                            <DropdownMenuItem
                                variant="destructive"
                                onSelect={() => setDeleting(true)}
                            >
                                <Trash2 />
                                {t('Delete product')}
                            </DropdownMenuItem>
                        </RowMenu>
                        {head.published ? (
                            <Button variant="outline" asChild>
                                <a
                                    href={head.path}
                                    target="_blank"
                                    rel="noreferrer"
                                >
                                    <ExternalLink aria-hidden="true" />
                                    {t('View')}
                                </a>
                            </Button>
                        ) : (
                            publish
                        )}
                        {actions}
                    </>
                }
            />
            <SectionNav
                label={t('Parts of the product')}
                value={part}
                items={[
                    { id: 'product', title: t('Product'), href: own },
                    {
                        id: 'prices',
                        title: t('Prices'),
                        href: `${own}/prices`,
                        badge: head.waiting > 0 && (
                            <StatusBadge state="waits">
                                {tn(':count waits|:count wait', head.waiting)}
                            </StatusBadge>
                        ),
                    },
                    {
                        id: 'channels',
                        title: t('Channels'),
                        href: `${own}/channels`,
                        badge: head.problems > 0 && (
                            <StatusBadge state="improve">
                                {t(':problems to repair', {
                                    problems: head.problems,
                                })}
                            </StatusBadge>
                        ),
                    },
                ]}
            />
            <ConfirmDialog
                open={deleting}
                onOpenChange={setDeleting}
                title={t('Delete :title?', { title: head.title })}
                description={t(
                    'Visitors stop seeing it, and sales channels take a long time to show a product again: for one that is only sold out, set the stock to 0. You can restore it from the list of the deleted ones. Its codes are never used again.',
                )}
                confirmLabel={t('Delete product')}
                data={{ revision }}
                conflictHint={t('Reload to see it as it is.')}
                form={{ action: own, method: 'delete' }}
            />
        </div>
    );
}

/** What the server refused, and the way to each. */
export function Refused({
    places,
}: {
    places: { key: string; label: string; go: () => void }[];
}) {
    const shown = places.slice(0, 5);

    return (
        places.length > 0 && (
            <Alert variant="destructive">
                <CircleAlert aria-hidden="true" />
                <AlertTitle>{t('Not saved')}</AlertTitle>
                <AlertDescription>
                    <p>
                        {tx(
                            places.length === 1
                                ? 'One field needs you: :fields. What you wrote is still here.'
                                : places.length > shown.length
                                  ? ':count fields need you: :fields and others. What you wrote is still here.'
                                  : ':count fields need you: :fields. What you wrote is still here.',
                            {
                                count: places.length,
                                fields: shown.map(
                                    ({ key, label, go }, index) => (
                                        <span key={key}>
                                            {index > 0 && ', '}
                                            <button
                                                type="button"
                                                className={textLink}
                                                onClick={go}
                                            >
                                                {label}
                                            </button>
                                        </span>
                                    ),
                                ),
                            },
                        )}
                    </p>
                </AlertDescription>
            </Alert>
        )
    );
}

export const productBreadcrumbs = (
    head: ProductHead | null,
    part?: 'Prices' | 'Channels',
) => [
    { title: t('Products'), href: address },
    {
        title: head?.title ?? t('New product'),
        href: head ? `${address}/${head.id}` : address,
    },
    ...(part && head
        ? [{ title: t(part), href: `${address}/${head.id}` }]
        : []),
];
