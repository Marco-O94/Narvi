import { groupBlocks } from '@/components/blocks/block-groups';
import { newBlock, typeOf } from '@/components/blocks/tree';
import type { BlockInstance, BlockType } from '@/components/blocks/tree';
import { startBlock } from '@/components/builder/document';
import { PointMenu } from '@/components/builder/point-menu';
import type { Point } from '@/components/builder/point-menu';
import { ColumnsThumb, hasThumb, Thumb } from '@/components/builder/thumb';
import {
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
} from '@/components/ui/dropdown-menu';

const layouts = [
    { label: '1 column', sizes: [1], columns: null },
    { label: '2 columns', sizes: [1, 1], columns: 'halves' },
    { label: '3 columns', sizes: [1, 1, 1], columns: 'thirds' },
    { label: '1/3 + 2/3', sizes: [1, 2], columns: 'one-two' },
];

/** A section with empty columns: a grid of boxes, blocks like any other. Undefined when one of the three is not installed. */
export function sectionOf(
    { columns, sizes }: { columns: string | null; sizes: number[] },
    catalogue: BlockType[],
): BlockInstance | undefined {
    const [section, grid, box] = ['section', 'grid', 'box'].map((name) =>
        typeOf(catalogue, `core/${name}`),
    );

    if (!section || !grid || !box) {
        return undefined;
    }

    return {
        ...newBlock(section),
        children:
            columns === null
                ? []
                : [
                      {
                          ...newBlock(grid),
                          props: { columns },
                          children: sizes.map(() => newBlock(box)),
                      },
                  ],
    };
}

/** What to add between two sections. */
export function AddSection({
    at,
    catalogue,
    onAdd,
    onAll,
    onClose,
    onCloseAutoFocus,
}: {
    at: Point | null;
    catalogue: BlockType[];
    onAdd: (block: BlockInstance, title: string) => void;
    /** Choose in the library instead. */
    onAll: () => void;
    onClose: () => void;
    onCloseAutoFocus: (event: Event) => void;
}) {
    const ready = groupBlocks(catalogue.filter(({ type }) => hasThumb(type)));
    const look =
        'flex-col justify-start gap-1.5 border p-2 text-center text-xs/4 font-medium';

    return (
        <PointMenu
            at={at}
            label="Add a section here"
            className="w-88 p-3"
            onClose={onClose}
            onCloseAutoFocus={onCloseAutoFocus}
        >
            <DropdownMenuLabel className="px-0 pt-0">
                Add a section here
            </DropdownMenuLabel>
            <div role="group" className="grid grid-cols-4 gap-2">
                {layouts.map((layout) => (
                    <DropdownMenuItem
                        key={layout.label}
                        className={look}
                        onSelect={() => {
                            const block = sectionOf(layout, catalogue);

                            if (block) {
                                onAdd(block, 'Section');
                            }
                        }}
                    >
                        <ColumnsThumb sizes={layout.sizes} />
                        {layout.label}
                    </DropdownMenuItem>
                ))}
                {ready
                    .flatMap(({ blocks }) => blocks)
                    .map((type) => (
                        <DropdownMenuItem
                            key={type.type}
                            className={look}
                            onSelect={() => onAdd(startBlock(type), type.title)}
                        >
                            <Thumb type={type.type} />
                            {type.title}
                        </DropdownMenuItem>
                    ))}
            </div>
            <DropdownMenuSeparator className="my-2" />
            <DropdownMenuItem onSelect={onAll}>
                Choose from all blocks
            </DropdownMenuItem>
        </PointMenu>
    );
}
