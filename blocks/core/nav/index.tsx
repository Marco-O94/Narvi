import { Menu } from 'lucide-react';
import { DetailsMenu } from '@/components/ui/details-menu';
import { PageLink } from '@/components/ui/page-link';
import { BlockText } from '@/lib/block-text';
import { own } from '@/lib/own';
import { safeUrl } from '@/lib/safe-url';

const layouts = {
    horizontal: 'flex-wrap gap-x-8',
    vertical: 'flex-col items-start',
};

type Props = {
    label: string;
    links: { label: string; href: string }[];
    layout?: keyof typeof layouts;
    fold?: 'never' | 'phone';
    menuLabel?: string;
};

export default function Nav({
    label,
    links,
    layout = 'horizontal',
    fold = 'never',
    menuLabel = 'Menu',
}: Props) {
    const folds = fold === 'phone';
    const items = links.map((link, index) => (
        // With the text as the key, the builder would lose the one being written at each letter.
        // eslint-disable-next-line react/no-array-index-key
        <li key={index} className="min-w-0">
            <PageLink
                href={safeUrl(link.href)}
                className="inline-flex min-h-11 max-w-full items-center rounded-sm text-base font-medium text-current/80 underline-offset-4 transition-colors hover:text-current hover:underline focus-visible:outline-2 focus-visible:outline-current aria-[current=page]:text-current aria-[current=page]:underline aria-[current=page]:decoration-2"
            >
                <span className="min-w-0 wrap-break-word">
                    <BlockText at={`links/${index}/label`} value={link.label} />
                </span>
            </PageLink>
        </li>
    ));

    return (
        <nav aria-label={label}>
            {/* Safari drops the list semantics of an unstyled list without the role. */}
            <ul
                role="list"
                className={`${folds ? 'hidden @2xl:flex' : 'flex'} ${own(layouts, layout)}`}
            >
                {items}
            </ul>
            {/* The same links once more, of which the width of the page shows one: so the menu opens without JavaScript. */}
            {folds && (
                <DetailsMenu className="relative w-40 max-w-full @2xl:hidden">
                    <summary className="flex min-h-11 cursor-pointer list-none items-center justify-between gap-2 rounded-md border border-current/50 px-3 text-base font-medium hover:border-current focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-current [&::-webkit-details-marker]:hidden">
                        <span className="min-w-0 wrap-break-word">
                            <BlockText at="menuLabel" value={menuLabel} />
                        </span>
                        <Menu aria-hidden="true" className="size-4 shrink-0" />
                    </summary>
                    {/* Over what comes next, as wide as the button so that it never leaves the page. */}
                    <ul
                        role="list"
                        className="absolute inset-x-0 top-full z-10 mt-1 max-h-80 overflow-y-auto rounded-md border bg-card px-3 py-1 text-card-foreground shadow-raised"
                    >
                        {items}
                    </ul>
                </DetailsMenu>
            )}
        </nav>
    );
}
