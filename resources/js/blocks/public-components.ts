import type { BlockComponents, BlockNode } from '@/blocks/render';

export const typeOf = (file: string) => file.split('/').slice(-3, -1).join('/');

/**
 * The primitives that the public site can draw, by block type. Those that few pages use and that weigh more than markup are in
 * files of their own, and are here once loadBlocks() has read them.
 */
export const publicComponents: BlockComponents = Object.fromEntries(
    Object.entries(
        import.meta.glob<BlockComponents[string]>(
            [
                '../../../blocks/*/*/index.tsx',
                '!../../../blocks/core/{carousel,countdown,dialog,gallery,icon,map,tabs}/index.tsx',
            ],
            { eager: true, import: 'default' },
        ),
    ).map(([file, component]) => [typeOf(file), component]),
);

const others = Object.fromEntries(
    Object.entries(
        import.meta.glob<BlockComponents[string]>(
            '../../../blocks/core/{carousel,countdown,dialog,gallery,icon,map,tabs}/index.tsx',
            { import: 'default' },
        ),
    ).map(([file, load]) => [typeOf(file), load]),
);

const types = (nodes: BlockNode[]): string[] =>
    nodes.flatMap(({ type, children, fallback }) => [
        type,
        ...types(children),
        ...types(fallback ? [fallback] : []),
    ]);

/** Read the components that a page needs before it is drawn, so that the server and the browser draw the same. */
export async function loadBlocks(...lists: (BlockNode[] | undefined)[]) {
    const needed = new Set(lists.flatMap((nodes) => types(nodes ?? [])));

    await Promise.all(
        [...needed]
            .filter(
                (type) =>
                    Object.hasOwn(others, type) &&
                    !Object.hasOwn(publicComponents, type),
            )
            .map(async (type) => {
                try {
                    publicComponents[type] = await others[type]();
                } catch (error) {
                    // The page leaves out this block and shows the rest.
                    console.error(error);
                }
            }),
    );
}
