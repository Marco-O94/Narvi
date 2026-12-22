import { CircleAlert, Plus } from 'lucide-react';
import { blockLook } from '@/components/blocks/block-groups';
import { BlockPicker } from '@/components/blocks/block-picker';
import { firstText } from '@/components/blocks/schema';
import { accepted, newBlock } from '@/components/blocks/tree';
import type {
    BlockErrors,
    BlockInstance,
    BlockType,
} from '@/components/blocks/tree';
import { AnimatedItem, AnimatedList } from '@/components/motion';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

type Props = {
    blocks: BlockInstance[];
    parent?: BlockInstance;
    catalogue: BlockType[];
    errors: Record<string, BlockErrors>;
    onSelect: (id: string) => void;
    onAdd: (parentId: string | undefined, block: BlockInstance) => void;
};

export function BlockTree({ blocks, parent, ...shared }: Props) {
    const { catalogue, errors, onSelect, onAdd } = shared;
    const options = accepted(catalogue, parent);
    const parentTitle = catalogue.find(
        ({ type }) => type === parent?.type,
    )?.title;

    return (
        <AnimatedList
            className={cn('space-y-0.5', parent && 'ml-4 border-l pl-2')}
        >
            {blocks.map((block) => {
                const type = catalogue.find(({ type }) => type === block.type);
                const Icon = blockLook(block.type).icon;
                const problems = Object.keys(errors[block.id] ?? {}).length;

                return (
                    <AnimatedItem key={block.id} className="space-y-0.5">
                        <button
                            type="button"
                            // The editor gives the focus back to it.
                            data-block-row={block.id}
                            onClick={() => onSelect(block.id)}
                            className="flex h-9 w-full items-center gap-2 rounded-md px-2 text-left text-sm transition-colors outline-none hover:bg-accent focus-visible:ring-[3px] focus-visible:ring-ring/50 max-md:h-10"
                        >
                            <Icon
                                aria-hidden="true"
                                className="size-4 shrink-0 text-muted-foreground"
                            />
                            <span className="shrink-0 font-medium">
                                {type?.title ?? block.type}
                            </span>
                            <span className="truncate text-muted-foreground">
                                {type && firstText(type.props, block.props)}
                            </span>
                            {problems > 0 && (
                                <span className="ml-auto shrink-0 text-danger">
                                    <CircleAlert
                                        aria-hidden="true"
                                        className="size-4"
                                    />
                                    <span className="sr-only">
                                        Has problems
                                    </span>
                                </span>
                            )}
                        </button>
                        {(block.children.length > 0 ||
                            accepted(catalogue, block).length > 0) && (
                            <BlockTree
                                {...shared}
                                blocks={block.children}
                                parent={block}
                            />
                        )}
                    </AnimatedItem>
                );
            })}
            {options.length > 0 && (
                <AnimatedItem key="add" className={cn(!parent && 'pt-2')}>
                    <BlockPicker
                        options={options}
                        onPick={(type) => onAdd(parent?.id, newBlock(type))}
                        trigger={
                            <Button
                                type="button"
                                size="sm"
                                variant={parent ? 'ghost' : 'outline'}
                                className={cn(
                                    parent &&
                                        'px-2! font-normal text-muted-foreground',
                                )}
                            >
                                <Plus />
                                {parent
                                    ? `Add inside ${parentTitle}`
                                    : 'Add block'}
                            </Button>
                        }
                    />
                </AnimatedItem>
            )}
        </AnimatedList>
    );
}
