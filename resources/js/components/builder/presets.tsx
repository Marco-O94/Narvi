import { groupBlocks } from '@/components/blocks/block-groups';
import { newBlock, typeOf } from '@/components/blocks/tree';
import type { BlockInstance, BlockType } from '@/components/blocks/tree';
import { startBlock } from '@/components/builder/document';
import { PointMenu } from '@/components/builder/point-menu';
import type { Point } from '@/components/builder/point-menu';
import { useRoot } from '@/components/builder/root';
import { ColumnsThumb, hasThumb, Thumb } from '@/components/builder/thumb';
import {
    DropdownMenuItem,
    DropdownMenuLabel,
} from '@/components/ui/dropdown-menu';
import { msg, t } from '@/lib/t';

const layouts = [
    { label: msg('1 column'), sizes: [1], columns: null },
    { label: msg('2 columns'), sizes: [1, 1], columns: 'halves' },
    { label: msg('3 columns'), sizes: [1, 1, 1], columns: 'thirds' },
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

/** Under the last block: a section for what comes next. */
export function PageEnd({
    isEmpty,
    catalogue,
    onAdd,
}: {
    /** The page has no blocks. */
    isEmpty: boolean;
    catalogue: BlockType[];
    onAdd: (block: BlockInstance, title: string) => void;
}) {
    const root = useRoot();

    return (
        <div
            data-page-end=""
            className="grid justify-items-center gap-3 border-y-[1.5px] border-dashed px-4 py-8 font-sans text-sm/5 font-medium text-muted-foreground"
        >
            <p>
                {t(
                    !isEmpty
                        ? 'Add a section'
                        : root === 'page'
                          ? 'This page is empty. Start with a section, or drag a block here.'
                          : root === 'header'
                            ? 'This header is empty. Start with a section, or drag a block here.'
                            : 'This footer is empty. Start with a section, or drag a block here.',
                )}
            </p>
            <div className="flex flex-wrap justify-center gap-2">
                {layouts.map((layout) => (
                    <button
                        key={layout.label}
                        type="button"
                        aria-label={t('Add a section: :layout', {
                            layout: t(layout.label),
                        })}
                        onClick={() => {
                            const block = sectionOf(layout, catalogue);

                            if (block) {
                                onAdd(block, t('Section'));
                            }
                        }}
                        className="grid min-w-21 justify-items-center gap-2 rounded-md border bg-card px-2.5 pt-3 pb-2 text-xs/4 text-card-foreground transition-[background-color,border-color,scale] duration-140 ease-[ease] outline-none hover:border-input hover:bg-background focus-visible:ring-[3px] focus-visible:ring-ring/50 lively:active:scale-97"
                    >
                        <ColumnsThumb sizes={layout.sizes} />
                        {t(layout.label)}
                    </button>
                ))}
            </div>
        </div>
    );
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
        'flex-col justify-start gap-2 rounded-md! border px-1 pt-3 pb-2 text-center text-xs/4 font-medium focus:border-input focus:bg-background [&_svg]:h-auto! [&_svg]:w-full!';

    return (
        <PointMenu
            at={at}
            label={t('Add a section here')}
            className="w-80 p-4"
            onClose={onClose}
            onCloseAutoFocus={onCloseAutoFocus}
        >
            <DropdownMenuLabel className="p-0 pb-3 text-[15px]/5.5 font-semibold">
                {t('Add a section here')}
            </DropdownMenuLabel>
            <div role="group" className="grid grid-cols-4 gap-2">
                {layouts.map((layout) => (
                    <DropdownMenuItem
                        key={layout.label}
                        className={look}
                        onSelect={() => {
                            const block = sectionOf(layout, catalogue);

                            if (block) {
                                onAdd(block, t('Section'));
                            }
                        }}
                    >
                        <ColumnsThumb sizes={layout.sizes} />
                        {t(layout.label)}
                    </DropdownMenuItem>
                ))}
                {ready
                    .flatMap(({ blocks }) => blocks)
                    .map((type) => (
                        <DropdownMenuItem
                            key={type.type}
                            className={look}
                            onSelect={() =>
                                onAdd(startBlock(type, catalogue), type.title)
                            }
                        >
                            <Thumb type={type.type} />
                            {type.title}
                        </DropdownMenuItem>
                    ))}
            </div>
            <DropdownMenuItem
                onSelect={onAll}
                className="mt-3 w-fit px-0 py-0 font-medium underline decoration-input underline-offset-4 focus:bg-transparent focus:decoration-current focus-visible:ring-2 focus-visible:ring-ring/50"
            >
                {t('Or choose from all blocks')}
            </DropdownMenuItem>
        </PointMenu>
    );
}
