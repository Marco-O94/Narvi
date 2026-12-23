import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import PageController from '@/actions/App/Http/Controllers/Admin/PageController';
import type { PageDocument } from '@/components/builder/document';

export type StoredPage = {
    id: number;
    title: string;
    path: string;
    published: boolean;
    revision: number;
};

type Answer = {
    flash: { revision?: unknown };
    props: unknown;
};

/** Saving and publishing. Every write says which revision it is based on, so that nobody overwrites the work of another. */
export function useSave({
    page,
    doc,
    onSaved,
    onPublished,
    onRefused,
}: {
    page: StoredPage | null;
    doc: PageDocument;
    onSaved: (doc: PageDocument) => void;
    onPublished: () => void;
    onRefused: (errors: Record<string, string>) => void;
}) {
    const saving = useForm({});
    const publishing = useForm({});
    const [keepRedirect, setKeepRedirect] = useState(true);
    // Not the prop: a refused save brings the page as it is now, and what is open here is still based on the old one.
    const [revision, setRevision] = useState(page?.revision);

    // Visitors know the old path only when the page is public.
    const moves = page?.published === true && doc.path !== page.path;
    const isBusy = saving.processing || publishing.processing;

    const send = (id: number, revision: number | undefined) => {
        publishing.transform(() => ({ revision }));
        publishing.submit(PageController.publish(id), {
            preserveScroll: true,
            // Not the revision of the page: it can be of a change that someone else made.
            onSuccess: ({ flash }: Answer) => {
                setRevision(
                    (current) =>
                        (flash.revision as number | undefined) ?? current,
                );
                onPublished();
            },
            onError: onRefused,
        });
    };

    const save = (then?: typeof send) => {
        if (isBusy) {
            return;
        }

        publishing.clearErrors();
        saving.transform(() => ({
            ...doc,
            keep_redirect: moves && keepRedirect,
            revision,
        }));
        saving.submit(
            page ? PageController.update(page.id) : PageController.store(),
            {
                preserveScroll: true,
                onSuccess: ({ flash, props }: Answer) => {
                    const stored = (props as { page?: StoredPage }).page;
                    // Another request of this browser may have taken the answer, which may have been a refusal: then
                    // nothing here counts as saved, and the next save tells. A new page that has an id was saved.
                    const answer = (flash.revision ??
                        (page ? undefined : stored?.revision)) as
                        | number
                        | undefined;

                    if (answer === undefined) {
                        return;
                    }

                    setRevision(answer);
                    onSaved(doc);

                    const id = page?.id ?? stored?.id;

                    if (then && id !== undefined) {
                        then(id, answer);
                    }
                },
                onError: onRefused,
            },
        );
    };

    return {
        save: () => save(),
        /** Visitors get what is on the screen, so it is saved first. */
        publish: (isDirty: boolean) => {
            if (page && !isDirty) {
                if (!isBusy) {
                    saving.clearErrors();
                    send(page.id, revision);
                }
            } else {
                save(send);
            }
        },
        isBusy,
        errors: saving.errors as Record<string, string>,
        refusal: publishing.errors as Record<string, string>,
        revision,
        setRevision,
        moves,
        keepRedirect,
        setKeepRedirect,
    };
}
