import { Link } from '@inertiajs/react';
import { CircleAlert } from 'lucide-react';
import { useEffect, useRef } from 'react';
import type { ComponentProps, ReactNode } from 'react';

export type SectionNavItem = {
    id: string;
    title: string;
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
}: {
    label: string;
    items: SectionNavItem[];
    /** The id of the current section. */
    value: string;
    /** For the sections without an address. */
    onSelect?: (id: string) => void;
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
        <nav aria-label={label} className="border-b">
            {/* The text of the first one is in line with the page, and not its edge. */}
            <ul ref={list} className="relative -mx-3 flex overflow-x-auto">
                {items.map(({ id, title, href, count, badge, invalid }) => {
                    const current = id === value;
                    const className =
                        'relative flex h-11 items-center gap-1.5 rounded-md px-3 text-sm whitespace-nowrap text-muted-foreground transition-colors outline-none after:absolute after:inset-x-3 after:bottom-0 after:hidden after:h-0.5 after:bg-primary hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:ring-inset aria-[current]:font-medium aria-[current]:text-foreground aria-[current]:after:block';
                    const content = (
                        <>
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
                                        has problems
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
