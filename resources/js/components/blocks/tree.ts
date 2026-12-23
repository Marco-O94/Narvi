import type { BlockNode } from '@/blocks/render';
import { initialValue } from '@/components/blocks/schema';
import type { Props, PropSchema } from '@/components/blocks/schema';

/** A block as it is stored in a page. */
export type BlockInstance = {
    id: string;
    type: string;
    version: number;
    props: Props;
    children: BlockInstance[];
};

/** An installed block. */
export type BlockType = {
    type: string;
    version: number;
    kind: 'primitive' | 'composite';
    title: string;
    description: string;
    props: PropSchema;
    children: string[];
    /** What a composite is made of, with {"$bind": "prop"} where a prop goes. Null for a primitive. */
    tree?: BlockNode | null;
};

/** Messages of one block, by JSON Pointer inside it. "" is the block itself. */
export type BlockErrors = Record<string, string>;

export const newBlock = (type: BlockType): BlockInstance => ({
    id: crypto.randomUUID(),
    type: type.type,
    version: type.version,
    props: initialValue(type.props) as Props,
    children: [],
});

/** The blocks a parent accepts. No parent means the page, which accepts any. */
export function accepted(
    catalogue: BlockType[],
    parent: BlockInstance | undefined,
): BlockType[] {
    if (!parent) {
        return catalogue;
    }

    return catalogue.filter(({ type }) =>
        accepts(typeOf(catalogue, parent.type), type),
    );
}

export const typeOf = (
    catalogue: BlockType[],
    wanted: string,
): BlockType | undefined => catalogue.find(({ type }) => type === wanted);

/** Whether a block of a type goes inside one of another type. */
export const accepts = (parent: BlockType | undefined, type: string) =>
    parent !== undefined &&
    (parent.children.includes('*') || parent.children.includes(type));

/** Every block of a list with all that is inside it, in the order of the page. */
export const walk = (blocks: BlockInstance[]): BlockInstance[] =>
    blocks.flatMap((block) => [block, ...walk(block.children)]);

/** Where a block is. */
export type Place = {
    block: BlockInstance;
    parent: BlockInstance | undefined;
    siblings: BlockInstance[];
    index: number;
};

export function locate(blocks: BlockInstance[], id: string): Place | undefined {
    const [parent, block] = [undefined, ...trail(blocks, id)].slice(-2);

    if (!block) {
        return undefined;
    }

    const siblings = parent?.children ?? blocks;

    return { block, parent, siblings, index: siblings.indexOf(block) };
}

/** The block and its ancestors, outermost first. Empty when it is not there. */
export function trail(blocks: BlockInstance[], id: string): BlockInstance[] {
    for (const block of blocks) {
        const rest = block.id === id ? [] : trail(block.children, id);

        if (block.id === id || rest.length > 0) {
            return [block, ...rest];
        }
    }

    return [];
}

/** Edit the list that holds a block. Only what holds that list is copied: a block that did not change stays the same object. */
function editSiblings(
    blocks: BlockInstance[],
    id: string,
    edit: (siblings: BlockInstance[], index: number) => BlockInstance[],
): BlockInstance[] {
    for (const [index, block] of blocks.entries()) {
        if (block.id === id) {
            return edit(blocks, index);
        }

        const children = editSiblings(block.children, id, edit);

        if (children !== block.children) {
            return blocks.with(index, { ...block, children });
        }
    }

    return blocks;
}

export const replace = (
    blocks: BlockInstance[],
    block: BlockInstance,
    /** The one that it takes the place of, when that is another one. */
    id = block.id,
) => editSiblings(blocks, id, (list, index) => list.with(index, block));

export const remove = (blocks: BlockInstance[], id: string) =>
    editSiblings(blocks, id, (list, index) => list.toSpliced(index, 1));

export const append = (
    blocks: BlockInstance[],
    parentId: string | undefined,
    block: BlockInstance,
) =>
    parentId === undefined
        ? [...blocks, block]
        : editSiblings(blocks, parentId, (list, index) =>
              list.with(index, {
                  ...list[index],
                  children: [...list[index].children, block],
              }),
          );

export const insertAfter = (
    blocks: BlockInstance[],
    id: string,
    block: BlockInstance,
) =>
    editSiblings(blocks, id, (list, index) =>
        list.toSpliced(index + 1, 0, block),
    );

/** Put a block at a position of a parent, or of the page. */
export const insertAt = (
    blocks: BlockInstance[],
    parentId: string | undefined,
    index: number,
    block: BlockInstance,
) =>
    parentId === undefined
        ? blocks.toSpliced(index, 0, block)
        : editSiblings(blocks, parentId, (list, at) =>
              list.with(at, {
                  ...list[at],
                  children: list[at].children.toSpliced(index, 0, block),
              }),
          );

/** Swap a block with the one before (-1) or after (1) it. */
export const move = (blocks: BlockInstance[], id: string, offset: -1 | 1) =>
    editSiblings(blocks, id, (list, index) =>
        list
            .with(index, list[index + offset])
            .with(index + offset, list[index]),
    );

export type Moves = Record<
    'up' | 'down' | 'into' | 'out',
    BlockInstance[] | undefined
>;

/** The blocks after each move that a block can make. Undefined for one that is not possible. */
export function moves(
    blocks: BlockInstance[],
    id: string,
    catalogue: BlockType[],
): Moves {
    const place = locate(blocks, id);

    if (!place) {
        return {
            up: undefined,
            down: undefined,
            into: undefined,
            out: undefined,
        };
    }

    const { block, parent, siblings, index } = place;
    const previous = index > 0 ? siblings[index - 1] : undefined;
    const grandparent = trail(blocks, id).at(-3);
    const fits = (target: BlockInstance | undefined) =>
        accepted(catalogue, target).some(({ type }) => type === block.type);

    return {
        up: previous && move(blocks, id, -1),
        down: index < siblings.length - 1 ? move(blocks, id, 1) : undefined,
        into:
            previous && fits(previous)
                ? append(remove(blocks, id), previous.id, block)
                : undefined,
        out:
            parent && fits(grandparent)
                ? insertAfter(remove(blocks, id), parent.id, block)
                : undefined,
    };
}

/** A copy of a block with new ids, for it and for all that is inside it. */
export const copyOf = (block: BlockInstance): BlockInstance => ({
    ...block,
    id: crypto.randomUUID(),
    children: block.children.map(copyOf),
});

/**
 * Turn the server's errors, keyed by position ("blocks/0/children/1/props/level"), into errors by block id,
 * which stay with their block when it moves.
 */
export function errorsByBlock(
    blocks: BlockInstance[],
    errors: Record<string, string>,
): Record<string, BlockErrors> {
    const byBlock: Record<string, BlockErrors> = {};

    for (const [key, message] of Object.entries(errors)) {
        const [root, first, ...rest] = key.split('/');
        let block = root === 'blocks' ? blocks[Number(first)] : undefined;

        while (block && rest[0] === 'children' && block.children[+rest[1]]) {
            block = block.children[+rest[1]];
            rest.splice(0, 2);
        }

        if (block) {
            const path = rest.map((segment) => `/${segment}`).join('');
            (byBlock[block.id] ??= {})[path] = message;
        }
    }

    return byBlock;
}
