import { useHttp } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import PageCheckController from '@/actions/App/Http/Controllers/Admin/PageCheckController';
import type { BlockInstance } from '@/components/blocks/tree';
import type { Root } from '@/components/builder/root';

type Found = { path: string; message: string };

/** Something to look at, at a JSON Pointer from the blocks: "/0/children/1/props/level". */
type Checked = {
    /** What was checked: the pointers are positions in it. */
    blocks: BlockInstance[];
    violations: Found[];
    warnings: Found[];
};

/** What is wrong with the blocks before it is saved. The server says it, with the rules of the MCP tools. */
export function useChecks(blocks: BlockInstance[], path: string, root: Root) {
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

    useEffect(() => {
        const timer = setTimeout(() => {
            transform(() =>
                root === 'page' ? { blocks, path } : { blocks, part: root },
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
    }, [blocks, path, root]);

    return {
        ...checked,
        failed,
        /** Show why the server refused to save or to publish these blocks: { "blocks/0/props/level": "…" }. */
        report: (blocks: BlockInstance[], errors: Record<string, string>) => {
            const violations = Object.entries(errors)
                .filter(([key]) => /^blocks(\/|$)/.test(key))
                .map(([key, message]) => ({
                    path: key.slice('blocks'.length),
                    message,
                }));

            if (violations.length > 0) {
                setChecked({ blocks, violations, warnings: [] });
            }
        },
    };
}
