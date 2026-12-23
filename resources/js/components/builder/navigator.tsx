import { ChevronRight, CircleAlert, TriangleAlert, X } from 'lucide-react';
import { memo, useEffect, useLayoutEffect, useRef } from 'react';
import type { PointerEvent, RefObject } from 'react';
import { blockLook } from '@/components/blocks/block-groups';
import { typeOf } from '@/components/blocks/tree';
import type { BlockInstance, BlockType } from '@/components/blocks/tree';
import { textIn } from '@/components/builder/document';
import { appear, ease, isCalm, play, time } from '@/components/builder/motion';
import type { Point } from '@/components/builder/point-menu';
import { Button } from '@/components/ui/button';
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
    // One row takes the focus, and the arrows go to the others.
    const reached = rows.some(({ id }) => id === selected)
        ? selected
        : rows[0]?.id;

    useSlidingRows(ref, rows.map(({ id }) => id).join());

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
            aria-label="Navigator"
            className="flex w-64 max-w-[88vw] shrink-0 animate-in flex-col border-l bg-card duration-180 fade-in-0 slide-in-from-right-8 max-lg:absolute max-lg:inset-y-0 max-lg:right-0 max-lg:z-20 max-lg:shadow-raised"
        >
            <div className="flex items-center justify-between border-b py-2 pr-2 pl-4">
                <h2 className="text-sm/5 font-semibold">Navigator</h2>
                <Button
                    variant="ghost"
                    size="sm"
                    className="px-2"
                    aria-label="Close the navigator"
                    title="Close the navigator"
                    onClick={onClose}
                >
                    <X aria-hidden="true" />
                </Button>
            </div>
            <ul
                ref={ref}
                role="tree"
                aria-label="Blocks of the page"
                className="group/tree relative min-h-0 flex-1 overflow-y-auto p-2"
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
                    hidden
                    className="pointer-events-none absolute top-0 left-0 z-10 h-[3px] rounded-full bg-primary shadow-[0_0_0_1px_var(--navy)] transition-[translate,width] duration-140 ease-out"
                />
            </ul>
            {rows.length === 0 && (
                <p className="p-4 text-sm/6 text-muted-foreground">
                    The page has no blocks yet.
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
            style={{ paddingLeft: `${depth * 0.875}rem` }}
            className="flex h-8 cursor-default items-center gap-1.5 rounded-md pr-2 text-sm/5 transition-[background-color,translate] duration-140 outline-none select-none hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring/50 focus-visible:ring-inset aria-selected:bg-primary/20 data-held:opacity-40 data-target:bg-primary/20 data-target:ring-2 data-target:ring-primary data-target:ring-inset max-md:h-10"
        >
            <span
                data-fold={isOpen === undefined ? undefined : ''}
                // The keyboard folds with the arrows, and aria-expanded says it.
                aria-hidden="true"
                className="grid h-full w-6 shrink-0 place-items-center"
            >
                {isOpen !== undefined && (
                    <ChevronRight
                        className={cn(
                            'size-3.5 text-muted-foreground transition-transform duration-140',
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
                        {problem === 'error' ? ', to fix' : ', worth a look'}
                    </span>
                </>
            )}
        </li>
    );
});

/** Rows go to their new place, and new ones come in. Only when the list is another one: not at each letter that is written. */
function useSlidingRows(
    tree: RefObject<HTMLUListElement | null>,
    order: string,
) {
    const tops = useRef<Map<string, number>>(null);

    useLayoutEffect(() => {
        const before = tops.current;
        const rows = [
            ...tree.current!.querySelectorAll<HTMLElement>('[data-row]'),
        ];
        const now = new Map(
            rows.map((row) => [row.dataset.row!, row.offsetTop]),
        );
        tops.current = now;

        if (!before) {
            return;
        }

        for (const row of rows) {
            const was = before.get(row.dataset.row!);
            const by = (was ?? 0) - now.get(row.dataset.row!)!;

            if (was === undefined) {
                appear(row);
            } else if (by !== 0 && !isCalm()) {
                play(
                    row,
                    [
                        { transform: `translateY(${by}px)` },
                        { transform: 'none' },
                    ],
                    { duration: time.base, easing: ease.out },
                );
            }
        }
    }, [tree, order]);
}
