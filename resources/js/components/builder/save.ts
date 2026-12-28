import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import PageController from '@/actions/App/Http/Controllers/Admin/PageController';
import SiteController from '@/actions/App/Http/Controllers/Admin/SiteController';
import type { BlockInstance } from '@/components/blocks/tree';
import type { PageDocument } from '@/components/builder/document';
import { useFreshErrors } from '@/hooks/use-form';

export type StoredPage = {
    id: number;
    title: string;
    path: string;
    published: boolean;
    /** An agent left a version of it for a person to accept. */
    proposed?: boolean;
    /** That of the page, and its versions in the others, on a site with more than one. */
    language?: string;
    versions?: {
        id: number;
        path: string;
        language: string;
        published: boolean;
    }[];
    revision: number;
};

/** The header or the footer of the site, or a template of pages. It is public as soon as it is saved, and it shares its revision with the other settings. */
export type SitePart = {
    name: 'header' | 'footer' | 'template';
    /** Which template it is. */
    template?: {
        module: string;
        name: string;
        title: string;
        /** The screen of its module. */
        back: { href: string; title: string };
        /** The page whose data its blocks show here. Null when no page has it yet. */
        example: number | null;
    };
    /** Null for the one of the site, which the languages without their own show too. */
    language?: string | null;
    blocks: BlockInstance[];
    revision: number;
};

type Answer = {
    flash: { revision?: unknown };
    props: unknown;
};

/** The server names the list, as for an agent: "header/0/type". The builder has only one, "blocks". */
const ofBlocks = (errors: Record<string, string>, part: SitePart | undefined) =>
    part
        ? Object.fromEntries(
              Object.entries(errors).map(([key, message]) => [
                  key === part.name || key.startsWith(`${part.name}/`)
                      ? `blocks${key.slice(part.name.length)}`
                      : key,
                  message,
              ]),
          )
        : errors;

/** Saving and publishing. Every write says which revision it is based on, so that nobody overwrites the work of another. */
export function useSave({
    page,
    part,
    doc,
    onSaved,
    onPublished,
    onRefused,
}: {
    page: StoredPage | null;
    part: SitePart | undefined;
    doc: PageDocument;
    onSaved: (doc: PageDocument) => void;
    onPublished: () => void;
    onRefused: (errors: Record<string, string>) => void;
}) {
    const saving = useForm({});
    const publishing = useForm({});
    const [keepRedirect, setKeepRedirect] = useState(true);
    // Not the prop: a refused save brings the page as it is now, and what is open here is still based on the old one.
    const [revision, setRevision] = useState((part ?? page)?.revision);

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
        saving.transform(() =>
            part
                ? { [part.name]: doc.blocks, revision }
                : {
                      ...doc,
                      // Next to the header of the site there is no other look. Here it stays, for who goes back to the blank page.
                      theme: doc.layout === 'blank' ? doc.theme : null,
                      // The one that is there may have moved since.
                      translation_of:
                          doc.translation_of ===
                          (page?.versions?.[0]?.path ?? '')
                              ? undefined
                              : doc.translation_of,
                      keep_redirect: moves && keepRedirect,
                      revision,
                  },
        );
        saving.submit(
            part?.name === 'template'
                ? SiteController.updateTemplate(part.template!)
                : part
                  ? SiteController.updatePart(part.name, {
                        query: { language: part.language ?? undefined },
                    })
                  : page
                    ? PageController.update(page.id)
                    : PageController.store(),
            {
                preserveScroll: true,
                onSuccess: ({ flash, props }: Answer) => {
                    const stored = (props as { page?: StoredPage }).page;
                    // Another request of this browser may have taken the answer, which may have been a refusal: then
                    // nothing here counts as saved, and the next save tells. A new page that has an id was saved.
                    const answer = (flash.revision ??
                        (page || part ? undefined : stored?.revision)) as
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
                onError: (errors: Record<string, string>) =>
                    onRefused(ofBlocks(errors, part)),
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
        errors: ofBlocks(saving.errors, part),
        /** Why it did not save what is written about the page, for as long as it is still written. */
        fields: ofBlocks(useFreshErrors(saving.errors, doc), part),
        refusal: publishing.errors as Record<string, string>,
        revision,
        setRevision,
        moves,
        keepRedirect,
        setKeepRedirect,
    };
}
