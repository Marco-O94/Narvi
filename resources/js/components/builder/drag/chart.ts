import { typeOf } from '@/components/blocks/tree';
import type { BlockInstance, BlockType } from '@/components/blocks/tree';
import type { ChartItem, Holder } from '@/components/builder/drag/aim';
import { hasColumns, nameOf } from '@/components/builder/document';
import { boxOf, isRowOf } from '@/components/builder/elements';
import type { Box, Elements } from '@/components/builder/elements';
import { t } from '@/lib/t';

/** Measure the page once, when a drag begins. Left and top count from the origin. What is hidden is left out. */
export function chartOf(
    blocks: BlockInstance[],
    catalogue: BlockType[],
    elements: Elements,
    page: Element,
    origin: { left: number; top: number },
): Holder {
    const box = boxOf([page], origin)!;

    return {
        id: undefined,
        title: t('Page'),
        takes: ['*'],
        box,
        content: box,
        isRow: false,
        items: itemsOf(blocks, catalogue, elements, origin),
    };
}

const itemsOf = (
    blocks: BlockInstance[],
    catalogue: BlockType[],
    elements: Elements,
    origin: { left: number; top: number },
): ChartItem[] =>
    blocks.flatMap((block, index) => {
        const type = typeOf(catalogue, block.type);
        const drawn = elements.of(block.id);
        const box = boxOf(drawn, origin);

        if (!box) {
            return [];
        }

        const items = itemsOf(block.children, catalogue, elements, origin);

        return [
            {
                id: block.id,
                index,
                name: nameOf(block, catalogue),
                title: type?.title ?? block.type,
                box,
                isComposite: type?.kind === 'composite',
                inside: type?.children.length
                    ? {
                          id: block.id,
                          title: type.title,
                          takes: type.children,
                          isColumns: hasColumns(block),
                          box,
                          ...contentOf(block, elements, box, origin),
                          items,
                      }
                    : null,
            },
        ];
    });

/** Where the children of a container are, and whether they stand beside each other. */
function contentOf(
    block: BlockInstance,
    elements: Elements,
    box: Box,
    origin: { left: number; top: number },
): Pick<Holder, 'content' | 'isRow'> {
    const [child, next] = block.children.flatMap(({ id }) =>
        elements.of(id).filter((element) => element.offsetParent !== null),
    );
    // The element that has them all: each can be in one of its own, which may have no box, as in a block with code.
    let around = child?.parentElement;

    while (
        around &&
        (getComputedStyle(around).display === 'contents' ||
            (next && !around.contains(next)))
    ) {
        around = around.parentElement;
    }

    const holder =
        around ??
        child?.parentElement ??
        elements.of(block.id)[0]?.querySelector('[data-empty-block]')
            ?.parentElement;

    if (!holder) {
        return { content: box, isRow: false };
    }

    const style = getComputedStyle(holder);
    const outer = boxOf([holder], origin) ?? box;
    // The canvas is scaled, and the paddings are not.
    const scale = outer.width / (holder.offsetWidth || outer.width) || 1;
    const start = (parseFloat(style.paddingLeft) || 0) * scale;
    const end = (parseFloat(style.paddingRight) || 0) * scale;

    return {
        content: {
            ...outer,
            left: outer.left + start,
            width: outer.width - start - end,
        },
        isRow: isRowOf(holder),
    };
}
