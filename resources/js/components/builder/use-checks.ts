import { useHttp } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import PageCheckController from '@/actions/App/Http/Controllers/Admin/PageCheckController';
import type { BlockInstance } from '@/components/blocks/tree';
import type { PageDocument } from '@/components/builder/document';
import type { Root } from '@/components/builder/root';

type Found = { path: string; message: string };

/** Something to look at, at a JSON Pointer from the blocks: "/0/children/1/props/level". */
type Checked = {
    /** What was checked: the pointers are positions in it. */
    blocks: BlockInstance[];
    violations: Found[];
    warnings: Found[];
    /** Why a save would refuse what is written about the page itself, by the name of the field. */
    fields?: Record<string, string>;
};

/** What is written about a page, and not chosen from a list that holds only what is right. */
const written = [
    'title',
    'seo_title',
    'path',
    'description',
    'share_image',
] as const;

/** What is wrong with the blocks before it is saved. The server says it, with the rules of the MCP tools. */
export function useChecks(
    doc: PageDocument,
    root: Root,
    /** The page as the server has it. A new one has no id. */
    { id, saved }: { id: number | undefined; saved: PageDocument },
) {
    const { blocks, path } = doc;
    const { submit, transform, cancel } = useHttp<
        Record<string, never>,
        Omit<Checked, 'blocks'>
    >({});
    const [checked, setChecked] = useState<Checked>({
        blocks,
        violations: [],
        warnings: [],
    });
    const [failed, setFailed] = useState(false);
    // A new page is not blamed for what nobody has filled in yet, until a save was refused.
    const [wasRefused, setWasRefused] = useState(false);
    const isPage = root === 'page';
    const fields = JSON.stringify(
        Object.fromEntries(
            written
                .filter(
                    (name) =>
                        id !== undefined ||
                        wasRefused ||
                        doc[name] !== saved[name],
                )
                .map((name) => [name, doc[name]]),
        ),
    );

    useEffect(() => {
        const timer = setTimeout(() => {
            transform(() =>
                isPage
                    ? { blocks, path, id, fields: JSON.parse(fields) }
                    : { blocks, part: root },
            );
            submit(PageCheckController(), {
                onSuccess: (found) => {
                    setChecked({ blocks, ...found });
                    setFailed(false);
                },
                onHttpException: () => setFailed(true),
                onNetworkError: () => setFailed(true),
            }).catch(() => {
                // Handled above, or cancelled by a newer change.
            });
        }, 400);

        return () => {
            clearTimeout(timer);
            cancel();
        };
        // The functions of useHttp change on every render.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [blocks, path, root, id, fields]);

    return {
        ...checked,
        fields: checked.fields ?? {},
        /** Whether the checks follow this field of the page. */
        follows: (name: string) =>
            isPage && (written as readonly string[]).includes(name),
        failed,
        /** Show why the server refused to save or to publish these blocks: { "blocks/0/props/level": "…" }. */
        report: (blocks: BlockInstance[], errors: Record<string, string>) => {
            const violations = Object.entries(errors)
                .filter(([key]) => /^blocks(\/|$)/.test(key))
                .map(([key, message]) => ({
                    path: key.slice('blocks'.length),
                    message,
                }));

            const refused = isPage
                ? Object.fromEntries(
                      Object.entries(errors).filter(([key]) =>
                          (written as readonly string[]).includes(key),
                      ),
                  )
                : {};

            if (violations.length > 0 || Object.keys(refused).length > 0) {
                setChecked({
                    blocks,
                    violations,
                    warnings: [],
                    fields: refused,
                });
                setWasRefused(true);
            }
        },
    };
}
