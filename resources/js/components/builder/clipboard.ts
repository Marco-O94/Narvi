import { useSyncExternalStore } from 'react';
import type { Props } from '@/components/blocks/schema';
import {
    accepts,
    inSlot,
    locate,
    replace,
    retarget,
    trail,
    typeOf,
} from '@/components/blocks/tree';
import type { BlockInstance, BlockType } from '@/components/blocks/tree';
import { endFor, takerOf } from '@/components/builder/document';
import type { Spot } from '@/components/builder/document';
import { partOfProp } from '@/components/builder/edit-tab';
import { defaultsOf, resolve, scoped } from '@/components/builder/expand';
import type { Root } from '@/components/builder/root';
import { inSections, isSection } from '@/components/builder/sections';

type Held = {
    block?: BlockInstance;
    /** The choices of the Style tab, with undefined for one that was left out. */
    style?: Props;
};

// Not state of the builder: what is copied on a page can be pasted on the next one that opens.
let held: Held = {};
const listeners = new Set<() => void>();
const none: Held = {};

const KEY = 'narvi.copied';

// Who has to reload the page, because someone else changed it, copies first what is not saved.
try {
    const block = sessionStorage.getItem(KEY);
    held = block === null ? held : { block: JSON.parse(block) };
} catch {
    // On the server, or where the browser keeps nothing.
}

export const hold = (what: Held) => {
    held = { ...held, ...what };

    if (what.block) {
        try {
            sessionStorage.setItem(KEY, JSON.stringify(what.block));
        } catch {
            // It is still here until the page is loaded again.
        }
    }

    listeners.forEach((listener) => listener());
};

export const copied = () => held;

export const useHeld = () =>
    useSyncExternalStore(
        (listener) => {
            listeners.add(listener);

            return () => void listeners.delete(listener);
        },
        copied,
        () => none,
    );

/** Where a copied block goes: into the selected one when that is an empty container or a column, or else after it. Undefined when its parent refuses it. */
export function pasteSpot(
    blocks: BlockInstance[],
    selected: string | null,
    copied: BlockInstance,
    catalogue: BlockType[],
    root: Root = 'page',
): Spot | undefined {
    const place = selected === null ? undefined : locate(blocks, selected);

    if (!place) {
        return endFor(blocks, copied.type, catalogue, root);
    }

    const { block, parent, index } = place;
    const fits = (target: BlockInstance) =>
        accepts(typeOf(catalogue, target.type), copied.type);

    // A section goes after the section of the selection, and not in the middle of it.
    if (isSection(copied.type, catalogue)) {
        const [holder] = trail(blocks, block.id);

        return { parentId: undefined, index: blocks.indexOf(holder) + 1 };
    }

    const isEmpty = block.children.length === 0 && block.id !== copied.id;
    // Beside it the copy would break the row of the columns.
    const isColumn = parent && takerOf(parent, copied.type) !== parent;

    if ((isEmpty || isColumn) && fits(block)) {
        return { parentId: block.id, index: block.children.length };
    }

    return !parent || fits(parent)
        ? { parentId: parent?.id, index: index + 1 }
        : undefined;
}

const styleNames = (type: BlockType) =>
    Object.keys(type.props.properties ?? {}).filter(
        (name) => partOfProp(type, name) === 'style',
    );

export const styleOf = (block: BlockInstance, type: BlockType): Props =>
    Object.fromEntries(
        styleNames(type).map((name) => [name, block.props[name]]),
    );

/** The names of the choices that a block takes from a copied style: another block can have other choices under the same name. */
export const fitting = (style: Props, type: BlockType) =>
    styleNames(type).filter((name) => {
        const choices = type.props.properties![name].enum;

        return (
            Object.hasOwn(style, name) &&
            (style[name] === undefined ||
                !choices ||
                choices.includes(style[name]))
        );
    });

export const withStyle = (props: Props, style: Props, type: BlockType) =>
    Object.fromEntries(
        Object.entries({
            ...props,
            ...Object.fromEntries(
                fitting(style, type).map((name) => [name, style[name]]),
            ),
        }).filter(([, value]) => value !== undefined),
    );

/** The blocks that a composite is made of, with its texts, to change here only. */
export function separate(
    blocks: BlockInstance[],
    id: string,
    catalogue: BlockType[],
    root: Root = 'page',
    isBlank = false,
): { blocks: BlockInstance[]; id: string } | undefined {
    const place = locate(blocks, id);
    const type = place && typeOf(catalogue, place.block.type);

    if (!place || !type?.tree) {
        return undefined;
    }

    const given = { ...defaultsOf(type), ...place.block.props };
    // The first block takes the place of the composite, also as the target of an action.
    const ids = new Map([[id, id]]);
    const idOf = (inTree: string) => {
        const known = ids.get(inTree) ?? crypto.randomUUID();
        ids.set(inTree, known);

        return known;
    };
    const make = (node: NonNullable<BlockType['tree']>): BlockInstance => ({
        id: idOf(node.id!),
        ...(node.slot !== undefined && { slot: node.slot }),
        type: node.type,
        version: typeOf(catalogue, node.type)?.version ?? 1,
        props: retarget(resolve(node.props, given) as Props, (target) =>
            target.startsWith(`${id}/`) ? idOf(target) : target,
        ),
        children: node.children.map(make),
    });
    const made = inSlot(make(scoped(type.tree, id)), place.block.slot);

    return {
        id: made.id,
        blocks: inSections(replace(blocks, made, id), catalogue, root, isBlank),
    };
}
