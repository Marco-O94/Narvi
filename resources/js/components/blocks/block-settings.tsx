import {
    ArrowDown,
    ArrowUp,
    IndentDecrease,
    IndentIncrease,
    Trash2,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { blockLook } from '@/components/blocks/block-groups';
import { ObjectFields } from '@/components/blocks/field';
import {
    accepted,
    append,
    insertAfter,
    move,
    remove,
    replace,
    trail,
} from '@/components/blocks/tree';
import type {
    BlockErrors,
    BlockInstance,
    BlockType,
} from '@/components/blocks/tree';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';

/** The position and the props of the selected block. */
export function BlockSettings({
    blocks,
    block,
    catalogue,
    errors,
    onChange,
    onRemove,
}: {
    blocks: BlockInstance[];
    block: BlockInstance;
    catalogue: BlockType[];
    errors: BlockErrors;
    onChange: (blocks: BlockInstance[]) => void;
    onRemove: () => void;
}) {
    const find = (wanted: string) =>
        catalogue.find(({ type }) => type === wanted);
    const type = find(block.type);
    const title = type?.title ?? block.type;
    const Icon = blockLook(block.type).icon;

    const ancestors = trail(blocks, block.id);
    const parent = ancestors.at(-2);
    const grandparent = ancestors.at(-3);
    const siblings = parent?.children ?? blocks;
    const index = siblings.indexOf(block);
    const previous = index > 0 ? siblings[index - 1] : undefined;

    const accepts = (target: BlockInstance | undefined) =>
        accepted(catalogue, target).some(({ type }) => type === block.type);
    const without = remove(blocks, block.id);

    return (
        <section aria-label={`${title} settings`} className="space-y-5">
            <div className="flex flex-wrap items-center justify-between gap-2 border-b pb-3">
                <h2
                    // The editor moves the focus here.
                    tabIndex={-1}
                    className="flex min-w-0 items-center gap-2 text-base/6 font-semibold outline-none"
                >
                    <Icon
                        aria-hidden="true"
                        className="size-4 shrink-0 text-muted-foreground"
                    />
                    {title}
                </h2>
                <div className="flex">
                    <Action
                        label="Move up"
                        onClick={
                            index > 0
                                ? () => onChange(move(blocks, block.id, -1))
                                : undefined
                        }
                    >
                        <ArrowUp />
                    </Action>
                    <Action
                        label="Move down"
                        onClick={
                            index < siblings.length - 1
                                ? () => onChange(move(blocks, block.id, 1))
                                : undefined
                        }
                    >
                        <ArrowDown />
                    </Action>
                    <Action
                        label="Move into the block above"
                        onClick={
                            previous && accepts(previous)
                                ? () =>
                                      onChange(
                                          append(without, previous.id, block),
                                      )
                                : undefined
                        }
                    >
                        <IndentIncrease />
                    </Action>
                    <Action
                        label="Move out of its parent"
                        onClick={
                            parent && accepts(grandparent)
                                ? () =>
                                      onChange(
                                          insertAfter(
                                              without,
                                              parent.id,
                                              block,
                                          ),
                                      )
                                : undefined
                        }
                    >
                        <IndentDecrease />
                    </Action>
                    <Action label="Remove" onClick={onRemove}>
                        <Trash2 />
                    </Action>
                </div>
            </div>

            {Object.entries(errors)
                .filter(([path]) => !path.startsWith('/props/'))
                .map(([path, message]) => (
                    <InputError key={path} message={message} />
                ))}

            {type ? (
                <ObjectFields
                    schema={type.props}
                    value={block.props}
                    path="/props"
                    errors={errors}
                    onChange={(props) =>
                        onChange(replace(blocks, { ...block, props }))
                    }
                />
            ) : (
                <p className="text-sm text-muted-foreground">
                    This block is no longer installed. Remove it to save the
                    page.
                </p>
            )}
        </section>
    );
}

/** aria-disabled, not disabled: a button that disables itself when pressed would lose the keyboard focus. */
function Action({
    label,
    onClick,
    children,
}: {
    label: string;
    /** Undefined when the action is not possible. */
    onClick: (() => void) | undefined;
    children: ReactNode;
}) {
    return (
        <Tooltip>
            <TooltipTrigger asChild>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    aria-label={label}
                    aria-disabled={!onClick}
                    onClick={onClick}
                    // The name of an action that is off is worth reading too.
                    className="aria-disabled:pointer-events-auto aria-disabled:cursor-not-allowed aria-disabled:opacity-40"
                >
                    {children}
                </Button>
            </TooltipTrigger>
            <TooltipContent>{label}</TooltipContent>
        </Tooltip>
    );
}
