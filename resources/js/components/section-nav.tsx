import { Link } from '@inertiajs/react';
import { CircleAlert } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useEffect, useRef } from 'react';
import type { ComponentProps, ReactNode } from 'react';
import { t } from '@/lib/t';
import { cn } from '@/lib/utils';

export type SectionNavItem = {
    id: string;
    title: string;
    icon?: LucideIcon;
    /** With an address the section is a page of its own. */
    href?: ComponentProps<typeof Link>['href'];
    count?: number;
    /** A StatusBadge, for what waits in the section. */
    badge?: ReactNode;
    /** The section holds something to fix. */
    invalid?: boolean;
};

/**
 * The sections of a screen. Links and buttons, not tabs: they need no arrow keys, and one look serves both the sections
 * that are pages and those that are not.
 */
export function SectionNav({
    label,
    items,
    value,
    onSelect,
    column = false,
}: {
    label: string;
    items: SectionNavItem[];
    /** The id of the current section. */
    value: string;
    /** For the sections without an address. */
    onSelect?: (id: string) => void;
    /**
     * Always in sight, under a sticky PageHeader: a column on a desktop, and a row on a smaller window. Put it in a "lg:grid"
     * with the content.
     */
    column?: boolean;
}) {
    const list = useRef<HTMLUListElement>(null);

    // Not scrollIntoView, which would move the page too.
    useEffect(() => {
        const current =
            list.current?.querySelector<HTMLElement>('[aria-current]');

        if (list.current && current) {
            list.current.scrollLeft =
                current.parentElement!.offsetLeft -
                (list.current.clientWidth - current.offsetWidth) / 2;
        }
    }, [value]);

    return (
        <nav
            aria-label={label}
            data-bar={column ? 'sections' : undefined}
            className={cn(
                'border-b',
                column &&
                    // A window too low for both, such as at a zoom of 400%, keeps only the header in sight.
                    'sticky top-30 z-9 -mx-4 mb-6 bg-background px-4 sm:top-34 md:-mx-8 md:px-8 lg:top-40 lg:mx-0 lg:mb-0 lg:self-start lg:border-0 lg:px-0 [@media(height<30rem)]:max-lg:static',
            )}
        >
            {/* The text of the first one is in line with the page, and not its edge. */}
            <ul
                ref={list}
                className={cn(
                    'relative -mx-3 flex overflow-x-auto',
                    column && 'lg:mx-0 lg:flex-col lg:gap-0.5',
                )}
            >
                {items.map((item) => {
                    const { id, title, href, count, badge, invalid } = item;
                    const current = id === value;
                    const className = cn(
                        'relative flex h-11 items-center gap-1.5 rounded-md px-3 text-sm whitespace-nowrap text-muted-foreground transition-colors outline-none after:absolute after:inset-x-3 after:bottom-0 after:hidden after:h-0.5 after:bg-primary hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:ring-inset aria-[current]:text-foreground aria-[current]:after:block',
                        column &&
                            // As an item of the menu of the panel.
                            'lg:h-9 lg:w-full lg:gap-2 lg:after:inset-x-auto lg:after:bottom-auto lg:after:left-0 lg:after:h-4 lg:after:w-[3px] lg:after:rounded-full lg:hover:bg-muted lg:aria-[current]:bg-muted',
                    );
                    const content = (
                        <>
                            {item.icon && (
                                <item.icon
                                    aria-hidden="true"
                                    className="size-4 shrink-0"
                                />
                            )}
                            {title}
                            {count !== undefined && (
                                <span className="text-xs text-muted-foreground tabular-nums">
                                    {count}
                                </span>
                            )}
                            {badge}
                            {invalid && (
                                <>
                                    <CircleAlert
                                        aria-hidden="true"
                                        className="size-4 text-danger"
                                    />
                                    <span className="sr-only">
                                        {t('has problems')}
                                    </span>
                                </>
                            )}
                        </>
                    );

                    return (
                        <li
                            key={id}
                            // Only for the keyboard: under a pointer it would move away before the click.
                            onFocus={({ target }) => {
                                if (target.matches(':focus-visible')) {
                                    target.scrollIntoView({
                                        block: 'nearest',
                                        inline: 'nearest',
                                    });
                                }
                            }}
                        >
                            {href ? (
                                <Link
                                    href={href}
                                    prefetch
                                    aria-current={current ? 'page' : undefined}
                                    className={className}
                                >
                                    {content}
                                </Link>
                            ) : (
                                <button
                                    type="button"
                                    aria-current={current || undefined}
                                    onClick={() => onSelect?.(id)}
                                    className={className}
                                >
                                    {content}
                                </button>
                            )}
                        </li>
                    );
                })}
            </ul>
        </nav>
    );
}
