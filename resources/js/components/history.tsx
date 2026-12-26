import type { Form } from '@inertiajs/react';
import { History as HistoryIcon } from 'lucide-react';
import type { ComponentProps } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { DataList, DataRow } from '@/components/data-list';
import { EmptyState } from '@/components/empty-state';
import { RelativeTime } from '@/components/relative-time';
import { ReloadButton, reloadHint } from '@/components/reload-button';
import { Button } from '@/components/ui/button';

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
}: Pick<HistoryEntry, 'user' | 'token' | 'local'>) =>
    [
        user?.name ?? (local ? 'Local agent' : 'A deleted account'),
        token && `with the token “${token}”`,
    ]
        .filter(Boolean)
        .join(' ');

export function History({
    entries,
    revision,
    restore,
}: {
    entries: HistoryEntry[];
    /** The revision that the open form is based on. */
    revision: number;
    restore: (entry: number) => ComponentProps<typeof Form>['action'];
}) {
    if (entries.length === 0) {
        return (
            <EmptyState icon={HistoryIcon} title="No changes yet">
                The last 50 are kept here, to undo them.
            </EmptyState>
        );
    }

    return (
        <DataList ordered>
            {entries.map((entry) => (
                <DataRow
                    key={entry.revision}
                    title={
                        <span className="inline-block wrap-anywhere whitespace-normal first-letter:uppercase">
                            {entry.summary}
                        </span>
                    }
                    meta={
                        <>
                            <RelativeTime date={entry.replaced_at} />
                            {`, ${changedBy(entry)}`}
                        </>
                    }
                    actions={
                        <ConfirmDialog
                            trigger={
                                <Button
                                    size="sm"
                                    variant="outline"
                                    aria-label={`Restore revision ${entry.revision}, before: ${entry.summary}`}
                                >
                                    Restore
                                </Button>
                            }
                            title={`Restore revision ${entry.revision}?`}
                            description={`Everything goes back to how it was before this change${
                                entry.title === undefined
                                    ? ', but for the modules and who may publish'
                                    : `: “${entry.title}” at ${entry.path}, ${entry.status === 'published' ? 'public' : 'a draft'}`
                            }. Later changes are undone too, and stay in the history. What you have not saved in this form is lost.`}
                            confirmLabel="Restore"
                            tone="default"
                            form={{
                                action: restore(entry.revision),
                                // A restored state replaces what the open form holds. A refused one leaves it alone.
                                options: { preserveState: 'errors' },
                            }}
                            data={{ revision }}
                            conflictHint={reloadHint}
                            conflictAction={<ReloadButton />}
                        />
                    }
                />
            ))}
        </DataList>
    );
}
