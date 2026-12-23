import {
    ArrowDown,
    ArrowUp,
    Ellipsis,
    GripVertical,
    Pencil,
    Plus,
} from 'lucide-react';
import type { PointerEvent, ReactNode, Ref } from 'react';
import type { Line } from '@/components/builder/drag/aim';
import type { Box } from '@/components/builder/elements';
import { cn } from '@/lib/utils';

/**
 * What the builder draws over the page: frames, the bar of the block, the line of a drag. It is as large as the page and
 * scrolls with it. The functions below give the parts their place, and React does not draw for it.
 */
export function Overlay({
    ref,
    isDragging,
    bar,
    children,
}: {
    ref: Ref<HTMLDivElement>;
    isDragging: boolean;
    bar: ReactNode;
    children?: ReactNode;
}) {
    return (
        <div
            ref={ref}
            data-dragging={isDragging ? '' : undefined}
            className="pointer-events-none absolute inset-0 z-10 data-dragging:[&_[data-gap]]:hidden"
        >
            <Frame
                part="hover"
                className="border-2 border-primary shadow-[0_0_0_1px_--alpha(var(--navy)/55%)] data-locked:border-dashed data-locked:bg-background/40"
            />
            <Frame
                part="target"
                className="border-3 border-(--navy) data-refused:border-dashed data-refused:border-danger"
            />
            <Frame
                part="selected"
                className="border-2 border-primary shadow-[0_0_0_1px_var(--navy)] duration-180"
            />
            <div
                data-part="line"
                hidden
                className="absolute top-0 left-0 rounded-full bg-primary shadow-[0_0_0_1px_var(--navy)] transition-[translate,width,height] duration-140 ease-out"
            />
            {children}
            {bar}
        </div>
    );
}

const Frame = ({ part, className }: { part: string; className: string }) => (
    <div
        data-part={part}
        hidden
        className={cn(
            'group/frame absolute top-0 left-0 rounded-[2px] transition-[translate,width,height] duration-140 ease-out',
            className,
        )}
    >
        {part !== 'selected' && (
            <span
                data-part="tag"
                className="absolute bottom-full left-[-2px] mb-0 rounded-t-sm bg-primary px-1.5 text-xs/5 font-medium whitespace-nowrap text-primary-foreground group-data-inside/frame:top-0 group-data-inside/frame:bottom-auto group-data-inside/frame:rounded-t-none group-data-inside/frame:rounded-br-sm empty:hidden"
            />
        )}
    </div>
);

export const partOf = (overlay: HTMLElement, name: string) =>
    overlay.querySelector<HTMLElement>(`:scope > [data-part=${name}]`)!;

/** Give a part a place. One that was hidden shows there at once, and one that is shown glides. */
export function put(part: HTMLElement, box: Box | null) {
    if (!box) {
        part.hidden = true;

        return;
    }

    if (part.hidden) {
        part.style.transition = 'none';
        part.hidden = false;
    }

    part.style.translate = `${box.left}px ${box.top}px`;
    part.style.width = `${box.width}px`;
    part.style.height = `${box.height}px`;

    if (part.style.transition) {
        // Takes the place without a transition before there is one again.
        requestAnimationFrame(() => {
            part.style.transition = '';
        });
    }
}

const around = ({ left, top, width, height }: Box, by: number): Box => ({
    left: left - by,
    top: top - by,
    width: width + by * 2,
    height: height + by * 2,
});

export function drawFrame(
    overlay: HTMLElement,
    name: 'hover' | 'selected' | 'target',
    box: Box | null,
    tag = '',
) {
    const frame = partOf(overlay, name);
    put(frame, box && around(box, 2));

    if (box && name !== 'selected') {
        frame.querySelector('[data-part=tag]')!.textContent = tag;
        // No room above it.
        frame.toggleAttribute('data-inside', box.top < 22);
    }
}

export function drawTarget(
    overlay: HTMLElement,
    box: Box | null,
    tag: string,
    isRefused: boolean,
) {
    partOf(overlay, 'target').toggleAttribute('data-refused', isRefused);
    drawFrame(overlay, 'target', box, tag);
}

export function drawLine(overlay: HTMLElement, line: Line | null) {
    const part = partOf(overlay, 'line');
    const upright = String(line?.isUpright);

    // From lying to standing it would turn through the page.
    if (line && part.dataset.upright !== upright) {
        part.hidden = true;
        part.dataset.upright = upright;
    }

    put(part, line);
}

export function hideAll(overlay: HTMLElement) {
    for (const name of [
        'hover',
        'selected',
        'target',
        'line',
        'bar',
        'columns',
    ]) {
        partOf(overlay, name)?.setAttribute('hidden', '');
    }
}

/** The buttons that add a section: one before each block of the page, and one after the last. */
export const Gaps = ({
    names,
    onAdd,
}: {
    /** Of the blocks of the page. */
    names: string[];
    onAdd: (index: number, button: HTMLElement) => void;
}) =>
    [...names, null].map((name, index) => (
        <button
            // Each is a position.
            // eslint-disable-next-line react/no-array-index-key
            key={index}
            type="button"
            data-gap={index}
            // On an empty page there is nothing else to see.
            data-only={names.length === 0 ? '' : undefined}
            aria-label={
                name === null
                    ? 'Add a section at the end'
                    : `Add a section before ${name}`
            }
            title="Add a section here"
            aria-haspopup="menu"
            // With the keyboard it is in the menu of a block. An empty page has none.
            tabIndex={names.length === 0 ? 0 : -1}
            onClick={(event) => onAdd(index, event.currentTarget)}
            className="absolute top-0 left-1/2 -mt-4 -ml-4 grid size-8 scale-75 place-items-center rounded-full bg-primary text-primary-foreground opacity-0 shadow-[0_0_0_1px_var(--navy)] transition-[opacity,scale] duration-140 outline-none focus-visible:scale-100 focus-visible:opacity-100 focus-visible:ring-[3px] focus-visible:ring-ring/50 data-near:pointer-events-auto data-near:scale-100 data-near:opacity-100 data-only:pointer-events-auto data-only:scale-100 data-only:opacity-100"
        >
            <Plus aria-hidden="true" className="size-4" />
        </button>
    ));

const BAR = 34;
const GAP = 6;

/**
 * The place of the bar beside a block, where it hides the least of what is written. In a block taller than the window it stays in
 * sight, inside the block.
 */
export function placeBar(
    bar: { width: number },
    block: Box,
    view: Box,
    texts: Box[],
): { left: number; top: number } {
    const first = view.top + GAP;
    const last = view.top + view.height - BAR - GAP;
    const inView = (left: number) =>
        Math.max(
            view.left + 2,
            Math.min(left, view.left + view.width - bar.width - 2),
        );
    const sides = [
        inView(block.left),
        inView(block.left + block.width - bar.width),
    ];
    const outside = [
        block.top - BAR - GAP,
        block.top + block.height + GAP,
    ].filter((top) => top >= first && top <= last);
    const tops =
        outside.length > 0
            ? outside
            : [Math.max(first, Math.min(block.top + GAP, last))];

    const hides = ({ left, top }: { left: number; top: number }) =>
        texts.reduce((sum, text) => {
            const width =
                Math.min(left + bar.width, text.left + text.width) -
                Math.max(left, text.left);
            const height =
                Math.min(top + BAR, text.top + text.height) -
                Math.max(top, text.top);

            return width > 0 && height > 0 ? sum + width * height : sum;
        }, 0);

    return tops
        .flatMap((top) => sides.map((left) => ({ left, top })))
        .reduce((best, spot) => (hides(spot) < hides(best) ? spot : best));
}

const barButton =
    'grid w-9 place-items-center outline-none hover:bg-white/15 focus-visible:ring-2 focus-visible:ring-white focus-visible:ring-inset aria-disabled:opacity-40';

/** What can be done with the selected block, beside it. */
export function BlockBar({
    title,
    onGrab,
    onEdit,
    onUp,
    onDown,
    onMore,
}: {
    title: string;
    onGrab: (event: PointerEvent<HTMLElement>) => void;
    onEdit: () => void;
    onUp: (() => void) | undefined;
    onDown: (() => void) | undefined;
    /** Everything else, in a menu under the button. */
    onMore: (button: HTMLElement) => void;
}) {
    return (
        <div
            data-part="bar"
            role="toolbar"
            aria-label={`${title}, selected`}
            hidden
            className="pointer-events-auto absolute top-0 left-0 flex h-[34px] items-stretch overflow-hidden rounded-md bg-(--navy) text-white shadow-raised [&[hidden]]:hidden"
        >
            {/* Not a button: the keyboard moves a block with the arrows beside it. */}
            <div
                onPointerDown={onGrab}
                title="Drag to move"
                className="flex max-w-48 cursor-grab touch-none items-center gap-1 bg-primary pr-2.5 pl-1.5 text-sm font-medium text-primary-foreground select-none"
            >
                <GripVertical aria-hidden="true" className="size-4 shrink-0" />
                <span className="truncate">{title}</span>
            </div>
            {[
                // The panel is over the page there, and stays closed until it is asked for.
                {
                    label: 'Edit',
                    icon: Pencil,
                    act: onEdit,
                    className: 'lg:hidden',
                },
                { label: 'Move up', icon: ArrowUp, act: onUp },
                { label: 'Move down', icon: ArrowDown, act: onDown },
            ].map(({ label, icon: Icon, act, className }) => (
                <button
                    key={label}
                    type="button"
                    aria-label={label}
                    title={label}
                    aria-disabled={!act}
                    onClick={act}
                    className={cn(barButton, className)}
                >
                    <Icon aria-hidden="true" className="size-4" />
                </button>
            ))}
            <button
                type="button"
                aria-label="More"
                title="More"
                aria-haspopup="menu"
                onClick={(event) => onMore(event.currentTarget)}
                className={barButton}
            >
                <Ellipsis aria-hidden="true" className="size-4" />
            </button>
        </div>
    );
}
