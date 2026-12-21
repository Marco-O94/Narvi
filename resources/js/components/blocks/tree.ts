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

    const types =
        catalogue.find(({ type }) => type === parent.type)?.children ?? [];

    return types.includes('*')
        ? catalogue
        : catalogue.filter(({ type }) => types.includes(type));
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

/** Edit the list that holds a block. */
function editSiblings(
    blocks: BlockInstance[],
    id: string,
    edit: (siblings: BlockInstance[], index: number) => BlockInstance[],
): BlockInstance[] {
    const index = blocks.findIndex((block) => block.id === id);

    return index === -1
        ? blocks.map((block) => ({
              ...block,
              children: editSiblings(block.children, id, edit),
          }))
        : edit(blocks, index);
}

export const replace = (blocks: BlockInstance[], block: BlockInstance) =>
    editSiblings(blocks, block.id, (list, index) => list.with(index, block));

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

/** Swap a block with the one before (-1) or after (1) it. */
export const move = (blocks: BlockInstance[], id: string, offset: -1 | 1) =>
    editSiblings(blocks, id, (list, index) =>
        list
            .with(index, list[index + offset])
            .with(index + offset, list[index]),
    );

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
