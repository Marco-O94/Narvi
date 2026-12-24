import { Form, Link, usePage } from '@inertiajs/react';
import { ArrowRight, Search } from 'lucide-react';
import { useId } from 'react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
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
            aria-label={`${label}, pages`}
            className="flex flex-wrap items-center justify-between gap-3"
        >
            <p className="text-sm text-muted-foreground tabular-nums max-sm:hidden">
                {list.from} to {list.to} of {list.total}
            </p>
            <ul className="flex items-center gap-1 max-sm:w-full max-sm:justify-between">
                <li>{item(list.links[0].url, 'Previous page', 'Previous')}</li>
                <li className="text-sm text-muted-foreground tabular-nums sm:hidden">
                    {numbers.find(({ active }) => active)?.label} of{' '}
                    {numbers.at(-1)!.label}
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
                                `Page ${link.label}`,
                                link.label,
                                link.active,
                            )
                        )}
                    </li>
                ))}
                <li>{item(list.links.at(-1)!.url, 'Next page', 'Next')}</li>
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
    const id = useId();

    if (list.total === 0 && list.search === '') {
        return null;
    }

    const address = url.split('?')[0];

    return (
        <Form
            // Another search in the address, such as after Back, gives a new field.
            key={list.search}
            action={address}
            method="get"
            options={{ preserveScroll: true, preserveState: true }}
            role="search"
            aria-label={label}
            className="flex min-w-0 flex-1 items-center gap-3"
        >
            {Object.entries(filters).map(([filter, value]) => (
                <input key={filter} type="hidden" name={filter} value={value} />
            ))}
            <Label htmlFor={id} className="sr-only">
                {label}
            </Label>
            <div className="relative w-full max-w-sm">
                <Search
                    aria-hidden="true"
                    className="pointer-events-none absolute inset-y-0 left-3 my-auto size-4 text-muted-foreground"
                />
                <Input
                    id={id}
                    type="search"
                    name={name}
                    defaultValue={list.search}
                    placeholder={label}
                    maxLength={255}
                    className="pr-10 pl-9"
                />
                <Button
                    variant="ghost"
                    size="icon"
                    className="absolute inset-y-0 right-0 text-muted-foreground"
                >
                    <ArrowRight />
                    <span className="sr-only">Search</span>
                </Button>
            </div>
            {list.search !== '' && (
                <Button variant="link" size="sm" className="px-0" asChild>
                    <Link
                        href={address}
                        data={filters}
                        preserveScroll
                        preserveState
                    >
                        Clear
                    </Link>
                </Button>
            )}
        </Form>
    );
}
