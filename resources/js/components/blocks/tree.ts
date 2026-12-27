import type { What } from '@/blocks/actions';
import type { Drawing } from '@/blocks/markup';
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
    /** The place of the block around it that it goes in, by its name: only a markup block has more than one. */
    slot?: string;
};

/** An installed block. */
export type BlockType = {
    type: string;
    version: number;
    kind: 'primitive' | 'composite' | 'markup';
    title: string;
    description: string;
    props: PropSchema;
    children: string[];
    /** What a composite is made of, with {"$bind": "prop"} where a prop goes. Null for the others. */
    tree?: BlockNode | null;
    /** Of a block whose code came in at runtime: the tree that stands in for it, or null when it has none. */
    fallback?: BlockNode | null;
    /** Of the same block: visitors do not get its code, so authors do not find it, and it stands where a page has it already. */
    held?: boolean;
    /** Of the same block: the file that visitors get, which the builder runs too. Null while the block is held. */
    file?: string | null;
    /** What a markup block draws. */
    drawing?: Drawing;
    /** The function of a module that says what the block shows, on each view of the page. */
    data?: string;
    /** What the action of another block can make it do. */
    actions?: What[];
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

/** A block in one of the places of the block around it. Undefined for the one where a block goes that names none. */
export function inSlot(
    block: BlockInstance,
    slot: string | undefined,
): BlockInstance {
    if (block.slot === slot) {
        return block;
    }

    const moved = { ...block, slot };

    if (slot === undefined) {
        delete moved.slot;
    }

    return moved;
}

/** Put a block at a position of a parent, or of the page. It goes in the same place of the parent as the block before it. */
export const insertAt = (
    blocks: BlockInstance[],
    parentId: string | undefined,
    index: number,
    block: BlockInstance,
) =>
    parentId === undefined
        ? blocks.toSpliced(index, 0, inSlot(block, undefined))
        : editSiblings(blocks, parentId, (list, at) => {
              const { children } = list[at];
              const { slot } = children[index - 1] ?? children[index] ?? {};

              return list.with(at, {
                  ...list[at],
                  children: children.toSpliced(index, 0, inSlot(block, slot)),
              });
          });

/** The blocks after each move that a block can make. Undefined for one that is not possible. */
export type Moves = Record<
    'up' | 'down' | 'into' | 'out',
    BlockInstance[] | undefined
>;

/** The same props with another id for the target of each action, as Actions::retarget() does on the server. */
export const retarget = (props: Props, rename: (id: string) => string): Props =>
    Object.fromEntries(
        Object.entries(props).map(([name, value]) => {
            const { do: what, target, next } = (value ?? {}) as Props;

            return [
                name,
                what !== undefined && typeof target === 'string'
                    ? {
                          ...(value as Props),
                          target: rename(target),
                          ...(Array.isArray(next) && {
                              next: next.map(
                                  (step) => retarget({ step }, rename).step,
                              ),
                          }),
                      }
                    : value,
            ];
        }),
    );

/** A copy of a block with new ids, for it and for all that is inside it. An action inside it acts on the copy of its target. */
export function copyOf(block: BlockInstance): BlockInstance {
    const ids = new Map(
        walk([block]).map(({ id }) => [id, crypto.randomUUID() as string]),
    );
    const copy = ({
        id,
        props,
        children,
        ...rest
    }: BlockInstance): BlockInstance => ({
        ...rest,
        id: ids.get(id)!,
        props: retarget(props, (target) => ids.get(target) ?? target),
        children: children.map(copy),
    });

    return copy(block);
}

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
