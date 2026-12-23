import {
    ArrowDown,
    ArrowUp,
    IndentDecrease,
    IndentIncrease,
    Trash2,
} from 'lucide-react';
import type { ReactNode, Ref } from 'react';
import { blockLook } from '@/components/blocks/block-groups';
import { ObjectFields } from '@/components/blocks/field';
import { moves, replace, typeOf } from '@/components/blocks/tree';
import type {
    BlockErrors,
    BlockInstance,
    BlockType,
    Moves,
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
    const type = typeOf(catalogue, block.type);
    const title = type?.title ?? block.type;
    const Icon = blockLook(block.type).icon;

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
                    <MoveActions
                        moves={moves(blocks, block.id, catalogue)}
                        onMove={(moved) => onChange(moved)}
                    />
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

const directions = [
    { to: 'up', label: 'Move up', icon: ArrowUp },
    { to: 'down', label: 'Move down', icon: ArrowDown },
    { to: 'into', label: 'Move into the block above', icon: IndentIncrease },
    { to: 'out', label: 'Move out of its parent', icon: IndentDecrease },
] as const;

/** The buttons that give a block another place without a drag. */
export function MoveActions({
    moves,
    onMove,
}: {
    moves: Moves;
    onMove: (blocks: BlockInstance[], label: string) => void;
}) {
    return directions.map(({ to, label, icon: Icon }) => {
        const moved = moves[to];

        return (
            <Action
                key={to}
                label={label}
                onClick={moved && (() => onMove(moved, label))}
            >
                <Icon />
            </Action>
        );
    });
}

/** aria-disabled, not disabled: a button that disables itself when pressed would lose the keyboard focus. */
export function Action({
    ref,
    label,
    onClick,
    children,
}: {
    ref?: Ref<HTMLButtonElement>;
    label: string;
    /** Undefined when the action is not possible. */
    onClick: (() => void) | undefined;
    children: ReactNode;
}) {
    return (
        <Tooltip>
            <TooltipTrigger asChild>
                <Button
                    ref={ref}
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
