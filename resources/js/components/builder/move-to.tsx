import { ArrowDownToLine, ArrowUpToLine } from 'lucide-react';
import type { ReactNode } from 'react';
import { blockLook } from '@/components/blocks/block-groups';
import { accepts, typeOf } from '@/components/blocks/tree';
import type { BlockInstance, BlockType } from '@/components/blocks/tree';
import { nameOf, takerOf } from '@/components/builder/document';
import type { Spot } from '@/components/builder/document';
import { useRoot } from '@/components/builder/root';
import { isSection } from '@/components/builder/sections';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { t } from '@/lib/t';

/** Every place that a block can go to, for who does not drag. */
export function MoveTo({
    open,
    block,
    blocks,
    catalogue,
    onMove,
    onClose,
    onCloseAutoFocus,
}: {
    open: boolean;
    block: BlockInstance | undefined;
    blocks: BlockInstance[];
    catalogue: BlockType[];
    onMove: (spot: Spot) => void;
    onClose: () => void;
    onCloseAutoFocus: (event: Event) => void;
}) {
    const root = useRoot();
    const title = (type: string) => typeOf(catalogue, type)?.title ?? type;
    // A section goes between the sections, as in a drag.
    const isBand = block !== undefined && isSection(block.type, catalogue);
    const inside = (blocks: BlockInstance[], depth: number): ReactNode[] =>
        blocks
            // Not into itself.
            .filter(({ id }) => id !== block?.id)
            .flatMap((holder) => {
                const Icon = blockLook(holder.type).icon;
                const type = typeOf(catalogue, holder.type);
                const name = nameOf(holder, catalogue);

                return [
                    block && !isBand && accepts(type, block.type) && (
                        <Target
                            key={holder.id}
                            depth={depth}
                            onClick={() => {
                                const taker = takerOf(holder, block.type);
                                onMove({
                                    parentId: taker.id,
                                    index: taker.children.length,
                                });
                            }}
                        >
                            <Icon aria-hidden="true" />
                            <span className="shrink-0">
                                {title(holder.type)}
                            </span>
                            {name !== title(holder.type) && (
                                <span className="truncate font-normal text-muted-foreground">
                                    {name}
                                </span>
                            )}
                        </Target>
                    ),
                    ...inside(holder.children, depth + 1),
                ];
            });

    return (
        <Dialog open={open} onOpenChange={(open) => !open && onClose()}>
            <DialogContent onCloseAutoFocus={onCloseAutoFocus}>
                <DialogHeader>
                    <DialogTitle>
                        {t('Move :title', {
                            title: block ? title(block.type) : '',
                        })}
                    </DialogTitle>
                    <DialogDescription>
                        {t(
                            'Choose where it goes. In a block it becomes the last one.',
                        )}
                    </DialogDescription>
                </DialogHeader>
                <ul className="-mx-2">
                    <Target
                        onClick={() =>
                            onMove({ parentId: undefined, index: 0 })
                        }
                    >
                        <ArrowUpToLine aria-hidden="true" />
                        {t(
                            root === 'page'
                                ? 'Top of the page'
                                : root === 'header'
                                  ? 'Top of the header'
                                  : 'Top of the footer',
                        )}
                    </Target>
                    {open && inside(blocks, 0)}
                    <Target
                        onClick={() =>
                            onMove({
                                parentId: undefined,
                                index: blocks.length,
                            })
                        }
                    >
                        <ArrowDownToLine aria-hidden="true" />
                        {t(
                            root === 'page'
                                ? 'End of the page'
                                : root === 'header'
                                  ? 'End of the header'
                                  : 'End of the footer',
                        )}
                    </Target>
                </ul>
            </DialogContent>
        </Dialog>
    );
}

const Target = ({
    depth = 0,
    onClick,
    children,
}: {
    depth?: number;
    onClick: () => void;
    children: ReactNode;
}) => (
    <li>
        <button
            type="button"
            onClick={onClick}
            style={{ paddingLeft: `${0.5 + depth}rem` }}
            className="flex min-h-9 w-full items-center gap-2 rounded-md py-1.5 pr-2 text-left text-sm font-medium outline-none hover:bg-accent focus-visible:ring-[3px] focus-visible:ring-ring/50 [&_svg]:size-4 [&_svg]:shrink-0 [&_svg]:text-muted-foreground"
        >
            {children}
        </button>
    </li>
);
