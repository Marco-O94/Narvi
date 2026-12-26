import { Link, router, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { SearchField } from '@/components/search-field';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/t';
import type { Paginated } from '@/types';

type List = Paginated<unknown>;

/** The pages of a list. Shows nothing when all of it fits in one. */
export function Pagination({
    list,
    label,
    onSelect,
}: {
    list: List;
    /** What the list holds, such as "Images". */
    label: string;
    /** For a list that is not in the address of the screen. Without it the numbers are links. */
    onSelect?: (url: string) => void;
}) {
    if (list.links.length <= 3) {
        return null;
    }

    const item = (
        url: string | null,
        name: string,
        text: ReactNode = name,
        active = false,
    ) => {
        const button = {
            size: 'sm',
            variant: 'ghost',
            'aria-label': name,
            'aria-current': active ? 'page' : undefined,
            className: 'aria-[current]:bg-accent tabular-nums',
        } as const;

        if (url === null) {
            return (
                <Button {...button} type="button" disabled>
                    {text}
                </Button>
            );
        }

        return onSelect ? (
            <Button {...button} type="button" onClick={() => onSelect(url)}>
                {text}
            </Button>
        ) : (
            <Button {...button} asChild>
                <Link href={url}>{text}</Link>
            </Button>
        );
    };

    const numbers = list.links.slice(1, -1);

    return (
        <nav
            aria-label={t(':label, pages', { label })}
            className="flex flex-wrap items-center justify-between gap-3"
        >
            <p className="text-sm text-muted-foreground tabular-nums max-sm:hidden">
                {t(':from to :to of :total', {
                    from: list.from ?? 0,
                    to: list.to ?? 0,
                    total: list.total,
                })}
            </p>
            <ul className="flex items-center gap-1 max-sm:w-full max-sm:justify-between">
                <li>
                    {item(
                        list.links[0].url,
                        t('Previous page'),
                        t('Previous', {}, 'page'),
                    )}
                </li>
                <li className="text-sm text-muted-foreground tabular-nums sm:hidden">
                    {t(':page of :pages', {
                        page: numbers.find(({ active }) => active)?.label ?? '',
                        pages: numbers.at(-1)!.label,
                    })}
                </li>
                {numbers.map((link, index) => (
                    <li
                        key={link.url ?? `gap-${index}`}
                        className="max-sm:hidden"
                    >
                        {link.url === null ? (
                            <span className="px-1 text-muted-foreground">
                                …
                            </span>
                        ) : (
                            item(
                                link.url,
                                t('Page :number', { number: link.label }),
                                link.label,
                                link.active,
                            )
                        )}
                    </li>
                ))}
                <li>
                    {item(
                        list.links.at(-1)!.url,
                        t('Next page'),
                        t('Next', {}, 'page'),
                    )}
                </li>
            </ul>
        </nav>
    );
}

/** The search of a list whose state is in the address of the screen. */
export function ListSearch({
    list,
    label,
    name = 'search',
    filters = {},
}: {
    list: List;
    label: string;
    name?: string;
    /** What the address says beside the search, which stays when that changes. */
    filters?: Record<string, string>;
}) {
    const { url } = usePage();

    if (list.total === 0 && list.search === '') {
        return null;
    }

    return (
        <SearchField
            label={label}
            value={list.search}
            onEnter
            shortcut
            results={list.total}
            className="max-w-sm"
            onSearch={(text) =>
                router.get(
                    url.split(/[?#]/)[0],
                    { ...filters, ...(text && { [name]: text }) },
                    { preserveScroll: true, preserveState: true },
                )
            }
        />
    );
}
