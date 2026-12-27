import type { ActionTarget } from '@/components/blocks/action-input';
import {
    humanise,
    initialValue,
    itemName,
    schemaAt,
    schemaType,
    firstText,
} from '@/components/blocks/schema';
import type { Order } from '@/components/blocks/field';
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
    walk,
} from '@/components/blocks/tree';
import type { BlockInstance, BlockType, Moves } from '@/components/blocks/tree';
import { expand } from '@/components/builder/expand';
import { onRoot } from '@/components/builder/root';
import type { Root } from '@/components/builder/root';
import { inSections, isSection } from '@/components/builder/sections';
import type { PageTheme } from '@/components/site/theme-fields';
import { plainText } from '@/lib/inline';
import { t } from '@/lib/t';

/** All that a save sends about a page. Of the header or the footer of the site only the blocks count. A change copies only the way to what it changes. */
export type PageDocument = {
    title: string;
    seo_title: string;
    path: string;
    description: string;
    share_image: string;
    noindex: boolean;
    layout: 'template' | 'blank';
    /** The colours that visitors see: as their device asks, or always the same. */
    appearance: 'auto' | 'light' | 'dark';
    /** What it has in place of the theme of the site, only with the layout "blank". */
    theme: PageTheme | null;
    /** Only on a site with more than one language, and the path of a version in another one. */
    language?: string;
    translation_of?: string;
    blocks: BlockInstance[];
};

export const same = (a: PageDocument, b: PageDocument) =>
    a === b || JSON.stringify(a) === JSON.stringify(b);

/** What the builder chooses for the author where the schema has no default. */
const starts: Record<string, Props> = {
    'core/heading': { level: 2 },
    'core/video': { provider: 'youtube' },
    // It has a button until the author takes its text away.
    'core/dialog': { label: '' },
};

/** A new block with something to write in: a list that needs items starts with empty ones, and each tab with an empty content. */
export function startBlock(
    type: BlockType,
    catalogue: BlockType[],
): BlockInstance {
    const block = newBlock(type);
    const lists = Object.entries(type.props.properties ?? {}).filter(
        ([name, schema]) =>
            schemaType(schema) === 'array' &&
            Array.isArray(block.props[name]) &&
            (block.props[name] as unknown[]).length === 0,
    );

    const start = {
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

    return arranged(
        start,
        'labels',
        (start.props.labels as unknown[] | undefined)?.map((_, at) => at) ?? [],
        catalogue,
    );
}

/**
 * The content of a tab is the child at the position of its label, so the children follow what happens to the labels. The last
 * label also shows the children left over: they are its content too, in a stack once it is not the last one.
 */
export function arranged(
    block: BlockInstance,
    name: string,
    order: Order,
    catalogue: BlockType[],
): BlockInstance {
    const labels = block.props.labels;

    if (
        block.type !== 'core/tabs' ||
        name !== 'labels' ||
        !Array.isArray(labels) ||
        labels.length === 0
    ) {
        return block;
    }

    const stack = typeOf(catalogue, 'core/stack');
    const contentOf = (at: number) =>
        block.children.slice(at, at === labels.length - 1 ? undefined : at + 1);

    return {
        ...block,
        children: order.flatMap((from, at) => {
            const content = from < 0 ? [] : contentOf(from);
            const isAsItWas =
                content.length === 1 ||
                (content.length > 1 && at === order.length - 1);

            return isAsItWas || !stack
                ? content
                : [{ ...newBlock(stack), children: content }];
        }),
    };
}

/** Change the props of a block of which an item of a list was added, removed or moved, and what goes with that item. */
export const arrange = (
    blocks: BlockInstance[],
    id: string,
    { name, order }: { name: string; order: Order },
    props: Props,
    catalogue: BlockType[],
) => {
    const found = locate(blocks, id)?.block;

    return found
        ? replace(blocks, {
              ...arranged(found, name, order, catalogue),
              props,
          })
        : blocks;
};

/** Whether a tab that goes takes something with it that nobody sees go. */
export const losesContent = (before: BlockInstance, after: BlockInstance) => {
    const inside = (block: BlockInstance) =>
        walk(block.children).filter(({ type }) => type !== 'core/stack').length;

    return inside(after) < inside(before);
};

/** Whether the blocks of a grid are its columns, as "2 columns" makes them: boxes for the others. */
export const hasColumns = ({ type, children }: BlockInstance) =>
    type === 'core/grid' &&
    children.length > 1 &&
    children.every((child) => child.type === 'core/box');

/**
 * What takes a new block of a type in a container. A grid with columns gives it to the first that is empty, or to the last: beside
 * them it would break their row. Another box is one more column.
 */
export const takerOf = (holder: BlockInstance, type: string): BlockInstance =>
    hasColumns(holder) && type !== 'core/box'
        ? (holder.children.find(({ children }) => children.length === 0) ??
          holder.children.at(-1)!)
        : holder;

/** Whether a move took a section off the page, because the block that moved was the last one in it. */
export const losesSection = (
    before: BlockInstance[],
    after: BlockInstance[],
) => {
    const left = new Set(walk(after).map(({ id }) => id));

    return before.some(({ id }) => !left.has(id));
};

type Holder = { type: string; place: string | undefined };

const isInColumns = (parent: Holder | undefined) =>
    parent?.type === 'core/grid' || parent?.type === 'core/columns';

const columnAt = (siblings: BlockInstance[], index: number) =>
    t('column :at of :count', { at: index + 1, count: siblings.length });

/** "Section 2 of 4" among others of its type, and else "Section". */
function numbered(siblings: BlockInstance[], index: number, title: string) {
    const alike = siblings.filter(({ type }) => type === siblings[index].type);

    return alike.length > 1
        ? t(':title :at of :count', {
              title,
              at: alike.indexOf(siblings[index]) + 1,
              count: alike.length,
          })
        : title;
}

/**
 * Where a container is, in words that no other one of the page has, for who does not see it: "column 2 of 3, Grid, Section 1 of 4".
 * Undefined for a block that takes none.
 */
export function placeOf(
    siblings: BlockInstance[],
    index: number,
    catalogue: BlockType[],
    parent?: Holder,
): string | undefined {
    const own = typeOf(catalogue, siblings[index].type);

    if (!own?.children.length) {
        return undefined;
    }

    const name = isInColumns(parent)
        ? columnAt(siblings, index)
        : numbered(siblings, index, own.title);

    return parent?.place ? `${name}, ${parent.place}` : name;
}

/** What a block is and where, for who does not have the page before them: "Heading" and "column 2 of 3, Grid, Section 1 of 4". */
export function whereabouts(
    blocks: BlockInstance[],
    id: string,
    catalogue: BlockType[],
): { name: string; place: string } | undefined {
    let siblings = blocks;
    let parent: Holder | undefined;

    for (const block of trail(blocks, id)) {
        const index = siblings.indexOf(block);

        if (block.id === id) {
            const title = typeOf(catalogue, block.type)?.title ?? block.type;
            const isColumn = isInColumns(parent);

            return {
                name: isColumn ? title : numbered(siblings, index, title),
                place: [isColumn && columnAt(siblings, index), parent?.place]
                    .filter(Boolean)
                    .join(', '),
            };
        }

        parent = {
            type: block.type,
            place: placeOf(siblings, index, catalogue, parent),
        };
        siblings = block.children;
    }

    return undefined;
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

/** The closest window around a block. */
const windowAround = (blocks: BlockInstance[], id: string) =>
    trail(blocks, id)
        .slice(0, -1)
        .findLast(({ type }) => type === 'core/dialog');

/**
 * The blocks that the action of one can have as its target. A composite is one when it starts with such a block. What is in another window,
 * or under this one, is none: nobody would see what the press does.
 */
export const targetsOf = (
    blocks: BlockInstance[],
    catalogue: BlockType[],
    pressed: string,
): ActionTarget[] =>
    walk(blocks).flatMap((block) => {
        const shown = typeOf(catalogue, block.type)?.tree
            ? expand(block, catalogue)
            : block;
        const type = shown ? typeOf(catalogue, shown.type) : undefined;

        if (
            !shown ||
            !type?.actions ||
            (type.type !== 'core/dialog' &&
                windowAround(blocks, block.id) !==
                    windowAround(blocks, pressed))
        ) {
            return [];
        }

        const { name } = whereabouts(blocks, block.id, catalogue)!;
        const text = textIn(block, catalogue);
        // Such as the labels of the tabs, one for each child block.
        const titles = Object.entries(type.props.properties ?? {}).find(
            ([, { role, items }]) => role === 'heading' && items,
        )?.[0];
        const items = titles
            ? ((shown.props[titles] ?? []) as unknown[]).map(String)
            : shown.children.map(
                  (child) => textIn(child as BlockInstance, catalogue) ?? '',
              );

        return [
            {
                id: block.id,
                name: text ? `${name}: ${text}` : name,
                actions: type.actions,
                items,
            },
        ];
    });

/** "items/4/question" becomes "Item 5 question". */
export const labelOf = (path: string) =>
    path
        .split('/')
        .map((key, index, keys) => {
            if (/^\d+$/.test(key)) {
                return String(Number(key) + 1);
            }

            const name = /^\d+$/.test(keys[index + 1])
                ? itemName(undefined, humanise(key))
                : humanise(key);

            return index === 0 ? name : name.toLowerCase();
        })
        .join(' ');

/** A position among the blocks. Without a parent it is the page itself, or the header or the footer. */
export type Spot = { parentId: string | undefined; index: number };

/**
 * Put a new block on the page. Between sections, or in an empty list, it gets one also in a header or a footer: without it the
 * block would touch the edges.
 */
export const place = (
    blocks: BlockInstance[],
    block: BlockInstance,
    { parentId, index }: Spot,
    catalogue: BlockType[],
    root: Root = 'page',
    isBlank = false,
) => {
    const [placed] =
        parentId === undefined &&
        blocks.every(({ type }) => isSection(type, catalogue))
            ? inSections([block], catalogue, 'page', isBlank)
            : [block];

    return inSections(
        insertAt(blocks, parentId, index, placed),
        catalogue,
        root,
        isBlank,
    );
};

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
    isBlank = false,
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
        return moveTo(blocks, holder.id, spot, catalogue, root, isBlank);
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
        Object.entries(holder.props).every(
            ([name, value]) => name === 'width' && value === 'bleed',
        );

    return inSections(
        isLeftEmpty ? remove(moved, holder.id) : moved,
        catalogue,
        root,
        isBlank,
    );
}

/** The moves of a block without a drag. They follow the rules of a drop. Undefined for one that would change nothing. */
export function movesOf(
    blocks: BlockInstance[],
    id: string,
    catalogue: BlockType[],
    root: Root = 'page',
    isBlank = false,
): Moves {
    const place = locate(blocks, id);
    const { block, parent, siblings = [], index = 0 } = place ?? {};
    const above = siblings[index - 1];
    const inside = above && block && takerOf(above, block.type);
    const around = parent && locate(blocks, parent.id);
    // Out of a column is out of its grid.
    const outer =
        around?.parent && takerOf(around.parent, block!.type) !== around.parent
            ? locate(blocks, around.parent.id)
            : around;
    const fits = (target: BlockInstance | undefined) =>
        block !== undefined &&
        (!target || accepts(typeOf(catalogue, target.type), block.type));
    const to = (isPossible: boolean, parentId?: string, at = 0) => {
        const moved = isPossible
            ? moveTo(
                  blocks,
                  id,
                  { parentId, index: at },
                  catalogue,
                  root,
                  isBlank,
              )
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
            inside?.id,
            inside?.children.length,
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

    const values = {
        title: title(block.type),
        at: index + 1,
        count: siblings.length,
    };

    return parent
        ? t(':title, :at of :count in :holder', {
              ...values,
              holder: title(parent.type),
          })
        : t(':title, :at of :count :where', { ...values, where: onRoot(root) });
}

/**
 * Where a block goes while nothing is selected. A page gives it a section of its own, under the last one. A header or a footer is
 * mostly one section, and gives none: there it goes at the end of the last block that takes it, or of the stack that is all it holds.
 */
export function endFor(
    blocks: BlockInstance[],
    type: string,
    catalogue: BlockType[],
    root: Root,
): Spot {
    const takes = (holder: BlockInstance) =>
        accepts(typeOf(catalogue, holder.type), type);
    let last =
        root === 'page' || isSection(type, catalogue)
            ? undefined
            : blocks.findLast(takes);

    while (
        last?.children.length === 1 &&
        last.children[0].type === 'core/stack' &&
        takes(last.children[0])
    ) {
        [last] = last.children;
    }

    const holder = last && takerOf(last, type);

    return {
        parentId: holder?.id,
        index: (holder?.children ?? blocks).length,
    };
}

/** The end of a container. Of tabs it is the first one that is still empty: at the end the last label would show the block. */
export function insideOf(block: BlockInstance): Spot {
    const empty =
        block.type === 'core/tabs' &&
        block.children.find(
            ({ type, children }) =>
                type === 'core/stack' && children.length === 0,
        );
    const holder = empty || block;

    return { parentId: holder.id, index: holder.children.length };
}

/** Where a click in the library puts a block: inside the selected container, after another block, or at the end. */
export function spotFor(
    blocks: BlockInstance[],
    selected: string | null,
    type: string,
    catalogue: BlockType[],
    root: Root = 'page',
): Spot {
    const chain = selected === null ? [] : trail(blocks, selected);

    if (chain.length === 0) {
        return endFor(blocks, type, catalogue, root);
    }

    // A section goes after the section of the selection, and not in the middle of it.
    if (!isSection(type, catalogue)) {
        for (const holder of chain.toReversed()) {
            if (accepts(typeOf(catalogue, holder.type), type)) {
                const next = chain[chain.indexOf(holder) + 1];

                return next
                    ? {
                          parentId: holder.id,
                          index: holder.children.indexOf(next) + 1,
                      }
                    : insideOf(takerOf(holder, type));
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
