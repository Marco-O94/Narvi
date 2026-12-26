import { accepts, locate, trail, typeOf } from '@/components/blocks/tree';
import type { BlockInstance, BlockType } from '@/components/blocks/tree';
import { hasColumns, nameOf } from '@/components/builder/document';
import type { Spot } from '@/components/builder/document';
import { describe } from '@/components/builder/drag/aim';
import type { Dragged } from '@/components/builder/drag/aim';
import { t } from '@/lib/t';

/** A row of the navigator, as it was measured when the drag began. */
export type RowBox = {
    id: string;
    depth: number;
    top: number;
    height: number;
    /** Whether what is inside the block is on the rows below. */
    isOpen: boolean;
};

/** What to draw in the navigator: a row that takes the block, or a line above or below the row at a position. */
export type RowMark = { at: number; side: 'in' | 'before' | 'after' };

export type RowAim = { mark: RowMark | null } & (
    | { spot: Spot; where: string }
    /** "holder" is the block that refuses. */
    | { refusal: string; holder?: string }
);

/** The parts of a row that are about the place above it, and about the one below it. The rest is about the inside. */
const ABOVE = 0.28;
const BELOW = 0.72;

/** The place for a block at a height of the navigator. */
export function aimInRows(
    rows: RowBox[],
    y: number,
    dragged: Dragged & { id: string | undefined },
    blocks: BlockInstance[],
    catalogue: BlockType[],
): RowAim {
    const land = (
        holder: BlockInstance | undefined,
        index: number,
        mark: RowMark | null,
    ): RowAim => {
        const type = holder && typeOf(catalogue, holder.type);

        if (holder && !accepts(type, dragged.type)) {
            return {
                refusal: t(':holder does not take :title', {
                    holder: type?.title ?? holder.type,
                    title: dragged.title,
                }),
                holder: holder.id,
                mark: null,
            };
        }

        // As they stand without the one that moves.
        const siblings = holder?.children ?? blocks;
        const others = (list: BlockInstance[]) =>
            list.filter(({ id }) => id !== dragged.id);
        const named = (block: BlockInstance | undefined) =>
            block && { name: nameOf(block, catalogue) };

        return {
            spot: { parentId: holder?.id, index },
            where: describe(
                {
                    id: holder?.id,
                    title: type?.title ?? '',
                    isColumns: holder && hasColumns(holder),
                },
                named(others(siblings.slice(0, index)).at(-1)),
                named(others(siblings.slice(index))[0]),
                dragged,
            ),
            mark,
        };
    };

    const at = rows.findIndex(({ top, height }) => y < top + height);

    if (at === -1) {
        return land(
            undefined,
            blocks.length,
            rows.length > 0 ? { at: rows.length - 1, side: 'after' } : null,
        );
    }

    const { id, top, height, isOpen } = rows[at];
    const { block, parent, index } = locate(blocks, id)!;

    if (id === dragged.id) {
        return land(parent, index, null);
    }

    if (trail(blocks, id).some((block) => block.id === dragged.id)) {
        return { refusal: t('A block cannot go inside itself'), mark: null };
    }

    const part = (y - top) / height;
    const isHolder = (typeOf(catalogue, block.type)?.children.length ?? 0) > 0;

    if (isHolder && part > ABOVE && (part < BELOW || isOpen)) {
        return isOpen && part >= BELOW
            ? land(block, 0, { at, side: 'after' })
            : land(block, block.children.length, { at, side: 'in' });
    }

    return part < 0.5
        ? land(parent, index, { at, side: 'before' })
        : land(parent, index + 1, { at, side: 'after' });
}
