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
import { fadeOut, isGliding } from '@/components/builder/glide';
import { play, time } from '@/components/builder/motion';
import { t } from '@/lib/t';
import { cn } from '@/lib/utils';

/** A part that is given its place by put(): it glides there when it was in sight, and only fades when it comes or goes. */
export const placed =
    'invisible absolute top-0 left-0 opacity-0 [transition:opacity_140ms,visibility_140ms,translate_var(--glide)_var(--ease-motion),width_var(--glide)_var(--ease-motion),height_var(--glide)_var(--ease-motion)] data-shown:visible data-shown:opacity-100';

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
            data-overlay=""
            data-dragging={isDragging ? '' : undefined}
            className="group/overlay pointer-events-none absolute inset-0 z-10"
        >
            <div data-part="places" />
            <Frame
                part="hover"
                className="border border-primary shadow-[0_0_0_1px_--alpha(var(--edge)/55%)] data-locked:border-dashed data-locked:bg-background/40"
            >
                <Tag className="mb-px group-data-inside/frame:mb-0" />
            </Frame>
            <Frame
                part="selected"
                className="border-2 border-primary shadow-[0_0_0_1px_var(--edge)]"
            />
            <div
                data-part="line"
                className={cn(
                    placed,
                    'bg-primary shadow-[0_0_0_1px_var(--edge)]',
                )}
            />
            {children}
            {bar}
        </div>
    );
}

const Frame = ({
    part,
    className,
    children,
}: {
    part: string;
    className: string;
    children?: ReactNode;
}) => (
    <div data-part={part} className={cn('group/frame', placed, className)}>
        {children}
    </div>
);

const tag =
    'absolute bottom-full -left-px rounded-t-[4px] bg-primary px-1.5 text-[11px]/4.5 font-semibold whitespace-nowrap text-primary-foreground group-data-inside/frame:top-0 group-data-inside/frame:bottom-auto group-data-inside/frame:rounded-t-none group-data-inside/frame:rounded-br-[4px] empty:hidden';

const Tag = ({ className }: { className: string }) => (
    <span data-part="tag" className={cn(tag, className)} />
);

export const partOf = (overlay: HTMLElement, name: string) =>
    overlay.querySelector<HTMLElement>(`:scope > [data-part=${name}]`)!;

/** Show a part, or hide it. One that was in sight already takes this long to its new place, and with the page it goes by itself. */
function appearAt(part: HTMLElement, isShown: boolean, duration: number) {
    const glides = part.hasAttribute('data-shown') && !isGliding();
    part.toggleAttribute('data-shown', isShown);

    if (isShown) {
        part.style.setProperty('--glide', `${glides ? duration : 0}ms`);
    }
}

export function put(
    part: HTMLElement,
    box: Box | null,
    duration: number = time.base,
) {
    appearAt(part, box !== null, duration);

    if (box) {
        part.style.translate = `${box.left}px ${box.top}px`;
        part.style.width = `${box.width}px`;
        part.style.height = `${box.height}px`;
    }
}

/** A frame around a block, on whole pixels: its lines are as thick everywhere. */
export function drawFrame(
    overlay: HTMLElement,
    name: 'hover' | 'selected',
    box: Box | null,
    duration: number,
    label = '',
) {
    const frame = partOf(overlay, name);
    const by = name === 'selected' ? 2 : 1;

    if (!box) {
        put(frame, null);

        return;
    }

    const left = Math.round(box.left);
    const top = Math.round(box.top);
    put(
        frame,
        {
            left: left - by,
            top: top - by,
            width: Math.round(box.left + box.width) - left + by * 2,
            height: Math.round(box.top + box.height) - top + by * 2,
        },
        duration,
    );

    if (name === 'hover') {
        frame.querySelector('[data-part=tag]')!.textContent = label;
        // No room above it.
        frame.toggleAttribute('data-inside', top < 20);
    }
}

/** What a drag shows of a container: that the block goes into it, that it could, or that it cannot. */
export type Place = {
    id: string;
    kind: 'target' | 'open' | 'refused';
    box: Box;
    title: string;
    isEmpty: boolean;
};

const kinds = {
    open: 'outline-1 -outline-offset-1 outline-primary outline-dashed before:-inset-px before:border before:border-(--edge)/35',
    target: 'outline-2 outline-primary before:-inset-[3px] before:border-3 before:border-(--edge)',
    refused:
        'bg-danger/7 outline-2 outline-danger outline-dashed before:-inset-[3px] before:border-3 before:border-white',
};

/** Each stays where it is and only fades. */
export function drawPlaces(overlay: HTMLElement, places: Place[]) {
    const holder = partOf(overlay, 'places');
    const wanted = new Map(
        places.map((place) => [`${place.kind} ${place.id}`, place]),
    );

    for (const shown of [...holder.children] as HTMLElement[]) {
        const isWanted = wanted.delete(shown.dataset.place!);
        shown.toggleAttribute('data-shown', isWanted);

        if (!isWanted) {
            setTimeout(
                () => shown.hasAttribute('data-shown') || shown.remove(),
                time.base,
            );
        }
    }

    for (const [key, { kind, box, title, isEmpty }] of wanted) {
        const place = document.createElement('div');
        place.dataset.place = key;
        place.toggleAttribute('data-inside', box.top < 20);
        place.className = cn(
            // The edge is under the outline, or it would hide it.
            "group/frame absolute isolate opacity-0 transition-opacity duration-180 ease-[ease] before:absolute before:-z-1 before:content-[''] data-shown:opacity-100",
            kinds[kind],
            kind === 'target' && isEmpty && 'bg-primary/12',
        );
        place.style.cssText = `left:${box.left}px;top:${box.top}px;width:${box.width}px;height:${box.height}px`;

        if (kind === 'target') {
            const label = document.createElement('span');
            label.className = tag;
            label.textContent = title;
            place.append(label);
        }

        holder.append(place);
        // The fade needs a start.
        void getComputedStyle(place).opacity;
        place.dataset.shown = '';
    }
}

/** The line where a block would go. In another container it does not travel, or it would turn and swell on the way. */
export function drawLine(
    overlay: HTMLElement,
    line: Line | null,
    holder?: string,
) {
    const part = partOf(overlay, 'line');
    const isElsewhere =
        line !== null &&
        part.hasAttribute('data-shown') &&
        part.dataset.holder !== `${holder}`;

    if (isElsewhere) {
        fadeOut(overlay, part.cloneNode() as HTMLElement, time.fast);
    }

    put(part, line, isElsewhere ? 0 : time.base);

    if (line) {
        part.dataset.holder = `${holder}`;
    }

    if (isElsewhere) {
        play(part, [{ opacity: 0 }, { opacity: 1 }], {
            duration: time.fast,
            easing: 'ease',
        });
    }
}

export const hideAll = (overlay: HTMLElement) =>
    overlay
        .querySelectorAll(':scope > [data-shown]')
        .forEach((part) => part.removeAttribute('data-shown'));

/** The buttons that add a section, one before each block. Under the last one a page has its own: see PageEnd. */
export const Gaps = ({
    names,
    hasLast,
    onAdd,
}: {
    /** Of the blocks of the page. */
    names: string[];
    /** One more, after the last block. */
    hasLast: boolean;
    onAdd: (index: number, button: HTMLElement) => void;
}) =>
    [
        ...names.map((name) => t('Add a section before :name', { name })),
        ...(hasLast
            ? [t('Add a section after :name', { name: names.at(-1)! })]
            : []),
    ].map((label, index) => (
        <button
            // Each is a position.
            // eslint-disable-next-line react/no-array-index-key
            key={index}
            type="button"
            data-gap={index}
            aria-label={label}
            title={t('Add a section here')}
            aria-haspopup="menu"
            // With the keyboard it is in the menu of a block.
            tabIndex={-1}
            onClick={(event) => onAdd(index, event.currentTarget)}
            className="absolute top-0 left-1/2 -mt-3.5 -ml-3.5 grid size-7 place-items-center rounded-full bg-primary text-primary-foreground opacity-0 shadow-[0_0_0_2px_#fff,var(--shadow-floating)] outline-none [transition:opacity_180ms,scale_180ms_var(--ease-settle)] group-data-dragging/overlay:pointer-events-none! group-data-dragging/overlay:opacity-0! focus-visible:opacity-100 focus-visible:ring-[3px] focus-visible:ring-ring/50 data-near:pointer-events-auto data-near:opacity-100 lively:hover:scale-110 lively:active:scale-97"
        >
            <Plus aria-hidden="true" className="size-4" />
        </button>
    ));

/** Between the bar and its block, and between the bar and the edge of the window. */
const GAP = 6;
/** How far from the block a text can be hidden by its bar. */
export const REACH = 60;

type Size = { width: number; height: number };
type Spot = { left: number; top: number };
/** A line or a picture, and how much it matters that it can be seen. */
type Text = Box & { weight: number };

const overlap = (from: number, size: number, start: number, by: number) =>
    Math.max(0, Math.min(from + size, start + by) - Math.max(from, start));

/** How much of the texts a bar hides there. */
const hidden = ({ left, top }: Spot, { width, height }: Size, texts: Text[]) =>
    texts.reduce(
        (sum, text) =>
            sum +
            (text.weight *
                overlap(text.left, text.width, left, width) *
                overlap(text.top, text.height, top, height)) /
                (text.width * text.height),
        0,
    );

const inView = (left: number, { width }: Size, view: Box) =>
    Math.max(
        view.left + GAP,
        Math.min(left, view.left + view.width - width - 16),
    );

/**
 * The place of the bar of the selected block. On another block it would seem to belong to that one: where there is no free room
 * above, or beside a small block, it is inside the top edge of its own, or under a block that is too narrow to hold it.
 */
export function placeBlockBar(
    bar: Size,
    block: Box,
    view: Box,
    /** The width of the page. */
    room: number,
    /** The other blocks, without those that hold it. */
    others: Box[],
    /** What is written in the block. */
    texts: Text[],
): Spot & { isCorner: boolean } {
    const { width, height } = bar;
    const above = block.top - height - GAP;
    const middle = block.top + (block.height - height) / 2;
    const below = block.top + block.height + GAP;
    const end = block.left + block.width;
    // Inside it the bar would hide most of the block.
    const isSmall = block.width < width * 2 && block.height < height * 2;
    const isNarrow = block.width < width + 16;
    const top =
        block.height < height + 16
            ? middle
            : Math.max(
                  block.top + 8,
                  Math.min(view.top + 8, block.top + block.height - height - 8),
              );
    const [{ left }] = [end - width - 8, block.left + 8]
        .map((left, index) => {
            const spot = {
                left: inView(isNarrow ? block.left : left, bar, view),
                top,
            };

            return { ...spot, cost: hidden(spot, bar, texts) + index * 0.01 };
        })
        .sort((a, b) => a.cost - b.cost);
    const inside = { left, top, isCorner: true };
    const beside = (left: number, top: number) => ({
        left,
        top,
        isCorner: false,
    });
    const free = [
        beside(block.left, above),
        beside(end - width, above),
        ...(isSmall
            ? [beside(end + 8, middle), beside(block.left - width - 8, middle)]
            : [inside]),
        ...(isNarrow
            ? [beside(block.left, below), beside(end - width, below)]
            : []),
    ].find(
        ({ left, top }) =>
            left > -16 &&
            left + width < room + 16 &&
            left >= view.left &&
            left + width <= view.left + view.width &&
            top >= view.top + GAP &&
            top + height <= view.top + view.height - GAP &&
            others.every(
                (other) =>
                    overlap(other.left, other.width, left, width) < 2 ||
                    overlap(other.top, other.height, top, height) < 2,
            ),
    );

    return free ?? inside;
}

/**
 * The place of the bar for the text that is being written, where it hides the least of what is written around it. When none of them
 * is in sight, as with a text taller than the window, it is in the corner of the text.
 */
export function placeBar(
    bar: Size,
    block: Box,
    /** What the block is in. */
    holder: Box,
    view: Box,
    /** The width of the page. */
    room: number,
    texts: Text[],
): Spot & { isCorner: boolean } {
    const { width, height } = bar;
    const above = block.top - height - GAP;
    const below = block.top + block.height + GAP;
    const middle = block.top + (block.height - height) / 2;
    const end = block.left + block.width;
    const farEnd = holder.left + holder.width - width;
    const [best] = [
        { left: block.left, top: above },
        { left: end - width, top: above },
        { left: farEnd, top: above },
        { left: block.left, top: below },
        { left: end - width, top: below },
        { left: farEnd, top: below },
        { left: end + 8, top: middle },
        { left: block.left - width - 8, top: middle },
    ]
        .map((spot, index) => ({
            ...spot,
            cost: hidden(spot, bar, texts) + index * 0.01,
        }))
        .filter(
            ({ left, top }) =>
                // On the page, and not so far to the right that it seems to be about another block.
                left > -16 &&
                left + width < room + 16 &&
                left - end < 80 &&
                // And in sight.
                left >= view.left &&
                left + width <= view.left + view.width &&
                top >= view.top + GAP &&
                top + height <= view.top + view.height - GAP,
        )
        .sort((a, b) => a.cost - b.cost);

    return best
        ? { left: inView(best.left, bar, view), top: best.top, isCorner: false }
        : {
              left: inView(end - width - 8, bar, view),
              top: Math.max(
                  block.top + 8,
                  Math.min(view.top + 8, block.top + block.height - height - 8),
              ),
              isCorner: true,
          };
}

/** Put the bar there. In the corner of a tall block it goes along with the window, and "isStill" says that the window moves. */
export function putBar(
    bar: HTMLElement,
    spot: ReturnType<typeof placeBar> | null,
    isStill: boolean,
) {
    const stays = isStill && spot?.isCorner && bar.hasAttribute('data-corner');
    appearAt(bar, spot !== null, stays ? 0 : time.slow);

    if (spot) {
        bar.toggleAttribute('data-corner', spot.isCorner);
        bar.style.translate = `${Math.round(spot.left)}px ${Math.round(spot.top)}px`;
    }
}

const barButton =
    'grid size-7 place-items-center rounded-sm outline-none transition-[background-color,scale] duration-140 ease-[ease] hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset aria-disabled:opacity-35 lively:active:not-aria-disabled:scale-97 pointer-coarse:size-10';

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
            aria-label={t(':title, selected', { title })}
            className={cn(
                placed,
                'flex h-8 items-center rounded-md bg-popover px-0.5 text-popover-foreground shadow-floating outline outline-border data-shown:pointer-events-auto pointer-coarse:h-11',
            )}
        >
            {/* Not a button: the keyboard moves a block with the arrows beside it. */}
            <div
                onPointerDown={onGrab}
                title={t('Drag to move')}
                className="mr-0.5 flex h-7 max-w-48 cursor-grab touch-none items-center gap-1 rounded-sm bg-primary pr-2 pl-1 text-xs/5 font-medium text-primary-foreground transition-colors duration-140 ease-[ease] select-none hover:bg-primary-hover pointer-coarse:h-10"
            >
                <GripVertical aria-hidden="true" className="size-4 shrink-0" />
                <span className="truncate">{title}</span>
            </div>
            {[
                // The panel is over the page there, and stays closed until it is asked for.
                {
                    label: t('Edit'),
                    icon: Pencil,
                    act: onEdit,
                    className: 'lg:hidden',
                },
                { label: t('Move up'), icon: ArrowUp, act: onUp },
                { label: t('Move down'), icon: ArrowDown, act: onDown },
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
                aria-label={t('More')}
                title={t('More')}
                aria-haspopup="menu"
                onClick={(event) => onMore(event.currentTarget)}
                className={barButton}
            >
                <Ellipsis aria-hidden="true" className="size-4" />
            </button>
        </div>
    );
}
