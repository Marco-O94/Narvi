import { useHttp } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Pagination } from '@/components/pagination';
import { SearchField } from '@/components/search-field';
import { t } from '@/lib/t';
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
    /** What the search says, such as "Search by title or path". */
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
    // Only the last answer counts: the one before can come after it.
    const asked = useRef(0);

    const load = (url: string) => {
        const turn = ++asked.current;
        setFailed(false);
        submit({ url, method: 'get' })
            .then((loaded) => turn === asked.current && setLoaded(loaded))
            .catch(() => turn === asked.current && setFailed(true));
    };

    useEffect(() => {
        load(address(''));
        // The functions of useHttp change on every render.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    return (
        // As high while it loads, with a full page and with nothing found: what is around it never moves.
        <div className="flex h-[min(32rem,55svh)] min-w-0 flex-col gap-3">
            <SearchField
                label={hint}
                value={search}
                onEnter
                shortcut
                onSearch={(text) => {
                    setSearch(text);
                    load(address(text));
                }}
            />
            <p
                role="status"
                className="min-h-5 text-sm/5 text-muted-foreground"
            >
                {processing
                    ? t('Loading…')
                    : !failed &&
                      list &&
                      (list.data.length === 0
                          ? list.search
                              ? empty.search
                              : empty.all
                          : list.search &&
                            t(':count found', { count: list.total }))}
            </p>

            {failed && (
                <div role="alert">
                    <InputError
                        message={t(
                            'The library could not be loaded. Check your connection and that you are still logged in.',
                        )}
                    />
                </div>
            )}
            {loaded !== null && list && !failed && (
                <>
                    <div className="-mx-1 min-h-0 flex-1 overflow-y-auto p-1">
                        {children(loaded)}
                    </div>
                    <Pagination
                        list={list}
                        label={label}
                        onSelect={(url) => !processing && load(url)}
                    />
                </>
            )}
        </div>
    );
}
