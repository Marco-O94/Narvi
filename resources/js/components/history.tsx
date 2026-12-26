import { router } from '@inertiajs/react';
import type { Form } from '@inertiajs/react';
import { History as HistoryIcon, SearchX } from 'lucide-react';
import { useRef, useState } from 'react';
import type { ComponentProps } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import {
    DataCell,
    DataTable,
    DataTableRow,
    ListCard,
    NameCell,
} from '@/components/data-table';
import { EmptyState } from '@/components/empty-state';
import { FieldRow } from '@/components/field-row';
import { Pagination } from '@/components/pagination';
import { RelativeTime } from '@/components/relative-time';
import { ReloadButton, reloadHint } from '@/components/reload-button';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { t } from '@/lib/t';
import { cn } from '@/lib/utils';
import type { Paginated } from '@/types';

/** A state that was replaced, and the change that replaced it. */
export type HistoryEntry = {
    revision: number;
    path?: string;
    title?: string;
    status?: 'draft' | 'published';
    summary: string;
    user: { id: number; name: string } | null;
    token: string | null;
    /** Made by the local MCP server, or by a command. */
    local: boolean;
    replaced_at: string;
};

/** Who made a change. */
export const changedBy = ({
    user,
    token,
    local,
}: Pick<HistoryEntry, 'user' | 'token' | 'local'>) => {
    const who = user?.name ?? t(local ? 'Local agent' : 'A deleted account');

    return token ? t(':who with the token “:token”', { who, token }) : who;
};

/** One page of the history, as Revision::listing() sends it. */
export type HistoryList = Paginated<HistoryEntry> & {
    /** Everybody who made one of the changes. */
    authors: (Pick<HistoryEntry, 'user' | 'token' | 'local'> & {
        value: string;
    })[];
    /** Two days, such as 2026-12-31, and one of the authors. Each is empty when it leaves nothing out. */
    filters: { from: string; to: string; by: string };
};

/** Under it there is no room for the columns, and what they say goes under the change. */
const wide = '@max-2xl:hidden';

export function History({
    list,
    description,
    revision,
    restore,
    keepsAddress = false,
}: {
    /** Null for what is not saved yet. */
    list: HistoryList | null;
    /** With it the list has a visible title. */
    description?: string;
    /** The revision that the open form is based on. */
    revision: number;
    restore: (entry: number) => ComponentProps<typeof Form>['action'];
    /** For a list that is only a part of the screen, and closed most of the time. */
    keepsAddress?: boolean;
}) {
    const isFiltered =
        list !== null && Object.values(list.filters).some(Boolean);
    const madeBy = useRef<HTMLButtonElement>(null);
    // Not in its row: in the builder a refusal comes with the first page of the list, and what says why must not go with the row.
    const [asked, setAsked] = useState<{
        entry: HistoryEntry;
        open: boolean;
    }>();
    // Those chosen, and not those of the last answer: that of one may still be on its way when the next one changes.
    const answered = list?.filters ?? { from: '', to: '', by: '' };
    const [filters, setFilters] = useState(answered);
    const [shown, setShown] = useState(list);

    if (list !== shown) {
        setShown(list);
        setFilters(answered);
    }

    if (!list || (list.total === 0 && !isFiltered)) {
        return (
            <EmptyState icon={HistoryIcon} title={t('No changes yet')}>
                {t('The last 50 are kept here, to undo them.')}
            </EmptyState>
        );
    }

    const show = (url: string | URL) =>
        router.get(
            url,
            {},
            {
                only: ['history'],
                preserveScroll: true,
                preserveState: true,
                preserveUrl: keepsAddress,
            },
        );
    const filter = (changed: Partial<HistoryList['filters']>) => {
        const chosen = { ...filters, ...changed };
        setFilters(chosen);
        const url = new URL(window.location.href);
        url.searchParams.delete('history_page');

        for (const [name, value] of Object.entries({
            ...chosen,
            // The server does not know when a day begins for who reads this.
            zone:
                (chosen.from || chosen.to) &&
                Intl.DateTimeFormat().resolvedOptions().timeZone,
        })) {
            if (value) {
                url.searchParams.set(`history_${name}`, value);
            } else {
                url.searchParams.delete(`history_${name}`);
            }
        }

        show(url);
    };

    const changes = (
        <>
            <div
                role="group"
                aria-label={t('Filters')}
                className="grid grid-cols-2 gap-x-4 gap-y-3 border-b px-4 py-3 *:first:col-span-2 @2xl:grid-cols-4"
            >
                <FieldRow id="history-by" label={t('Made by')}>
                    {(control) => (
                        <Select
                            value={filters.by || 'all'}
                            onValueChange={(by) =>
                                filter({ by: by === 'all' ? '' : by })
                            }
                        >
                            <SelectTrigger
                                {...control}
                                ref={madeBy}
                                className="w-full"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">
                                    {t('Anybody')}
                                </SelectItem>
                                {list.authors.map((author) => (
                                    <SelectItem
                                        key={author.value}
                                        value={author.value}
                                    >
                                        {changedBy(author)}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    )}
                </FieldRow>
                <DayFilter
                    id="history-from"
                    label={t('From', {}, 'day')}
                    value={filters.from}
                    onChange={(from) => filter({ from })}
                />
                <DayFilter
                    id="history-to"
                    label={t('To', {}, 'day')}
                    value={filters.to}
                    onChange={(to) => filter({ to })}
                />
            </div>
            {list.data.length === 0 ? (
                <EmptyState
                    icon={SearchX}
                    title={t('No change matches')}
                    action={
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => {
                                filter({ from: '', to: '', by: '' });
                                // This button goes away, and the focus would go with it.
                                madeBy.current?.focus();
                            }}
                        >
                            {t('Clear filters')}
                        </Button>
                    }
                />
            ) : (
                <DataTable
                    className="min-w-0"
                    columns={[
                        { title: t('Change', {}, 'noun') },
                        {
                            title: t('Made by'),
                            width: '30%',
                            className: wide,
                        },
                        { title: t('When'), width: '20%', className: wide },
                        { title: t('Restore'), width: '1%', hidden: true },
                    ]}
                >
                    {list.data.map((entry) => (
                        <DataTableRow key={entry.revision}>
                            <NameCell
                                title={
                                    <span className="inline-block first-letter:uppercase">
                                        {entry.summary}
                                    </span>
                                }
                                meta={
                                    <span className="@2xl:hidden">
                                        <RelativeTime
                                            date={entry.replaced_at}
                                        />
                                        {`, ${changedBy(entry)}`}
                                    </span>
                                }
                            />
                            <DataCell className={cn(wide, 'wrap-anywhere')}>
                                {changedBy(entry)}
                            </DataCell>
                            <DataCell quiet className={wide}>
                                <RelativeTime date={entry.replaced_at} />
                            </DataCell>
                            <DataCell>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    aria-haspopup="dialog"
                                    aria-label={t(
                                        'Restore how it was before: :change',
                                        {
                                            change: entry.summary,
                                        },
                                    )}
                                    onClick={() =>
                                        setAsked({ entry, open: true })
                                    }
                                >
                                    {t('Restore')}
                                </Button>
                            </DataCell>
                        </DataTableRow>
                    ))}
                </DataTable>
            )}
        </>
    );

    return (
        <div className="@container space-y-4">
            {keepsAddress ? (
                // In a sheet, whose edges are the only ones it needs.
                <section
                    aria-label={t('History')}
                    className="-mx-5 -mt-5 border-b md:-mx-6 [&_:is([role=group],th,td)]:px-5 md:[&_:is([role=group],th,td)]:px-6"
                >
                    {changes}
                </section>
            ) : (
                <ListCard
                    label={t('History')}
                    icon={HistoryIcon}
                    description={description}
                >
                    {changes}
                </ListCard>
            )}
            <p role="status" className="sr-only">
                {isFiltered && t(':count found', { count: list.total })}
            </p>
            <Pagination list={list} label={t('History')} onSelect={show} />
            {asked && (
                <ConfirmDialog
                    open={asked.open}
                    onOpenChange={(open) => setAsked({ ...asked, open })}
                    title={t('Undo “:change” and the later changes?', {
                        change: asked.entry.summary,
                    })}
                    description={`${
                        asked.entry.title === undefined
                            ? t(
                                  'Modules, who may publish and languages added since stay as they are.',
                              )
                            : t(
                                  asked.entry.status === 'published'
                                      ? 'The page is again “:title” at :path, public.'
                                      : 'The page is again “:title” at :path, a draft.',
                                  {
                                      title: asked.entry.title,
                                      path: asked.entry.path ?? '',
                                  },
                              )
                    } ${t('What you have not saved here is lost.')}`}
                    confirmLabel={t('Restore')}
                    tone="default"
                    form={{
                        action: restore(asked.entry.revision),
                        // A restored state replaces what the open form holds, and is shown from its start. A refused one leaves both alone.
                        options: {
                            preserveState: 'errors',
                            preserveScroll: 'errors',
                        },
                    }}
                    data={{ revision }}
                    conflictHint={t(reloadHint)}
                    conflictAction={<ReloadButton />}
                    fallbackFocus={madeBy}
                />
            )}
        </div>
    );
}

function DayFilter({
    value,
    onChange,
    ...field
}: {
    id: string;
    label: string;
    value: string;
    onChange: (day: string) => void;
}) {
    const [typed, setTyped] = useState(value);
    const [shown, setShown] = useState(value);

    // Changed from outside, such as by "Clear filters".
    if (value !== shown) {
        setShown(value);
        setTyped(value);
    }

    return (
        <FieldRow {...field}>
            {(control) => (
                <Input
                    {...control}
                    type="date"
                    value={typed}
                    onChange={({ target }) => {
                        setTyped(target.value);

                        // While a year is typed it is 0002, then 0020.
                        if (/^(20.*)?$/.test(target.value)) {
                            onChange(target.value);
                        }
                    }}
                />
            )}
        </FieldRow>
    );
}
