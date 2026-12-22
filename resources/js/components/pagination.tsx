import { Form, Link, usePage } from '@inertiajs/react';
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
            variant: active ? 'default' : 'outline',
            'aria-label': name,
            'aria-current': active ? 'page' : undefined,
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

    return (
        <nav
            aria-label={`${label}, pages`}
            className="flex flex-wrap items-center justify-between gap-3"
        >
            <p className="text-sm text-muted-foreground">
                {list.from} to {list.to} of {list.total}
            </p>
            <ul className="flex flex-wrap items-center gap-1">
                <li>{item(list.links[0].url, 'Previous page', 'Previous')}</li>
                {list.links.slice(1, -1).map((link, index) => (
                    <li key={link.url ?? `gap-${index}`}>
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
}: {
    list: List;
    label: string;
    name?: string;
}) {
    const { url } = usePage();
    const id = useId();

    if (list.total === 0 && list.search === '') {
        return null;
    }

    return (
        <Form
            // Another search in the address, such as after Back, gives a new field.
            key={list.search}
            action={url.split('?')[0]}
            method="get"
            options={{ preserveScroll: true, preserveState: true }}
            role="search"
            aria-label={label}
            className="grid max-w-md gap-2"
        >
            <Label htmlFor={id}>{label}</Label>
            <div className="flex gap-2">
                <Input
                    id={id}
                    type="search"
                    name={name}
                    defaultValue={list.search}
                    maxLength={255}
                />
                <Button variant="outline">Search</Button>
            </div>
        </Form>
    );
}
