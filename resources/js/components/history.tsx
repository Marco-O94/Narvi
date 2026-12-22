import { Form } from '@inertiajs/react';
import type { ComponentProps } from 'react';
import { AnimatedItem, AnimatedList } from '@/components/motion';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Violations } from '@/components/violations';

/** A state that was replaced, and the change that replaced it. */
export type HistoryEntry = {
    revision: number;
    path?: string;
    title?: string;
    status?: 'draft' | 'published';
    summary: string;
    user: { id: number; name: string } | null;
    token: string | null;
    replaced_at: string;
};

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
    return (
        <section aria-labelledby="history" className="space-y-3">
            <h2 id="history" className="text-base font-medium">
                History
            </h2>
            {entries.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    No changes yet. The last 50 are kept here, to undo them.
                </p>
            ) : (
                <AnimatedList
                    ordered
                    className="max-h-96 divide-y overflow-auto rounded-lg border"
                >
                    {entries.map((entry) => (
                        <AnimatedItem
                            key={entry.revision}
                            className="flex flex-wrap items-center justify-between gap-3 p-3"
                        >
                            <div className="min-w-0 text-sm wrap-anywhere">
                                <p className="font-medium first-letter:uppercase">
                                    {entry.summary}
                                </p>
                                <p className="text-muted-foreground">
                                    <time dateTime={entry.replaced_at}>
                                        {new Date(
                                            entry.replaced_at,
                                        ).toLocaleString()}
                                    </time>
                                    {entry.user && `, ${entry.user.name}`}
                                    {entry.token &&
                                        ` with the token “${entry.token}”`}
                                </p>
                            </div>
                            <Restore
                                entry={entry}
                                revision={revision}
                                action={restore(entry.revision)}
                            />
                        </AnimatedItem>
                    ))}
                </AnimatedList>
            )}
        </section>
    );
}

function Restore({
    entry,
    revision,
    action,
}: {
    entry: HistoryEntry;
    revision: number;
    action: ComponentProps<typeof Form>['action'];
}) {
    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button
                    size="sm"
                    variant="outline"
                    aria-label={`Restore revision ${entry.revision}, before: ${entry.summary}`}
                >
                    Restore
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>Restore revision {entry.revision}?</DialogTitle>
                <DialogDescription>
                    Everything goes back to how it was before this change
                    {entry.title !== undefined &&
                        `: “${entry.title}” at ${entry.path}, ${entry.status === 'published' ? 'public' : 'a draft'}`}
                    . Later changes are undone too, and stay in the history.
                    What you have not saved in this form is lost.
                </DialogDescription>
                <Form
                    action={action}
                    transform={(data) => ({ ...data, revision })}
                    // A restored state replaces what the open form holds. A refused one leaves it alone.
                    options={{ preserveScroll: true, preserveState: 'errors' }}
                >
                    {({ processing, errors }) => (
                        <>
                            <Violations title="Not restored." errors={errors} />
                            <DialogFooter className="mt-4 gap-2">
                                <DialogClose asChild>
                                    <Button type="button" variant="secondary">
                                        Cancel
                                    </Button>
                                </DialogClose>
                                <Button disabled={processing}>Restore</Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
