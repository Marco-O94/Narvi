import { useHttp } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Pagination } from '@/components/pagination';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import type { Paginated } from '@/types';

/** A list of the panel to choose from in a dialog: searched and paginated by the server. */
export function Library<Loaded>({
    label,
    hint,
    empty,
    address,
    listOf,
    children,
}: {
    /** What the list holds, such as "Images". */
    label: string;
    /** What the search looks in, such as "File name or alternative text". */
    hint: string;
    empty: { search: string; all: string };
    address: (search: string) => string;
    listOf: (loaded: Loaded) => Paginated<unknown>;
    children: (loaded: Loaded) => ReactNode;
}) {
    const { submit, processing } = useHttp<Record<string, never>, Loaded>({});
    const [loaded, setLoaded] = useState<Loaded | null>(null);
    const [failed, setFailed] = useState(false);
    const [search, setSearch] = useState('');
    const list = loaded === null ? null : listOf(loaded);

    const load = (url: string) => {
        setFailed(false);
        submit({ url, method: 'get' })
            .then(setLoaded)
            .catch(() => setFailed(true));
    };
    const find = () => load(address(search));

    useEffect(() => {
        find();
        // The functions of useHttp change on every render.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    return (
        <>
            {/* Not a form: its submit would reach the form of the editor. */}
            <div role="search" className="flex gap-2">
                <Input
                    type="search"
                    value={search}
                    maxLength={255}
                    aria-label={`Search by ${hint.toLowerCase()}`}
                    placeholder={hint}
                    onChange={(event) => setSearch(event.target.value)}
                    onKeyDown={(event) => {
                        if (event.key === 'Enter') {
                            event.preventDefault();

                            if (!processing) {
                                find();
                            }
                        }
                    }}
                />
                <Button
                    type="button"
                    variant="outline"
                    disabled={processing}
                    onClick={find}
                >
                    Search
                </Button>
            </div>

            {failed && (
                <div role="alert">
                    <InputError message="The library could not be loaded. Check your connection and that you are still signed in." />
                </div>
            )}
            <p
                role="status"
                className="text-sm text-muted-foreground empty:hidden"
            >
                {processing && 'Loading…'}
                {!processing &&
                    !failed &&
                    list?.data.length === 0 &&
                    (list.search ? empty.search : empty.all)}
            </p>

            {loaded !== null && list && !failed && (
                <>
                    {children(loaded)}
                    <Pagination
                        list={list}
                        label={label}
                        onSelect={(url) => !processing && load(url)}
                    />
                </>
            )}
        </>
    );
}
