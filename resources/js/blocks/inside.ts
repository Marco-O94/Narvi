/** The mark, among the children of a node of a fallback, where the blocks go that a page puts inside the block. */
export type Place = { $bind?: 'children' };

type Tree<Node> = Place & { children: Node[]; slot?: string };

/** Whether a tree has that place: the blocks inside are shown only there. */
export const hasPlace = <Node extends Tree<Node>>(node: Node): boolean =>
    node.children.some((child) => child.$bind || hasPlace(child));

/** The tree with these blocks in that place, as BlockRegistry::filled() puts them there on the server while the block is held. */
export const filled = <Node extends Tree<Node>>(
    node: Node,
    blocks: Node[],
): Node => ({
    ...node,
    children: node.children.flatMap((child) =>
        !child.$bind
            ? [filled(child, blocks)]
            : child.slot === undefined
              ? blocks
              : blocks.map((block) => ({ ...block, slot: child.slot })),
    ),
});
