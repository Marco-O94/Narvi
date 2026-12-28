import { useHttp } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import PageCheckController from '@/actions/App/Http/Controllers/Admin/PageCheckController';
import type { SiteTokens } from '@/components/blocks/site-theme';
import type { BlockInstance, BlockType } from '@/components/blocks/tree';
import type { PageDocument } from '@/components/builder/document';
import { forPerson, unique } from '@/components/builder/findings';
import type { Found } from '@/components/builder/findings';
import type { SitePart } from '@/components/builder/save';
import { useFreshErrors } from '@/hooks/use-form';

type Checked = {
    /** What was checked: the pointers are positions in it. */
    blocks: BlockInstance[];
    violations: Found[];
    warnings: Found[];
    /** Why a save would refuse what is written about the page itself, by the name of the field. */
    fields: Record<string, string>;
    /** The colours of a page with a theme of its own. */
    tokens?: SiteTokens;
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
    /** Undefined for a page. */
    part: SitePart['name'] | undefined,
    catalogue: BlockType[],
    /** The page as the server has it. A new one has no id. What the modules keep about it can change the template around it. */
    {
        id,
        saved,
        parts,
    }: { id: number | undefined; saved: PageDocument; parts: string },
) {
    const { blocks, path, layout } = doc;
    const { submit, transform, cancel } = useHttp<
        Record<string, never>,
        Omit<Checked, 'blocks' | 'fields'> & Partial<Checked>
    >({});
    const [checked, setChecked] = useState<Checked>({
        blocks,
        violations: [],
        warnings: [],
        fields: {},
    });
    const [failed, setFailed] = useState(false);
    // A new page is not blamed for what nobody has filled in yet, until a save was refused.
    const [wasRefused, setWasRefused] = useState(false);
    const isPage = part === undefined;
    const theme = JSON.stringify(doc.layout === 'blank' ? doc.theme : null);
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
                    ? {
                          blocks,
                          path,
                          id,
                          fields: JSON.parse(fields),
                          theme: JSON.parse(theme),
                          layout,
                      }
                    : { blocks, part },
            );
            submit(PageCheckController(), {
                onSuccess: (found) => {
                    setChecked((known) => ({
                        blocks,
                        // While a colour is wrong the page keeps the last look.
                        tokens: theme === 'null' ? undefined : known.tokens,
                        ...found,
                        fields: found.fields ?? {},
                    }));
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
    }, [blocks, path, layout, part, id, fields, theme, parts]);

    return {
        /** What was checked: the pointers are positions in it. */
        blocks: checked.blocks,
        violations: forPerson(
            checked.violations,
            checked.blocks,
            blocks,
            catalogue,
        ),
        warnings: forPerson(
            checked.warnings,
            checked.blocks,
            blocks,
            catalogue,
        ),
        fields: useFreshErrors(checked.fields, doc),
        tokens: checked.tokens,
        /** Whether the checks follow this field of the page. */
        follows: (name: string) =>
            isPage &&
            ((written as readonly string[]).includes(name) ||
                name.startsWith('theme')),
        failed,
        /** Show why the server refused to save or to publish these blocks: { "blocks/0/props/level": "…" }. */
        report: (blocks: BlockInstance[], errors: Record<string, string>) => {
            const all = Object.entries(errors)
                .filter(([key]) => /^blocks(\/|$)/.test(key))
                .map(([key, message]) => ({
                    path: key.slice('blocks'.length),
                    message,
                }));
            // Beside what is wrong in a block, what is said of all of them is why that matters: the notice says it.
            const ofBlocks = all.filter(({ path }) => path !== '');
            const violations = ofBlocks.length > 0 ? ofBlocks : all;

            const refused = isPage
                ? Object.fromEntries(
                      Object.entries(errors).filter(
                          ([key]) =>
                              (written as readonly string[]).includes(key) ||
                              key.startsWith('theme'),
                      ),
                  )
                : {};

            if (violations.length > 0 || Object.keys(refused).length > 0) {
                setChecked((known) => {
                    // A refusal names less than the checks: only what stops this save, and once for each field.
                    const isSame = known.blocks === blocks;

                    return {
                        blocks,
                        tokens: known.tokens,
                        violations: unique([
                            ...(isSame ? known.violations : []),
                            ...violations,
                        ]),
                        warnings: isSame ? known.warnings : [],
                        fields: refused,
                    };
                });
                setWasRefused(true);
            }
        },
    };
}
