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

const menus = {
    box: {
        // The menu is as wide as the button, so that it never leaves the page.
        details: 'relative w-40 max-w-full',
        summary:
            'min-h-11 justify-between gap-2 rounded-md border-current/50 px-3 hover:border-current',
        label: 'min-w-0 wrap-break-word',
        icon: 'size-4',
        list: 'top-full mt-1 max-h-80 rounded-md border bg-card px-3 py-1 text-card-foreground',
    },
    icon: {
        // Not "relative": the menu lies under the button, and is as wide as what is around: the header, the section or the markup block.
        details: '',
        summary:
            'size-12 justify-center rounded-full border-current hover:bg-current/10',
        label: 'sr-only',
        icon: 'size-5',
        list: 'mt-2 max-h-[70svh] border-y bg-background bg-(image:--texture) px-5 py-3 text-foreground',
    },
};

type Props = {
    label: string;
    links: { label: string; href: string }[];
    layout?: keyof typeof layouts;
    fold?: 'never' | 'phone';
    menuLabel?: string;
    menuLook?: keyof typeof menus;
};

export default function Nav({
    label,
    links,
    layout = 'horizontal',
    fold = 'never',
    menuLabel = 'Menu',
    menuLook = 'box',
}: Props) {
    const folds = fold === 'phone';
    const menu = own(menus, menuLook) ?? menus.box;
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
                <DetailsMenu className={`${menu.details} @2xl:hidden`}>
                    <summary
                        className={`flex cursor-pointer list-none items-center border text-base font-medium ${menu.summary} focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-current [&::-webkit-details-marker]:hidden`}
                    >
                        <span className={menu.label}>
                            <BlockText at="menuLabel" value={menuLabel} />
                        </span>
                        <Menu
                            aria-hidden="true"
                            className={`${menu.icon} shrink-0`}
                        />
                    </summary>
                    {/* Over what comes next. */}
                    <ul
                        role="list"
                        className={`absolute inset-x-0 z-10 overflow-y-auto shadow-raised ${menu.list}`}
                    >
                        {items}
                    </ul>
                </DetailsMenu>
            )}
        </nav>
    );
}
