import { ChevronRight, CircleAlert, TriangleAlert, X } from 'lucide-react';
import { memo, useEffect } from 'react';
import type { PointerEvent, RefObject } from 'react';
import { blockLook } from '@/components/blocks/block-groups';
import { typeOf } from '@/components/blocks/tree';
import type { BlockInstance, BlockType } from '@/components/blocks/tree';
import { textIn } from '@/components/builder/document';
import { IconButton } from '@/components/icon-button';
import { placed } from '@/components/builder/overlay';
import type { Point } from '@/components/builder/point-menu';
import { useRoot } from '@/components/builder/root';
import { t } from '@/lib/t';
import { cn } from '@/lib/utils';

export type Problem = 'error' | 'warning';

type Row = {
    id: string;
    type: string;
    title: string;
    text: string | undefined;
    depth: number;
    index: number;
    size: number;
    /** Undefined for a block that holds none. */
    isOpen: boolean | undefined;
};

/** The rows on screen, in the order of the page. What is inside a folded block is left out. */
export const rowsOf = (
    blocks: BlockInstance[],
    folded: Set<string>,
    catalogue: BlockType[],
    depth = 0,
): Row[] =>
    blocks.flatMap((block, index) => {
        const isOpen =
            block.children.length > 0 ? !folded.has(block.id) : undefined;

        return [
            {
                id: block.id,
                type: block.type,
                title: typeOf(catalogue, block.type)?.title ?? block.type,
                text: textIn(block, catalogue),
                depth,
                index,
                size: blocks.length,
                isOpen,
            },
            ...(isOpen
                ? rowsOf(block.children, folded, catalogue, depth + 1)
                : []),
        ];
    });

const rowAt = (target: EventTarget) =>
    (target as Element).closest<HTMLElement>('[data-row]');

/** The blocks of the page as a tree, to find one, to select it and to move it. */
export function Navigator({
    ref,
    rows,
    selected,
    problems,
    onSelect,
    onFold,
    onPoint,
    onGrab,
    onMenu,
    onFocus,
    onClose,
}: {
    /** The tree, which scrolls. */
    ref: RefObject<HTMLUListElement | null>;
    rows: Row[];
    selected: string | null;
    problems: Map<string, Problem>;
    onSelect: (id: string) => void;
    onFold: (id: string) => void;
    /** The pointer is over the row of a block, or over none. */
    onPoint: (id: string | null) => void;
    onGrab: (
        event: globalThis.PointerEvent,
        id: string,
        row: HTMLElement,
    ) => void;
    onMenu: (id: string, at: Point) => void;
    /** From now on the keys are used here. */
    onFocus: () => void;
    onClose: () => void;
}) {
    const root = useRoot();
    // One row takes the focus, and the arrows go to the others.
    const reached = rows.some(({ id }) => id === selected)
        ? selected
        : rows[0]?.id;

    useEffect(() => {
        const tree = ref.current!;
        const row = tree.querySelector<HTMLElement>('[aria-selected=true]');

        if (!row) {
            return;
        }

        const top = row.offsetTop;

        if (
            top < tree.scrollTop ||
            top + row.offsetHeight > tree.scrollTop + tree.clientHeight
        ) {
            tree.scrollTop = top - tree.clientHeight / 2;
        }

        // The keys that select go on from the new row.
        if (tree.contains(document.activeElement)) {
            row.focus({ preventScroll: true });
        }
    }, [ref, selected]);

    return (
        <section
            aria-label={t('Navigator')}
            data-side="right"
            className="relative z-10 flex w-64 max-w-[88vw] shrink-0 flex-col border-l bg-card max-lg:absolute max-lg:inset-y-0 max-lg:right-0 max-lg:z-20 max-lg:shadow-raised"
        >
            <div className="flex h-12 shrink-0 items-center justify-between border-b pr-2 pl-4">
                <h2 className="text-sm/5 font-semibold">{t('Navigator')}</h2>
                <IconButton
                    size="sm"
                    className="px-2"
                    label={t('Close the navigator')}
                    onClick={onClose}
                >
                    <X aria-hidden="true" />
                </IconButton>
            </div>
            <ul
                ref={ref}
                role="tree"
                aria-label={t(
                    root === 'page'
                        ? 'Blocks of the page'
                        : root === 'header'
                          ? 'Blocks of the header'
                          : 'Blocks of the footer',
                )}
                className="group/tree relative min-h-0 flex-1 overflow-y-auto p-2 [overflow-anchor:none]"
                onFocus={onFocus}
                onPointerDown={(event: PointerEvent) => {
                    const row = rowAt(event.target);

                    // A finger scrolls the list.
                    if (
                        row &&
                        event.button === 0 &&
                        event.pointerType === 'mouse' &&
                        !(event.target as Element).closest('[data-fold]')
                    ) {
                        onGrab(event.nativeEvent, row.dataset.row!, row);
                    }
                }}
                onClick={(event) => {
                    const row = rowAt(event.target);

                    if (!row) {
                        return;
                    }

                    if ((event.target as Element).closest('[data-fold]')) {
                        onFold(row.dataset.row!);
                    } else {
                        onSelect(row.dataset.row!);
                        row.focus({ preventScroll: true });
                    }
                }}
                onContextMenu={(event) => {
                    const row = rowAt(event.target);

                    if (row) {
                        event.preventDefault();
                        onMenu(row.dataset.row!, {
                            x: event.clientX,
                            y: event.clientY,
                        });
                    }
                }}
                onPointerOver={(event) =>
                    event.pointerType === 'mouse' &&
                    onPoint(rowAt(event.target)?.dataset.row ?? null)
                }
                onPointerLeave={() => onPoint(null)}
            >
                {rows.map((row) => (
                    <TreeRow
                        key={row.id}
                        {...row}
                        isSelected={row.id === selected}
                        isReached={row.id === reached}
                        problem={problems.get(row.id)}
                    />
                ))}
                <li
                    role="none"
                    data-part="tree-line"
                    className={cn(
                        placed,
                        'pointer-events-none z-10 bg-primary shadow-[0_0_0_1px_var(--edge)]',
                    )}
                />
            </ul>
            {rows.length === 0 && (
                <p className="p-4 text-sm/6 text-muted-foreground">
                    {t(
                        root === 'page'
                            ? 'The page has no blocks yet.'
                            : root === 'header'
                              ? 'The header has no blocks yet.'
                              : 'The footer has no blocks yet.',
                    )}
                </p>
            )}
        </section>
    );
}

const TreeRow = memo(function TreeRow({
    id,
    type,
    title,
    text,
    depth,
    index,
    size,
    isOpen,
    isSelected,
    isReached,
    problem,
}: Row & {
    isSelected: boolean;
    isReached: boolean;
    problem: Problem | undefined;
}) {
    const Icon = blockLook(type).icon;
    const Mark = problem === 'error' ? CircleAlert : TriangleAlert;

    return (
        <li
            role="treeitem"
            data-row={id}
            data-depth={depth}
            aria-level={depth + 1}
            aria-posinset={index + 1}
            aria-setsize={size}
            aria-selected={isSelected}
            aria-expanded={isOpen}
            tabIndex={isReached ? 0 : -1}
            style={{ paddingLeft: `${0.125 + depth * 0.875}rem` }}
            className="flex h-8 cursor-pointer items-center gap-1.5 rounded-sm pr-2 text-[13px]/5 outline-none select-none [transition:background-color_140ms,box-shadow_180ms,opacity_180ms,translate_180ms_var(--ease-motion)] hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring/50 focus-visible:ring-inset aria-selected:bg-input/25 data-held:opacity-30 data-target:ring-2 data-target:ring-primary data-target:ring-inset max-md:h-10"
        >
            <span
                data-fold={isOpen === undefined ? undefined : ''}
                // The keyboard folds with the arrows, and aria-expanded says it.
                aria-hidden="true"
                className="grid h-full w-5 shrink-0 place-items-center"
            >
                {isOpen !== undefined && (
                    <ChevronRight
                        className={cn(
                            'size-3.5 text-muted-foreground transition-[rotate] duration-180 ease-motion',
                            isOpen && 'rotate-90',
                        )}
                    />
                )}
            </span>
            <Icon
                aria-hidden="true"
                className="size-3.5 shrink-0 text-muted-foreground"
            />
            <span className="shrink-0 font-medium">{title}</span>
            <span className="min-w-0 flex-1 truncate text-muted-foreground">
                {text}
            </span>
            {problem && (
                <>
                    <Mark
                        aria-hidden="true"
                        className={cn(
                            'size-3.5 shrink-0',
                            problem === 'error'
                                ? 'text-danger'
                                : 'text-warning',
                        )}
                    />
                    <span className="sr-only">
                        {`, ${t(problem === 'error' ? 'to fix' : 'worth a look')}`}
                    </span>
                </>
            )}
        </li>
    );
});
