import { flushSync } from 'react-dom';
import { typeOf } from '@/components/blocks/tree';
import type { BlockInstance, BlockType } from '@/components/blocks/tree';
import { moveTo } from '@/components/builder/document';
import type { Spot } from '@/components/builder/document';
import { aimAt } from '@/components/builder/drag/aim';
import type { Aim, Dragged, Holder } from '@/components/builder/drag/aim';
import { chartOf } from '@/components/builder/drag/chart';
import { showNote } from '@/components/builder/drag/ghost';
import { aimInRows } from '@/components/builder/drag/rows';
import type { RowAim, RowBox } from '@/components/builder/drag/rows';
import { boxOf } from '@/components/builder/elements';
import type { Elements } from '@/components/builder/elements';
import { ease, flip, isCalm, play, time } from '@/components/builder/motion';
import { drawLine, drawTarget, hideAll } from '@/components/builder/overlay';
import { isSection } from '@/components/builder/sections';

/** What is dragged: a block of the page, held there or by its row in the navigator, or a new one from the library. */
export type DragSource =
    | { id: string; type: string; row?: HTMLElement }
    | { id?: undefined; type: string; tile: HTMLElement };

export type DragStage = {
    /** What scrolls. */
    scroller: HTMLElement;
    /** Everything on the page is placed from its corner. */
    stage: HTMLElement;
    /** The page itself, at its scale. */
    page: HTMLElement;
    /** The lines and frames over it. */
    overlay: HTMLElement;
    /** The copy that follows the pointer. */
    ghost: HTMLElement;
    /** The rows of the navigator, while it is open. */
    tree: HTMLElement | null;
    elements: Elements;
};

/** Pixels before a press is a drag, and before the block leaves its place. */
const START = 5;
const LIFT = 12;
/** Near the top or the bottom the page scrolls, at most this fast in pixels for each second. */
const NEAR = 64;
const PACE = 1100;
/** How far the neighbours of the gap move apart. */
const PART = 7;
const PART_ROWS = 5;

/** What scrolls when the pointer is near its top or its bottom. */
type Area = {
    element: HTMLElement;
    left: number;
    right: number;
    top: number;
    bottom: number;
    most: number;
    /** Where it is scrolled to: it follows the numbers, and not the other way round. */
    scroll: number;
};

const areaOf = (element: HTMLElement): Area => {
    const { left, right, top, bottom } = element.getBoundingClientRect();

    return {
        element,
        left,
        right,
        top,
        bottom,
        most: element.scrollHeight - element.clientHeight,
        scroll: element.scrollTop,
    };
};

/**
 * Follow a press until it is let go. The page is measured once, when the drag begins. After that a move of the pointer only
 * stores two numbers, and one loop writes transforms: nothing in it reads the layout.
 */
export function beginDrag(
    press: PointerEvent,
    source: DragSource,
    {
        stage: { scroller, stage, page, overlay, ghost, tree, elements },
        read,
        catalogue,
        onStart,
        onDrop,
        onEnd,
    }: {
        stage: DragStage;
        /** The page as it is now: a text that is being written ends when the drag begins, and that can change it. */
        read: () => BlockInstance[];
        catalogue: BlockType[];
        onStart: () => void;
        /** Put it there, and say which block it is. The one who dropped it in the navigator may not see it on the page. */
        onDrop: (spot: Spot, isInTree: boolean) => string;
        onEnd: () => void;
    },
) {
    const type = typeOf(catalogue, source.type);
    const dragged: Dragged = {
        type: source.type,
        title: type?.title ?? source.type,
        isSection: isSection(source.type, catalogue),
    };
    const from = { x: press.clientX, y: press.clientY };
    const pointer = { ...from };
    const calm = isCalm();
    const stopping = new AbortController();
    const { signal } = stopping;

    let state: 'pressed' | 'held' | 'lifted' = 'pressed';
    let blocks: BlockInstance[] = [];
    let chart: Holder | null = null;
    let origin = { left: 0, top: 0 };
    let scrolled = 0;
    let onPage: Area | null = null;
    let inTree: Area | null = null;
    let rolling: Area | null = null;
    let rows: RowBox[] = [];
    let rowElements: HTMLElement[] = [];
    let pace = 0;
    let request = 0;
    let last = 0;
    let aim: Aim | RowAim | null = null;
    let isInTree = false;
    let shown = '';
    let parted: HTMLElement[] = [];
    let home = { left: 0, top: 0, width: 0, height: 0 };
    let copy = { x: 0, y: 0, tilt: 0, scale: 1, gripX: 0, gripY: 0 };

    const hidden = () =>
        source.id === undefined ? [] : elements.of(source.id);
    const originals = () =>
        source.id === undefined
            ? [source.tile]
            : source.row
              ? [source.row]
              : elements.of(source.id);
    const rowOf = (id: string | undefined) =>
        [...(tree?.querySelectorAll<HTMLElement>('[data-row]') ?? [])].find(
            (row) => row.dataset.row === id,
        );

    const hold = () => {
        const box = boxOf(originals());

        if (!box) {
            stop();

            return;
        }

        state = 'held';
        home = box;
        onStart();
        hideAll(overlay);

        const scale =
            source.id === undefined
                ? 1.04
                : Math.min(
                      1,
                      280 / box.width,
                      Math.sqrt(40_000 / (box.width * box.height)),
                  );
        // The point under the pointer stays under it.
        copy = {
            x: box.left,
            y: box.top,
            tilt: 0,
            scale,
            gripX: (from.x - box.left) * scale,
            gripY: (from.y - box.top) * scale,
        };
        fillGhost(
            ghost,
            originals(),
            box,
            source.id === undefined || source.row ? null : page,
        );
        showNote(ghost, dragged, 'It stays here', false);
        document.documentElement.style.cursor = 'grabbing';
        document.body.style.userSelect = 'none';

        rowOf(source.id)?.setAttribute('data-held', '');

        if (source.id === undefined) {
            source.tile.style.opacity = '0.4';
            measure();
        }

        last = performance.now();
        request = requestAnimationFrame(draw);
    };

    const measure = () => {
        blocks = read();
        const corner = stage.getBoundingClientRect();
        origin = { left: corner.left, top: corner.top };
        onPage = areaOf(scroller);
        scrolled = onPage.scroll;
        chart = chartOf(blocks, catalogue, elements, page, origin);

        if (tree) {
            inTree = areaOf(tree);
            rowElements = [...tree.querySelectorAll<HTMLElement>('[data-row]')];
            rows = rowElements.map((row) => ({
                id: row.dataset.row!,
                depth: Number(row.dataset.depth),
                top: row.offsetTop,
                height: row.offsetHeight,
                isOpen: row.ariaExpanded === 'true',
            }));
        }

        state = 'lifted';
    };

    /** The block leaves the page, which closes around the place it had. */
    const lift = () =>
        flip(elements, () => {
            hidden().forEach((element) => {
                element.style.display = 'none';
            });
            measure();
        });

    const draw = (now: number) => {
        const passed = Math.min(64, now - last);
        last = now;
        request = requestAnimationFrame(draw);

        if (
            state === 'held' &&
            Math.hypot(pointer.x - from.x, pointer.y - from.y) > LIFT
        ) {
            lift();
        }

        if (chart && onPage) {
            const isOver =
                inTree !== null &&
                pointer.x >= inTree.left &&
                pointer.x <= inTree.right;
            roll(isOver ? inTree! : onPage, passed);

            if (isOver) {
                showInTree(
                    aimInRows(
                        rows,
                        pointer.y - inTree!.top + inTree!.scroll,
                        { ...dragged, id: source.id },
                        blocks,
                        catalogue,
                    ),
                );
            } else {
                show(
                    pointer.y < onPage.top || pointer.y > onPage.bottom
                        ? { refusal: 'Drop it on the page' }
                        : aimAt(
                              chart,
                              {
                                  x: pointer.x - origin.left,
                                  y:
                                      pointer.y -
                                      origin.top +
                                      onPage.scroll -
                                      scrolled,
                              },
                              dragged,
                          ),
                );
            }
        }

        const near = calm ? 1 : 1 - Math.exp(-passed / 14);
        const x = pointer.x - copy.gripX;
        const step = (x - copy.x) * near;
        copy.x += step;
        copy.y += (pointer.y - copy.gripY - copy.y) * near;

        if (!calm) {
            const lean = Math.max(-4, Math.min(4, (step / passed) * 3));
            copy.tilt += (lean - copy.tilt) * (1 - Math.exp(-passed / 90));
        }

        writeGhost(ghost, copy, pointer);
    };

    /** Scroll what is under the pointer, when that is near an end of it. */
    const roll = (area: Area, passed: number) => {
        if (area !== rolling) {
            rolling = area;
            pace = 0;
        }

        const wanted =
            pointer.y < area.top + NEAR
                ? (pointer.y - area.top - NEAR) / NEAR
                : pointer.y > area.bottom - NEAR
                  ? (pointer.y - area.bottom + NEAR) / NEAR
                  : 0;
        pace +=
            (Math.max(-1, Math.min(1, wanted)) * PACE - pace) *
            (1 - Math.exp(-passed / 120));

        if (Math.abs(pace) > 5) {
            const next = Math.max(
                0,
                Math.min(area.most, area.scroll + (pace * passed) / 1000),
            );

            if (next !== area.scroll) {
                area.scroll = next;
                area.element.scrollTop = next;
            }
        }
    };

    const staysAt = (spot: Spot) =>
        source.id !== undefined &&
        moveTo(blocks, source.id, spot, catalogue) === blocks;

    /** The same in the navigator: a line between two rows, or a row that takes the block. */
    const showInTree = (next: RowAim) => {
        const { mark } = next;
        const key = `row ${mark?.at} ${mark?.side} ${'refusal' in next ? next.refusal : next.where}`;

        if (key === shown) {
            return;
        }

        shown = key;
        aim = next;
        isInTree = true;
        unpart();
        drawLine(overlay, null);
        drawTarget(overlay, null, '', false);
        drawRows(mark);
        showNote(
            ghost,
            dragged,
            'refusal' in next
                ? next.refusal
                : staysAt(next.spot)
                  ? 'It stays here'
                  : next.where,
            'refusal' in next,
        );
    };

    const drawRows = (mark: RowAim['mark']) => {
        const line = tree?.querySelector<HTMLElement>('[data-part=tree-line]');
        rowElements.forEach((row, index) =>
            row.toggleAttribute(
                'data-target',
                mark?.side === 'in' && mark.at === index,
            ),
        );

        if (!line) {
            return;
        }

        if (!mark || mark.side === 'in') {
            line.hidden = true;

            return;
        }

        const { at, side } = mark;
        const { top, height, depth } = rows[at];
        const left = 8 + depth * 14;
        line.hidden = false;
        line.style.translate = `${left}px ${top + (side === 'after' ? height : 0) - 1.5}px`;
        line.style.width = `calc(100% - ${left + 8}px)`;

        if (!calm) {
            const gap = side === 'after' ? at + 1 : at;

            for (const [index, by] of [
                [gap - 1, -PART_ROWS],
                [gap, PART_ROWS],
            ]) {
                if (rowElements[index]) {
                    rowElements[index].style.translate = `0px ${by}px`;
                    parted.push(rowElements[index]);
                }
            }
        }
    };

    /** Draw where it would go, when that is another place than before. */
    const show = (next: Aim) => {
        const key =
            'refusal' in next
                ? `${next.refusal}${next.box?.top}`
                : `${next.spot.parentId}/${next.at}/${next.line?.top}`;

        if (key === shown) {
            return;
        }

        shown = key;
        aim = next;
        unpart();

        if (isInTree) {
            isInTree = false;
            drawRows(null);
        }

        if ('refusal' in next) {
            drawLine(overlay, null);
            drawTarget(overlay, next.box ?? null, '', true);
            showNote(ghost, dragged, next.refusal, true);

            return;
        }

        drawLine(overlay, next.line);
        drawTarget(
            overlay,
            next.holder.id === undefined ? null : next.holder.box,
            next.holder.title,
            false,
        );
        showNote(
            ghost,
            dragged,
            staysAt(next.spot) ? 'It stays here' : next.where,
            false,
        );

        if (!calm && next.holder.id !== undefined) {
            partAt(next);
        }
    };

    const partAt = ({ holder, at, line }: Extract<Aim, { spot: Spot }>) => {
        const siblings =
            findChildren(blocks, holder.id!)?.map(({ id }) => id) ?? [];

        for (const [step, index] of [at - 1, at - 2, at - 3].entries()) {
            push(siblings, holder, index, -PART / 2 ** step, line);
        }

        for (const [step, index] of [at, at + 1, at + 2].entries()) {
            push(siblings, holder, index, PART / 2 ** step, line);
        }
    };

    const push = (
        siblings: string[],
        { items, isRow }: Holder,
        index: number,
        by: number,
        line: { top: number; height: number } | null,
    ) => {
        const item = items[index];

        // Only those beside it: another row stays.
        if (
            !item ||
            !line ||
            (isRow &&
                (item.box.top > line.top + line.height ||
                    item.box.top + item.box.height < line.top))
        ) {
            return;
        }

        for (const element of elements.of(siblings[item.index])) {
            element.style.transition = `translate ${time.fast}ms ${ease.out}`;
            element.style.translate = isRow ? `${by}px 0px` : `0px ${by}px`;
            parted.push(element);
        }
    };

    const unpart = () => {
        parted.forEach((element) => {
            element.style.translate = '';
        });
        parted = [];
    };

    const restore = () => {
        hidden().forEach((element) => {
            element.style.display = '';
        });

        for (const id of elements.ids()) {
            for (const element of elements.of(id)) {
                element.style.transition = '';
                element.style.translate = '';
            }
        }
    };

    const stop = () => {
        stopping.abort();
        cancelAnimationFrame(request);

        if (state === 'pressed') {
            return;
        }

        document.documentElement.style.cursor = '';
        document.body.style.userSelect = '';

        if (source.id === undefined) {
            source.tile.style.opacity = '';
        }

        rowOf(source.id)?.removeAttribute('data-held');
        unpart();
        drawRows(null);
        hideAll(overlay);
        // The click that follows the drag is none.
        const swallow = (event: Event) => {
            event.preventDefault();
            event.stopPropagation();
        };
        window.addEventListener('click', swallow, {
            capture: true,
            once: true,
        });
        setTimeout(
            () => window.removeEventListener('click', swallow, true),
            50,
        );
    };

    const cancel = () => {
        const wasHeld = state !== 'pressed';
        stop();

        if (wasHeld) {
            flip(elements, () => {
                restore();
                flushSync(onEnd);
            });
            land(ghost, copy, home, originals());
        }
    };

    const drop = () => {
        if (state !== 'lifted' || !aim || 'refusal' in aim) {
            cancel();

            return;
        }

        const { spot } = aim;
        stop();
        let id = '';
        flip(elements, () => {
            restore();
            // Drawn now, so that the copy knows where to fly.
            flushSync(() => {
                id = onDrop(spot, isInTree);
                onEnd();
            });
        });

        const row = isInTree ? rowOf(id) : undefined;
        const target = row ? [row] : elements.of(id);
        land(ghost, copy, boxOf(target) ?? home, target);
    };

    window.addEventListener(
        'pointermove',
        (event) => {
            if (event.pointerId !== press.pointerId) {
                return;
            }

            pointer.x = event.clientX;
            pointer.y = event.clientY;

            if (
                state === 'pressed' &&
                Math.hypot(pointer.x - from.x, pointer.y - from.y) > START
            ) {
                hold();
            }
        },
        { signal, passive: true },
    );
    window.addEventListener(
        'pointerup',
        (event) => event.pointerId === press.pointerId && drop(),
        { signal },
    );
    window.addEventListener('pointercancel', cancel, { signal });
    window.addEventListener('blur', cancel, { signal });
    window.addEventListener(
        'keydown',
        (event) => {
            if (event.key === 'Escape' && state !== 'pressed') {
                event.preventDefault();
                event.stopPropagation();
                cancel();
            }
        },
        { signal, capture: true },
    );
    // The wheel scrolls too. The event comes when the layout is clean, so this reads without a new one.
    scroller.addEventListener(
        'scroll',
        () => {
            if (onPage && Math.abs(pace) <= 5) {
                onPage.scroll = scroller.scrollTop;
            }
        },
        { signal, passive: true },
    );
    tree?.addEventListener(
        'scroll',
        () => {
            if (inTree && Math.abs(pace) <= 5) {
                inTree.scroll = tree.scrollTop;
            }
        },
        { signal, passive: true },
    );
}

function findChildren(
    blocks: BlockInstance[],
    id: string,
): BlockInstance[] | undefined {
    for (const block of blocks) {
        const found =
            block.id === id ? block.children : findChildren(block.children, id);

        if (found) {
            return found;
        }
    }

    return undefined;
}

type Copy = {
    x: number;
    y: number;
    tilt: number;
    scale: number;
    gripX: number;
    gripY: number;
};

/** Put a picture of the block in the copy that follows the pointer. */
function fillGhost(
    ghost: HTMLElement,
    originals: HTMLElement[],
    box: { width: number; height: number },
    page: HTMLElement | null,
) {
    const holder = ghost.querySelector<HTMLElement>('[data-part=copy]')!;
    holder.getAnimations?.().forEach((animation) => animation.cancel());

    const copies = originals.map((element) => {
        const clone = element.cloneNode(true) as HTMLElement;

        for (const inner of [clone, ...clone.querySelectorAll('[id]')]) {
            inner.removeAttribute('id');
        }

        clone.style.margin = '0';
        clone.style.opacity = '';

        return clone;
    });
    let inside: HTMLElement[] = copies;

    if (page) {
        // The colours and the size of the site.
        const site = document.createElement('div');
        const width = originals[0].offsetWidth || box.width;
        site.className = '@container font-sans text-foreground origin-top-left';
        site.style.cssText = page.style.cssText;
        site.style.width = `${width}px`;
        site.style.transform = `scale(${box.width / width})`;
        site.style.color = getComputedStyle(originals[0]).color;
        site.append(...copies);
        inside = [site];
    }

    holder.replaceChildren(...inside);
    holder.style.width = `${box.width}px`;
    holder.style.height = `${box.height}px`;
    ghost.hidden = false;
}

function writeGhost(
    ghost: HTMLElement,
    copy: Copy,
    at: { x: number; y: number },
) {
    const [holder, note] = ghost.children as unknown as HTMLElement[];
    holder.style.transform = `translate(${copy.x}px, ${copy.y}px) rotate(${copy.tilt}deg) scale(${copy.scale})`;
    const left = Math.min(at.x + 16, innerWidth - note.offsetWidth - 8);
    note.style.transform = `translate(${left}px, ${at.y + 20}px)`;
}

/** The copy flies to where the block is now, and the block appears under it. */
function land(
    ghost: HTMLElement,
    copy: Copy,
    box: { left: number; top: number; width: number },
    target: HTMLElement[],
) {
    const holder = ghost.querySelector<HTMLElement>('[data-part=copy]')!;
    const note = ghost.querySelector<HTMLElement>('[data-part=note]')!;
    const scale = box.width / (parseFloat(holder.style.width) || box.width);
    note.hidden = true;

    const flight = play(
        holder,
        [
            { opacity: 1, transform: holder.style.transform },
            {
                opacity: 0,
                transform: isCalm()
                    ? holder.style.transform
                    : `translate(${box.left}px, ${box.top}px) scale(${scale})`,
            },
        ],
        { duration: time.slow, easing: ease.out },
    );
    target.forEach((element) =>
        play(element, [{ opacity: 0 }, { opacity: 1 }], {
            duration: time.slow,
            easing: ease.out,
        }),
    );

    const clear = () => {
        ghost.hidden = true;
        holder.replaceChildren();
    };

    if (flight) {
        // Not when it is cancelled: a new drag has the copy then.
        flight.onfinish = clear;
    } else {
        clear();
    }
}
