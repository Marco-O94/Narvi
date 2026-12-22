import { CircleAlert, Plus } from 'lucide-react';
import { accepted, newBlock } from '@/components/blocks/tree';
import type {
    BlockErrors,
    BlockInstance,
    BlockType,
} from '@/components/blocks/tree';
import { AnimatedItem, AnimatedList } from '@/components/motion';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { cn } from '@/lib/utils';

type Props = {
    blocks: BlockInstance[];
    parent?: BlockInstance;
    catalogue: BlockType[];
    errors: Record<string, BlockErrors>;
    selectedId: string | null;
    onSelect: (id: string) => void;
    onAdd: (parentId: string | undefined, block: BlockInstance) => void;
};

export function BlockTree({ blocks, parent, ...shared }: Props) {
    const { catalogue, errors, selectedId, onSelect, onAdd } = shared;
    const options = accepted(catalogue, parent);
    const parentTitle = catalogue.find(
        ({ type }) => type === parent?.type,
    )?.title;

    return (
        <AnimatedList
            className={cn('space-y-1', parent && 'ml-3 border-l pl-3')}
        >
            {blocks.map((block) => {
                const type = catalogue.find(({ type }) => type === block.type);
                const problems = Object.keys(errors[block.id] ?? {}).length;

                return (
                    <AnimatedItem key={block.id} className="space-y-1">
                        <button
                            type="button"
                            aria-current={block.id === selectedId}
                            onClick={() => onSelect(block.id)}
                            className="flex w-full items-center gap-2 rounded-md px-2 py-1.5 text-left text-sm outline-none hover:bg-accent focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-[current=true]:bg-accent aria-[current=true]:text-accent-foreground"
                        >
                            <span className="shrink-0 font-medium">
                                {type?.title ?? block.type}
                            </span>
                            <span className="truncate text-muted-foreground">
                                {type && summary(type, block)}
                            </span>
                            {problems > 0 && (
                                <span className="ml-auto shrink-0 text-red-600 dark:text-red-400">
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
                <AnimatedItem key="add">
                    <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                            <Button
                                type="button"
                                size="sm"
                                variant={parent ? 'ghost' : 'outline'}
                            >
                                <Plus />
                                {parent
                                    ? `Add inside ${parentTitle}`
                                    : 'Add block'}
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent
                            align="start"
                            className="max-h-(--radix-dropdown-menu-content-available-height) w-80 max-w-[calc(100vw-2rem)] overflow-y-auto"
                        >
                            {options.map((type) => (
                                <DropdownMenuItem
                                    key={type.type}
                                    onSelect={() =>
                                        onAdd(parent?.id, newBlock(type))
                                    }
                                    className="flex-col items-start gap-0.5"
                                >
                                    <span className="font-medium">
                                        {type.title}
                                    </span>
                                    <span className="text-xs text-muted-foreground">
                                        {type.description}
                                    </span>
                                </DropdownMenuItem>
                            ))}
                        </DropdownMenuContent>
                    </DropdownMenu>
                </AnimatedItem>
            )}
        </AnimatedList>
    );
}

/** The first text an author typed, to tell apart two blocks of the same type. */
function summary(type: BlockType, block: BlockInstance): string | undefined {
    return Object.entries(type.props.properties ?? {})
        .filter(([, schema]) => !schema.enum)
        .map(([name]) => block.props[name])
        .find((value) => typeof value === 'string' && value !== '') as
        | string
        | undefined;
}
