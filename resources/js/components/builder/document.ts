import {
    humanise,
    initialValue,
    schemaAt,
    schemaType,
    firstText,
} from '@/components/blocks/schema';
import type { Props, PropSchema } from '@/components/blocks/schema';
import {
    accepts,
    insertAt,
    locate,
    newBlock,
    remove,
    replace,
    trail,
    typeOf,
} from '@/components/blocks/tree';
import type { BlockInstance, BlockType, Moves } from '@/components/blocks/tree';
import { onRoot } from '@/components/builder/root';
import type { Root } from '@/components/builder/root';
import { inSections, isSection } from '@/components/builder/sections';
import { plainText } from '@/lib/inline';

/** All that a save sends about a page. Of the header or the footer of the site only the blocks count. A change copies only the way to what it changes. */
export type PageDocument = {
    title: string;
    path: string;
    description: string;
    share_image: string;
    noindex: boolean;
    layout: 'template' | 'blank';
    blocks: BlockInstance[];
};

export const same = (a: PageDocument, b: PageDocument) =>
    a === b || JSON.stringify(a) === JSON.stringify(b);

/** What the builder chooses for the author where the schema has no default. */
const starts: Record<string, Props> = {
    'core/heading': { level: 2 },
    'core/video': { provider: 'youtube' },
};

/** A new block with something to write in: a list that needs items starts with empty ones. */
export function startBlock(type: BlockType): BlockInstance {
    const block = newBlock(type);
    const lists = Object.entries(type.props.properties ?? {}).filter(
        ([name, schema]) =>
            schemaType(schema) === 'array' &&
            Array.isArray(block.props[name]) &&
            (block.props[name] as unknown[]).length === 0,
    );

    return {
        ...block,
        props: {
            ...block.props,
            ...(Object.hasOwn(starts, type.type) && starts[type.type]),
            ...Object.fromEntries(
                lists.map(([name, { items, minItems = 1 }]) => [
                    name,
                    Array.from({ length: Math.max(1, minItems) }, () =>
                        initialValue(items!),
                    ),
                ]),
            ),
        },
    };
}

/** The name of a block in the messages of the builder: what it says, or else what it is. */
export function nameOf(block: BlockInstance, catalogue: BlockType[]): string {
    const text = textIn(block, catalogue);

    return text === undefined
        ? (typeOf(catalogue, block.type)?.title ?? block.type)
        : text.length > 26
          ? `${text.slice(0, 26).replace(/\s+\S*$/, '')}…`
          : text;
}

/** The first thing that a block says, or one inside it. */
export function textIn(
    block: BlockInstance,
    catalogue: BlockType[],
): string | undefined {
    const schema = typeOf(catalogue, block.type)?.props;
    const own = schema && firstText(schema, block.props);

    if (own) {
        return plainText(own);
    }

    for (const child of block.children) {
        const text = textIn(child, catalogue);

        if (text) {
            return text;
        }
    }

    return undefined;
}

/** "items/4/question" becomes "Items 5 question". */
export const labelOf = (path: string) =>
    path
        .split('/')
        .map((key, index) =>
            /^\d+$/.test(key)
                ? String(Number(key) + 1)
                : index === 0
                  ? humanise(key)
                  : humanise(key).toLowerCase(),
        )
        .join(' ');

/** A position among the blocks. Without a parent it is the page itself, or the header or the footer. */
export type Spot = { parentId: string | undefined; index: number };

/** Put a new block on the page. */
export const place = (
    blocks: BlockInstance[],
    block: BlockInstance,
    { parentId, index }: Spot,
    catalogue: BlockType[],
    root: Root = 'page',
) => inSections(insertAt(blocks, parentId, index, block), catalogue, root);

/**
 * Give a block another place. The index counts the blocks of the new parent as they are now, with the one that moves. The same
 * list comes back when nothing changes.
 */
export function moveTo(
    blocks: BlockInstance[],
    id: string,
    spot: Spot,
    catalogue: BlockType[],
    root: Root = 'page',
): BlockInstance[] {
    const from = locate(blocks, id);

    if (
        !from ||
        (spot.parentId !== undefined &&
            trail(blocks, spot.parentId).some((block) => block.id === id))
    ) {
        return blocks;
    }

    const { block, parent, siblings, index } = from;
    // One that the page may have made by itself.
    const holder =
        root === 'page' &&
        parent?.type === 'core/section' &&
        blocks.includes(parent)
            ? parent
            : undefined;

    // The only block of a section goes to the page: the section goes, or there would be an empty one and a new one.
    if (
        holder &&
        siblings.length === 1 &&
        spot.parentId === undefined &&
        !isSection(block.type, catalogue)
    ) {
        return moveTo(blocks, holder.id, spot, catalogue);
    }

    const isHere = spot.parentId === parent?.id;

    if (isHere && (spot.index === index || spot.index === index + 1)) {
        return blocks;
    }

    const moved = insertAt(
        remove(blocks, id),
        spot.parentId,
        isHere && spot.index > index ? spot.index - 1 : spot.index,
        block,
    );
    const isLeftEmpty =
        holder &&
        siblings.length === 1 &&
        Object.keys(holder.props).length === 0;

    return inSections(
        isLeftEmpty ? remove(moved, holder.id) : moved,
        catalogue,
        root,
    );
}

/** The moves of a block without a drag. They follow the rules of a drop. Undefined for one that would change nothing. */
export function movesOf(
    blocks: BlockInstance[],
    id: string,
    catalogue: BlockType[],
    root: Root = 'page',
): Moves {
    const place = locate(blocks, id);
    const { block, parent, siblings = [], index = 0 } = place ?? {};
    const above = siblings[index - 1];
    const outer = parent && locate(blocks, parent.id);
    const fits = (target: BlockInstance | undefined) =>
        block !== undefined &&
        (!target || accepts(typeOf(catalogue, target.type), block.type));
    const to = (isPossible: boolean, parentId?: string, at = 0) => {
        const moved = isPossible
            ? moveTo(blocks, id, { parentId, index: at }, catalogue, root)
            : blocks;

        return moved === blocks ? undefined : moved;
    };

    return {
        up: to(index > 0, parent?.id, index - 1),
        down: to(index < siblings.length - 1, parent?.id, index + 2),
        into: to(
            // A section goes between the sections, as in a drag.
            above !== undefined &&
                fits(above) &&
                !isSection(block!.type, catalogue),
            above?.id,
            above?.children.length,
        ),
        out: to(
            outer !== undefined && fits(outer.parent),
            outer?.parent?.id,
            outer && outer.index + 1,
        ),
    };
}

/** "Text, 2 of 5 in Grid", for who does not see the page. */
export function positionOf(
    blocks: BlockInstance[],
    id: string,
    catalogue: BlockType[],
    root: Root = 'page',
): string {
    const { block, parent, siblings, index } = locate(blocks, id)!;
    const title = (type: string) => typeOf(catalogue, type)?.title ?? type;

    return `${title(block.type)}, ${index + 1} of ${siblings.length} ${parent ? `in ${title(parent.type)}` : onRoot(root)}`;
}

/** Where a click in the library puts a block: inside the selected container, after another block, or at the end of the page. */
export function spotFor(
    blocks: BlockInstance[],
    selected: string | null,
    type: string,
    catalogue: BlockType[],
): Spot {
    const chain = selected === null ? [] : trail(blocks, selected);
    const end = { parentId: undefined, index: blocks.length };

    if (chain.length === 0) {
        return end;
    }

    // A section goes after the section of the selection, and not in the middle of it.
    if (!isSection(type, catalogue)) {
        for (const holder of chain.toReversed()) {
            if (accepts(typeOf(catalogue, holder.type), type)) {
                const next = chain[chain.indexOf(holder) + 1];

                return {
                    parentId: holder.id,
                    index: next
                        ? holder.children.indexOf(next) + 1
                        : holder.children.length,
                };
            }
        }
    }

    return { parentId: undefined, index: blocks.indexOf(chain[0]) + 1 };
}

export const setProps = (
    blocks: BlockInstance[],
    id: string,
    edit: (props: Props) => Props,
) => {
    const found = locate(blocks, id)?.block;

    return found
        ? replace(blocks, { ...found, props: edit(found.props) })
        : blocks;
};

/**
 * Where one value of the props changed, such as "items/2/answer". Undefined when more than that did: an item that was added,
 * removed or moved, or an image that brought its text.
 */
export function changedPath(
    before: unknown,
    after: unknown,
    at = '',
): string | undefined {
    const isHolder = (value: unknown): value is Props =>
        typeof value === 'object' && value !== null;

    if (!isHolder(before) || !isHolder(after)) {
        return at;
    }

    const names = [
        ...new Set([...Object.keys(before), ...Object.keys(after)]),
    ].filter((name) => before[name] !== after[name]);
    const isSameLength =
        !Array.isArray(before) ||
        !Array.isArray(after) ||
        before.length === after.length;

    return names.length === 1 && isSameLength
        ? changedPath(
              before[names[0]],
              after[names[0]],
              at === '' ? names[0] : `${at}/${names[0]}`,
          )
        : undefined;
}

/** The paths of the images in the props of a block, in the order of its schema, chosen or not. */
export function imagePaths(
    schema: PropSchema,
    value: unknown,
    at = '',
): string[] {
    const inside = (key: string | number) =>
        at === '' ? `${key}` : `${at}/${key}`;

    if (schema.format === 'image') {
        return [at];
    }

    return schemaType(schema) === 'array'
        ? (Array.isArray(value) ? value : []).flatMap((item, index) =>
              imagePaths(schema.items!, item, inside(index)),
          )
        : Object.entries(schema.properties ?? {}).flatMap(([name, property]) =>
              imagePaths(
                  property,
                  (value as Props | undefined)?.[name],
                  inside(name),
              ),
          );
}

/** The schema of what holds a value, and the name or the position of the value there. */
export function holderOf(schema: PropSchema, path: string) {
    const keys = path.split('/');
    const key = keys.pop()!;

    return {
        key,
        path: keys.join('/'),
        schema: keys.length === 0 ? schema : schemaAt(schema, keys.join('/')),
    };
}
