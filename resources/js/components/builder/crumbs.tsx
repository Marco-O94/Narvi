import { ChevronRight } from 'lucide-react';
import { Fragment, useLayoutEffect, useRef } from 'react';
import type { ReactNode } from 'react';
import { humanise } from '@/components/blocks/schema';
import { trail, typeOf } from '@/components/blocks/tree';
import type { BlockInstance, BlockType } from '@/components/blocks/tree';
import { useRoot } from '@/components/builder/root';

/** Under the page: what the selected block is inside of, and how large the page is shown. */
export function Crumbs({
    blocks,
    selected,
    catalogue,
    onSelect,
    children,
}: {
    blocks: BlockInstance[];
    selected: string | null;
    catalogue: BlockType[];
    onSelect: (id: string | null) => void;
    children: ReactNode;
}) {
    const root = useRoot();
    const path = [
        { id: null, title: humanise(root) },
        ...(selected === null ? [] : trail(blocks, selected)).map(
            ({ id, type }) => ({
                id,
                title: typeOf(catalogue, type)?.title ?? type,
            }),
        ),
    ];

    const list = useRef<HTMLOListElement>(null);
    const shown = path.map(({ title }) => title).join();

    // The end of a long path matters most.
    useLayoutEffect(() => {
        list.current!.scrollLeft = list.current!.scrollWidth;
    }, [selected, shown]);

    return (
        <div
            data-side="bottom"
            className="relative z-10 flex h-9 shrink-0 items-center justify-between gap-4 border-t bg-card px-3 text-xs/5"
        >
            <nav
                aria-label="Selected block"
                data-slide="start"
                className="min-w-0"
            >
                <ol ref={list} className="flex items-center overflow-hidden">
                    {path.map(({ id, title }, index) => (
                        <Fragment key={id}>
                            <li className="shrink-0">
                                <button
                                    type="button"
                                    aria-current={
                                        index === path.length - 1 || undefined
                                    }
                                    onClick={() => onSelect(id)}
                                    className="rounded-sm px-1.5 py-1 text-muted-foreground transition-colors duration-140 outline-none hover:bg-accent hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:ring-inset aria-[current]:font-semibold aria-[current]:text-foreground"
                                >
                                    {title}
                                </button>
                            </li>
                            {index < path.length - 1 && (
                                <li aria-hidden="true">
                                    <ChevronRight className="size-3 text-muted-foreground" />
                                </li>
                            )}
                        </Fragment>
                    ))}
                </ol>
            </nav>
            {children}
        </div>
    );
}
