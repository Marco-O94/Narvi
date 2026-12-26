import { useRef } from 'react';
import { ease, play, time } from '@/components/builder/motion';
import type { Box } from '@/components/builder/elements';
import { placed } from '@/components/builder/overlay';
import { t } from '@/lib/t';
import { cn } from '@/lib/utils';

/** The two columns that a grid can have, by how much of the room the first one takes. The schema of core/grid has these and no others. */
const splits = [
    { value: 'one-two', first: 1 / 3, words: '1/3 + 2/3' },
    { value: 'two-three', first: 2 / 5, words: '2/5 + 3/5' },
    { value: 'halves', first: 1 / 2, words: '1/2 + 1/2' },
    { value: 'three-two', first: 3 / 5, words: '3/5 + 2/5' },
    { value: 'two-one', first: 2 / 3, words: '2/3 + 1/3' },
];

const splitOf = (columns: unknown) =>
    splits.findIndex(({ value }) => value === (columns ?? 'halves'));

/** Where the two columns of a grid meet, in its own pixels. Undefined when it shows another number of them, as on a phone. */
export function seamOf(
    grid: HTMLElement,
    columns: unknown,
): number | undefined {
    const style = getComputedStyle(grid);
    const tracks = style.gridTemplateColumns.split(' ').map(parseFloat);
    const [first, second] = tracks;

    // On a tablet two equal columns may stand for these: there a change would not show.
    return tracks.length === 2 &&
        Math.abs(
            first / (first + second) - (splits[splitOf(columns)]?.first ?? 0),
        ) < 0.02
        ? first + (parseFloat(style.columnGap) || 0) / 2
        : undefined;
}

/** The line between two columns, to drag from one of the allowed widths to the next. */
export function ColumnHandle({
    columns,
    boxOfGrid,
    onChange,
}: {
    columns: unknown;
    /** In the window. */
    boxOfGrid: () => Box | undefined;
    /** One drag is one session, and one step of the history. */
    onChange: (columns: string, session: number) => void;
}) {
    const session = useRef(0);
    const grid = useRef<Box>(undefined);
    const at = splitOf(columns);
    const go = (index: number) => {
        const split = splits[Math.max(0, Math.min(splits.length - 1, index))];

        if (split !== splits[at]) {
            onChange(split.value, session.current);
        }
    };

    return (
        <div
            data-part="columns"
            role="slider"
            tabIndex={0}
            aria-label={t('Width of the columns')}
            aria-orientation="horizontal"
            aria-valuemin={1}
            aria-valuemax={splits.length}
            aria-valuenow={at + 1}
            aria-valuetext={splits[at]?.words}
            className={cn(
                placed,
                'group/seam grid w-5 cursor-col-resize touch-none place-items-center outline-none data-shown:pointer-events-auto',
            )}
            onKeyDown={(event) => {
                const by = { ArrowLeft: -1, ArrowRight: 1 }[event.key];

                if (by) {
                    event.preventDefault();
                    // On the canvas they select another block.
                    event.stopPropagation();
                    session.current += 1;
                    go(at + by);
                }
            }}
            onPointerDown={(event) => {
                event.preventDefault();
                event.currentTarget.setPointerCapture(event.pointerId);
                session.current += 1;
                grid.current = boxOfGrid();
            }}
            onPointerMove={(event) => {
                if (
                    !grid.current ||
                    !event.currentTarget.hasPointerCapture(event.pointerId)
                ) {
                    return;
                }

                const { left, width } = grid.current;
                const first = (event.clientX - left) / width;
                const far = splits.map((split) =>
                    Math.abs(split.first - first),
                );
                go(far.indexOf(Math.min(...far)));
            }}
            onLostPointerCapture={(event) => {
                grid.current = undefined;
                play(
                    event.currentTarget.firstElementChild!,
                    [{ scale: 1.3 }, { scale: 1 }],
                    { duration: time.base, easing: ease.settle },
                );
            }}
        >
            <span className="h-12 max-h-full w-1.5 rounded-full bg-primary shadow-[0_0_0_1px_var(--edge)] group-hover/seam:h-full group-focus-visible/seam:h-full group-active/seam:h-full" />
            <span className="absolute top-1/2 left-full hidden -translate-y-1/2 rounded-sm bg-popover px-1.5 text-xs/5 whitespace-nowrap text-popover-foreground shadow-floating outline outline-border group-hover/seam:block group-focus-visible/seam:block group-active/seam:block">
                {splits[at]?.words}
            </span>
        </div>
    );
}
