import { CircleAlert, ExternalLink, ImageOff, Trash2 } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { PageHeader } from '@/components/page';
import { RowMenu } from '@/components/row-menu';
import { SectionNav } from '@/components/section-nav';
import { StatusBadge } from '@/components/status-badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { cn } from '@/lib/utils';

/** What the three screens of a product have in common. */
export type ProductHead = {
    id: number;
    title: string;
    /** That of its page, once it is published. */
    path: string;
    code: string;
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

/** A link or a button inside a sentence. */
export const textLink =
    'rounded-sm underline underline-offset-4 outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50';

export function Picture({
    src,
    className = 'size-10',
}: {
    src: string | null;
    className?: string;
}) {
    return src ? (
        <img
            src={src}
            alt=""
            loading="lazy"
            className={cn(
                'shrink-0 rounded-md bg-muted object-cover',
                className,
            )}
        />
    ) : (
        <span
            className={cn(
                'flex shrink-0 items-center justify-center rounded-md bg-muted text-muted-foreground',
                className,
            )}
        >
            <ImageOff aria-hidden="true" className="size-5" />
        </span>
    );
}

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
                    <>
                        <StatusBadge
                            state={head.published ? 'done' : 'draft'}
                            quiet
                        >
                            {head.published ? 'Published' : 'Draft'}
                        </StatusBadge>
                        {head.published && (
                            <span className="ml-3">{head.path}</span>
                        )}
                        <span className="ml-3">{head.code}</span>
                    </>
                }
                actions={
                    <>
                        <RowMenu label={`More actions for ${head.title}`} boxed>
                            {menu}
                            <DropdownMenuItem
                                variant="destructive"
                                onSelect={() => setDeleting(true)}
                            >
                                <Trash2 />
                                Delete product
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
                                    View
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
                label="Parts of the product"
                value={part}
                items={[
                    { id: 'product', title: 'Product', href: own },
                    {
                        id: 'prices',
                        title: 'Prices',
                        href: `${own}/prices`,
                        badge: head.waiting > 0 && (
                            <StatusBadge state="waits">
                                {head.waiting === 1
                                    ? '1 waits'
                                    : `${head.waiting} wait`}
                            </StatusBadge>
                        ),
                    },
                    {
                        id: 'channels',
                        title: 'Channels',
                        href: `${own}/channels`,
                        badge: head.problems > 0 && (
                            <StatusBadge state="improve">
                                {head.problems} to repair
                            </StatusBadge>
                        ),
                    },
                ]}
            />
            <ConfirmDialog
                open={deleting}
                onOpenChange={setDeleting}
                title={`Delete ${head.title}?`}
                description="Visitors stop seeing it, and sales channels take a long time to show a product again: for one that is only sold out, set the stock to 0. You can restore it from the list of the deleted ones. Its codes are never used again."
                confirmLabel="Delete product"
                data={{ revision }}
                conflictHint="Reload to see it as it is."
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
                <AlertTitle>Not saved</AlertTitle>
                <AlertDescription>
                    <p>
                        {places.length === 1
                            ? 'One field needs you: '
                            : `${places.length} fields need you: `}
                        {shown.map(({ key, label, go }, index) => (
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
                        ))}
                        {places.length > shown.length && ' and others'}. What
                        you wrote is still here.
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
    { title: 'Products', href: address },
    {
        title: head?.title ?? 'New product',
        href: head ? `${address}/${head.id}` : address,
    },
    ...(part && head ? [{ title: part, href: `${address}/${head.id}` }] : []),
];
