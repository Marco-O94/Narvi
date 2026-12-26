import type { Spot } from '@/components/builder/document';
import type { Box } from '@/components/builder/elements';
import { onRoot } from '@/components/builder/root';
import type { Root } from '@/components/builder/root';
import { t } from '@/lib/t';

/** A block on the page, as it was measured when the drag began. */
export type ChartItem = {
    id: string;
    /** Its position among all its siblings, those that are not on the chart included. */
    index: number;
    /** What the block says, or else what it is. */
    name: string;
    /** What it is. */
    title: string;
    box: Box;
    /** What a container holds. Null for a block that takes none. */
    inside: Holder | null;
    /** Made of others that nobody changes one by one. */
    isComposite: boolean;
};

/** What holds blocks: the page, the header or the footer, or a container. */
export type Holder = {
    /** Undefined for the page, and for the header or the footer. */
    id: string | undefined;
    title: string;
    /** The types it takes. "*" is any. */
    takes: string[];
    /** Its edges. */
    box: Box;
    /** Where its blocks are. */
    content: Box;
    /** Whether its blocks stand beside each other. */
    isRow: boolean;
    /** Whether each of them is a column, made to hold the others. */
    isColumns?: boolean;
    items: ChartItem[];
};

export type Dragged = {
    type: string;
    title: string;
    isSection: boolean;
    /** Where it is dragged. Left out, a page. */
    root?: Root;
};

/** Where to draw what will happen. */
export type Line = Box & { isUpright: boolean };

export type Aim =
    | {
          spot: Spot;
          holder: Holder;
          /** The position among the items of the chart. */
          at: number;
          line: Line | null;
          where: string;
      }
    /** Why it cannot go there, and what refuses it. */
    | { refusal: string; id?: string };

const THICK = 4;
const LEAST = 10;
const MOST = 24;

const right = ({ left, width }: Box) => left + width;
const bottom = ({ top, height }: Box) => top + height;

const isIn = ({ left, top, width, height }: Box, x: number, y: number) =>
    x >= left && x <= left + width && y >= top && y <= top + height;

/** Between two columns, or at the edge of one, a block goes into the nearest: beside them it would break the row. */
const intoColumn = ({ isColumns }: Pick<Holder, 'isColumns'>, type: string) =>
    isColumns && type !== 'core/box';

function nearest(items: ChartItem[], x: number, y: number) {
    const far = ({ box }: ChartItem) =>
        Math.hypot(
            Math.max(box.left - x, 0, x - right(box)),
            Math.max(box.top - y, 0, y - bottom(box)),
        );

    return items.reduce<ChartItem | undefined>(
        (best, item) => (best && far(best) <= far(item) ? best : item),
        undefined,
    );
}

/** The place for a block under a point. Everything is measured before: nothing here reads the page. */
export function aimAt(
    page: Holder,
    { x, y }: { x: number; y: number },
    dragged: Dragged,
): Aim {
    if (!isIn(page.box, x, y)) {
        return {
            refusal: t('Drop it :where', {
                where: onRoot(dragged.root ?? 'page'),
            }),
        };
    }

    let holder = page;

    // A section goes between the sections, wherever it is held.
    while (!dragged.isSection) {
        const isForColumn = intoColumn(holder, dragged.type);
        const item = isForColumn
            ? nearest(holder.items, x, y)
            : holder.items.find(({ box }) => isIn(box, x, y));

        if (!item) {
            break;
        }

        const [from, size] = holder.isRow
            ? [x - item.box.left, item.box.width]
            : [y - item.box.top, item.box.height];

        if (!item.inside) {
            if (
                item.isComposite &&
                item.box.height > 90 &&
                from > size * 0.3 &&
                from < size * 0.7
            ) {
                return {
                    refusal: t(':title is ready-made: nothing goes inside', {
                        title: item.title,
                    }),
                    id: item.id,
                };
            }

            break;
        }

        // The edge of a container is the way to a place beside it.
        const edge = Math.min(
            size / 3,
            Math.max(LEAST, Math.min(MOST, size / 5)),
        );

        if (!isForColumn && (from < edge || from > size - edge)) {
            break;
        }

        holder = item.inside;
    }

    if (!holder.takes.includes('*') && !holder.takes.includes(dragged.type)) {
        return {
            refusal: t(':holder does not take :title', {
                holder: holder.title,
                title: dragged.title,
            }),
            id: holder.id,
        };
    }

    const { at, line } = gapAt(holder, x, y);
    const before = holder.items[at - 1];
    const after = holder.items[at];

    return {
        spot: {
            parentId: holder.id,
            index: after ? after.index : before ? before.index + 1 : 0,
        },
        holder,
        at,
        line,
        where: describe(holder, before, after, dragged),
    };
}

function gapAt(holder: Holder, x: number, y: number) {
    const { items, content, isRow } = holder;

    if (items.length === 0) {
        return { at: 0, line: null };
    }

    if (!isRow) {
        const at = items.filter(
            ({ box }) => box.top + box.height / 2 < y,
        ).length;
        const middle = between(
            items[at - 1] && bottom(items[at - 1].box),
            items[at]?.box.top,
            // The page ends where its first and its last section do.
            holder.id === undefined ? 0 : 5,
        );

        return {
            at,
            line: {
                left: content.left,
                top: middle - THICK / 2,
                width: content.width,
                height: THICK,
                isUpright: false,
            },
        };
    }

    const row = rowAt(items, y);
    const first = items.indexOf(row[0]);
    const passed = row.filter(({ box }) => box.left + box.width / 2 < x).length;
    const top = Math.min(...row.map(({ box }) => box.top));
    const middle = between(
        row[passed - 1] && right(row[passed - 1].box),
        row[passed]?.box.left,
        5,
    );

    return {
        at: first + passed,
        line: {
            left: middle - THICK / 2,
            top,
            width: THICK,
            height: Math.max(...row.map(({ box }) => bottom(box))) - top,
            isUpright: true,
        },
    };
}

const between = (
    end: number | undefined,
    start: number | undefined,
    outside: number,
) =>
    end !== undefined && start !== undefined
        ? (end + start) / 2
        : end !== undefined
          ? end + outside
          : start! - outside;

/** The items that stand beside each other nearest to a height. */
function rowAt(items: ChartItem[], y: number): ChartItem[] {
    const rows: ChartItem[][] = [];

    for (const item of items) {
        const row = rows.at(-1);

        // Below all of the row before it.
        if (
            row &&
            item.box.top < Math.max(...row.map(({ box }) => bottom(box)))
        ) {
            row.push(item);
        } else {
            rows.push([item]);
        }
    }

    const far = (row: ChartItem[]) =>
        Math.max(
            0,
            Math.min(...row.map(({ box }) => box.top)) - y,
            y - Math.max(...row.map(({ box }) => bottom(box))),
        );

    return rows.reduce((best, row) => (far(row) < far(best) ? row : best));
}

/** The place in words: "In Grid, between Prices and Hours". */
export function describe(
    holder: Pick<Holder, 'id' | 'title' | 'isColumns'>,
    before: Pick<ChartItem, 'name'> | undefined,
    after: Pick<ChartItem, 'name'> | undefined,
    { type, isSection, root = 'page' }: Dragged,
): string {
    const place =
        before && after
            ? t('between :before and :after', {
                  before: before.name,
                  after: after.name,
              })
            : before
              ? t('after :name', { name: before.name })
              : after
                ? t('before :name', { name: after.name })
                : '';

    if (holder.id !== undefined) {
        return [
            t('In :holder', { holder: holder.title }),
            intoColumn(holder, type) && t('beside its columns'),
            place,
        ]
            .filter(Boolean)
            .join(', ');
    }

    if (root !== 'page') {
        return [t(root === 'header' ? 'In the header' : 'In the footer'), place]
            .filter(Boolean)
            .join(', ');
    }

    return isSection
        ? [t('On the page'), place].filter(Boolean).join(', ')
        : t('In a new section of the page');
}
