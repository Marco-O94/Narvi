import { flushSync } from 'react-dom';
import { accepts, locate, trail, typeOf } from '@/components/blocks/tree';
import type { BlockInstance, BlockType } from '@/components/blocks/tree';
import { moveTo } from '@/components/builder/document';
import type { Spot } from '@/components/builder/document';
import { aimAt } from '@/components/builder/drag/aim';
import type { Aim, Dragged, Holder } from '@/components/builder/drag/aim';
import { chartOf } from '@/components/builder/drag/chart';
import { ghostPart, showNote } from '@/components/builder/drag/ghost';
import { aimInRows } from '@/components/builder/drag/rows';
import type { RowAim, RowBox } from '@/components/builder/drag/rows';
import { boxOf, isRowOf } from '@/components/builder/elements';
import type { Box } from '@/components/builder/elements';
import { backgroundOf, copyOf, glide, paint } from '@/components/builder/glide';
import type { Flight, Scene } from '@/components/builder/glide';
import {
    ease,
    isCalm,
    isMoving,
    play,
    run,
    time,
} from '@/components/builder/motion';
import {
    drawLine,
    drawPlaces,
    hideAll,
    put,
} from '@/components/builder/overlay';
import type { Place } from '@/components/builder/overlay';
import { onRoot, UNDER } from '@/components/builder/root';
import type { Root } from '@/components/builder/root';
import { isSection } from '@/components/builder/sections';
import { msg, t } from '@/lib/t';

/** What is dragged: a block of the page, held there or by its row in the navigator, or a new one from the library. */
export type DragSource =
    | { id: string; type: string; row?: HTMLElement }
    | { id?: undefined; type: string; tile: HTMLElement };

export type DragStage = Scene & {
    overlay: HTMLElement;
    /** The copy that follows the pointer. */
    ghost: HTMLElement;
};

/** Pixels before a press is a drag. */
const START = 5;
/** Before the block leaves its place, in pixels or in milliseconds. So near to where it was taken it goes back. */
const LIFT = 12;
const WAIT = 150;
/** Near the top or the bottom the page scrolls, at most this fast in pixels for each millisecond. */
const NEAR = 64;
const PACE = 1.4;
/** How far the neighbours of the gap move apart, in pixels of the screen. */
const PART = 7;
const PART_ROWS = 5;

const home = { stays: msg('It stays here') };

type Target = Aim | RowAim | typeof home | { stays: string };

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

const isInside = (
    area: Pick<Area, 'left' | 'right' | 'top' | 'bottom'> | null | undefined,
    { x, y }: { x: number; y: number },
) =>
    Boolean(area) &&
    x >= area!.left &&
    x <= area!.right &&
    y >= area!.top &&
    y <= area!.bottom;

const isOn = (box: Box | undefined, at: { x: number; y: number }) =>
    box !== undefined &&
    isInside(
        { ...box, right: box.left + box.width, bottom: box.top + box.height },
        at,
    );

const clamp = (value: number, least: number, most: number) =>
    Math.max(least, Math.min(value, most));

/** How much of a distance is left behind after some milliseconds, for what follows with a delay. */
const soften = (passed: number, delay: number) => 1 - Math.exp(-passed / delay);

/**
 * Follow a press until it is let go. The page is measured when the drag begins and when the block leaves it. After that a move of
 * the pointer only stores two numbers, and one loop writes transforms: nothing in it reads the layout.
 */
export function beginDrag(
    press: PointerEvent,
    source: DragSource,
    {
        stage: scene,
        read,
        catalogue,
        root,
        onStart,
        onClick,
        onDrop,
        onRefused,
        onEnd,
    }: {
        stage: DragStage;
        /** The page as it is now: a text that is being written ends when the drag begins, and that can change it. */
        read: () => BlockInstance[];
        catalogue: BlockType[];
        root: Root;
        onStart: () => void;
        /** It was a click after all, and the browser sends none. */
        onClick: () => void;
        /** Put it there, and say which block it is. The one who dropped it in the navigator may not see it on the page. */
        onDrop: (spot: Spot, isInTree: boolean) => string;
        /** It was let go over a block that does not take it. */
        onRefused: (why: string) => void;
        onEnd: () => void;
    },
) {
    const { scroller, stage, page, overlay, ghost, tree, elements } = scene;
    const type = typeOf(catalogue, source.type);
    const dragged: Dragged = {
        type: source.type,
        title: type?.title ?? source.type,
        isSection: isSection(source.type, catalogue),
        root,
    };
    const outside = { refusal: t('Drop it :where', { where: onRoot(root) }) };
    const from = { x: press.clientX, y: press.clientY };
    const pointer = { ...from };
    const calm = isCalm();
    const stopping = new AbortController();
    const { signal } = stopping;

    let state: 'pressed' | 'held' | 'lifted' = 'pressed';
    let blocks: BlockInstance[] = [];
    let chart: Holder | null = null;
    /** What holds blocks, by its id. */
    let holders = new Map<string, Holder>();
    let origin = { left: 0, top: 0 };
    let scale = 1;
    let scrolled = 0;
    let onPage: Area | null = null;
    let inTree: Area | null = null;
    /** The navigator with its title. */
    let beside: Area | null = null;
    let rolling: Area | null = null;
    let rows: RowBox[] = [];
    let rowElements: HTMLElement[] = [];
    let pace = 0;
    /** Where the block or the tile was in the window when it was taken. */
    let taken: Box | undefined;
    /** Whether the pointer was ever outside that. A tile that it never left was clicked by a hand that shook, however slow. */
    let hasLeft = false;
    let request = 0;
    let started = 0;
    let last = 0;
    let aim: Target | null = null;
    let isInTree = false;
    let shown = '';
    let parted = new Map<HTMLElement, string>();
    /** The block under it, which stays where it is when the block leaves. */
    let next: [HTMLElement | null | undefined, HTMLElement | undefined] = [
        null,
        undefined,
    ];
    /** Where the block was. Over that place it stays, until the pointer has left it. */
    let old: { box: Box | undefined; isEntered: boolean } = {
        box: undefined,
        isEntered: false,
    };
    let copy: Copy = {
        x: 0,
        y: 0,
        tilt: 0,
        scale: 1,
        goal: 1,
        width: 0,
        height: 0,
        gripX: 0,
        gripY: 0,
        offX: 0,
        offY: 0,
        note: null,
    };
    let note: { width: number; height: number } | null = null;

    const blockElements = () =>
        source.id === undefined ? [] : elements.of(source.id);
    const originals = () =>
        source.id === undefined
            ? [source.tile]
            : source.row
              ? [source.row]
              : elements.of(source.id);
    const allRows = () => [
        ...(tree?.querySelectorAll<HTMLElement>('[data-row]') ?? []),
    ];
    const rowOf = (id: string | undefined) =>
        allRows().find((row) => row.dataset.row === id);
    /** The row of the block, and those of what is in it. */
    const ownRows = () => {
        const all = allRows();
        const at = all.findIndex((row) => row.dataset.row === source.id);

        if (at === -1) {
            return [];
        }

        const depth = Number(all[at].dataset.depth);
        const end = all.findIndex(
            (row, index) => index > at && Number(row.dataset.depth) <= depth,
        );

        return all.slice(at, end === -1 ? undefined : end);
    };

    const hold = () => {
        const seen = boxOf(originals());

        if (!seen) {
            stop();

            return;
        }

        state = 'held';
        taken = seen;

        // The page is measured at rest, and what is on its way goes on.
        if (isMoving()) {
            glide(scene, () => take(seen));
        } else {
            take(seen);
        }

        started = performance.now();
        last = started;
        request = requestAnimationFrame(draw);
    };

    const take = (seen: Box) => {
        onStart();
        hideAll(overlay);
        const { left, top, width, height } = boxOf(originals()) ?? seen;
        // The handle is beside its block: the nearest point of the block then comes under the pointer.
        const gripX = clamp(from.x - left, 0, width);
        const gripY = clamp(from.y - top, 0, height);
        copy = {
            ...copy,
            ...from,
            width,
            height,
            gripX,
            gripY,
            offX: seen.left + gripX - from.x,
            offY: seen.top + gripY - from.y,
            goal:
                source.id === undefined
                    ? 1.04
                    : source.row
                      ? 1
                      : Math.min(
                            1,
                            280 / width,
                            Math.sqrt(40_000 / (width * height)),
                        ),
        };
        fillGhost(ghost, originals(), copy, source, page);

        if (source.id === undefined) {
            source.tile.dataset.held = '';
            measure();
        } else {
            showNote(ghost, t(home.stays), false);
            rowOf(source.id)?.setAttribute('data-held', '');
            blockElements().forEach((element) => {
                element.style.transition = `opacity ${time.base}ms`;
                element.style.opacity = '0.3';
            });
        }
    };

    const measure = () => {
        blocks = read();
        const corner = stage.getBoundingClientRect();
        origin = { left: corner.left, top: corner.top };
        scale = corner.width / (page.offsetWidth || corner.width) || 1;
        onPage = areaOf(scroller);
        scrolled = onPage.scroll;
        chart = chartOf(blocks, catalogue, elements, page, origin);
        holders = new Map(holdersIn(chart).map((held) => [held.id!, held]));

        if (tree) {
            inTree = areaOf(tree);
            beside = areaOf(tree.closest('section') ?? tree);
            rowElements = allRows().filter((row) => row.offsetHeight > 0);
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

    /**
     * The block leaves the page with the copy, and its place closes. What the pointer goes to stays where it is: on the way down the
     * part above comes down, and on the way up the part below comes up.
     */
    const lift = () => {
        const id = source.id!;
        const under =
            pointer.y < from.y ? undefined : blockUnder(read(), id, elements);

        if (pointer.y >= from.y) {
            next = [
                under === undefined
                    ? page.querySelector<HTMLElement>(UNDER)
                    : elements.of(under)[0],
                rowOf(under),
            ];
        }

        old = {
            box: 'row' in source ? undefined : boxOf(blockElements()),
            isEntered: false,
        };
        glide(scene, () => {
            holdStill(() => {
                for (const element of [...blockElements(), ...ownRows()]) {
                    element.style.display = 'none';
                }
            }, true);
            measure();
        });
    };

    /** Do what changes the height of the page and of the tree, and keep what is next where it is. */
    const holdStill = (change: () => void, canPush = false) => {
        const areas = (
            [
                [scroller, next[0], stage, 'top'],
                [tree, next[1], tree, 'paddingTop'],
            ] as const
        ).flatMap(([area, element, pushed, side]) =>
            area && element && pushed
                ? [
                      {
                          area,
                          pushed,
                          side,
                          element,
                          was: element.getBoundingClientRect().top,
                      },
                  ]
                : [],
        );
        change();

        for (const { area, pushed, side, element, was } of areas) {
            const off = () => element.getBoundingClientRect().top - was;
            area.scrollTop += off();

            // It cannot scroll so far.
            if (canPush && off() < -0.5) {
                pushed.style[side] =
                    side === 'top'
                        ? `${-off()}px`
                        : `calc(0.5rem + ${-off()}px)`;
            }
        }
    };

    /** The page stays as far as it can. */
    const letGo = () => {
        scroller.scrollTop -= parseFloat(stage.style.top) || 0;
        stage.style.top = '';

        if (tree) {
            tree.scrollTop -=
                parseFloat(
                    /([\d.]+)px/.exec(tree.style.paddingTop)?.[1] ?? '',
                ) || 0;
            tree.style.paddingTop = '';
        }
    };

    const draw = (now: number) => {
        const passed = clamp(now - last, 1, 50);
        last = now;
        request = requestAnimationFrame(draw);

        if (
            state === 'held' &&
            (Math.hypot(pointer.x - from.x, pointer.y - from.y) > LIFT ||
                now - started > WAIT)
        ) {
            lift();
        }

        if (chart) {
            roll(passed);
            show(find());
        }

        follow(now, passed);
    };

    /** The copy closes most of the distance in two frames: enough to take the steps out of the pointer, too little to feel late. */
    const follow = (now: number, passed: number) => {
        const near = calm ? 1 : soften(passed, 14);
        const step = (pointer.x - copy.x) * near;
        copy.x += step;
        copy.y += (pointer.y - copy.y) * near;

        if (!calm) {
            const lean = clamp((step / passed) * 3, -4, 4);
            copy.tilt += (lean - copy.tilt) * soften(passed, 90);
        }

        const up = calm
            ? 1
            : 1 - (1 - clamp((now - started) / time.slow, 0, 1)) ** 3;
        copy.scale = 1 + (copy.goal - 1) * up;
        ghostPart(ghost, 'copy').style.transform =
            `translate(${copy.x - copy.gripX + copy.offX * (1 - up)}px, ${copy.y - copy.gripY + copy.offY * (1 - up)}px) rotate(${copy.tilt.toFixed(3)}deg) scale(${copy.scale})`;

        const words = ghostPart(ghost, 'note');
        // Only when it says something else.
        note ??= { width: words.offsetWidth, height: words.offsetHeight };
        ghost.dataset.up = '';

        // The words are under the copy, and beside the navigator when it is over that.
        const { width, height } = note;
        const left = copy.x - copy.gripX * copy.goal;
        const edge = Math.min(beside?.left ?? 0, left);
        const isBeside = isInside(beside, pointer) && edge > width + 20;
        const wanted = {
            x: isBeside
                ? edge - width - 12
                : clamp(left, 8, innerWidth - width - 8),
            y: clamp(
                isBeside
                    ? copy.y - height / 2
                    : copy.y + (copy.height - copy.gripY) * copy.goal + 10,
                8,
                innerHeight - height - 8,
            ),
        };
        copy.note ??= wanted;
        const soft = calm ? 1 : soften(passed, 45);
        copy.note = {
            x: copy.note.x + (wanted.x - copy.note.x) * soft,
            y: copy.note.y + (wanted.y - copy.note.y) * soft,
        };
        words.style.transform = `translate(${copy.note.x}px, ${copy.note.y}px)`;
    };

    /** Scroll what is under the pointer, when that is near an end of it: faster nearer to the edge, and slower before the end. */
    const roll = (passed: number) => {
        const area = [inTree, onPage].find((area) =>
            isInside(
                area && {
                    ...area,
                    top: area.top - 20,
                    bottom: area.bottom + 20,
                },
                pointer,
            ),
        );
        const depth = !area
            ? 0
            : pointer.y < area.top + NEAR
              ? Math.max(-1, (pointer.y - area.top - NEAR) / NEAR)
              : pointer.y > area.bottom - NEAR
                ? Math.min(1, (pointer.y - area.bottom + NEAR) / NEAR)
                : 0;

        if (area && depth !== 0 && area !== rolling) {
            rolling = area;
            pace = 0;
        }

        const left = !area
            ? 0
            : depth > 0
              ? area.most - area.scroll
              : area.scroll;
        const wanted =
            Math.sign(depth) *
            Math.min(PACE * depth * depth, Math.max(0, left) / 180);
        pace += (wanted - pace) * soften(passed, 110);

        if (rolling && Math.abs(pace) >= 0.01) {
            const to = clamp(rolling.scroll + pace * passed, 0, rolling.most);

            if (to !== rolling.scroll) {
                rolling.scroll = to;
                rolling.element.scrollTop = to;
            }
        }
    };

    /** Whether the pointer is back where it took the block, or has not left its old place yet. */
    const isHome = () => {
        if (source.id === undefined) {
            return false;
        }

        const isOver = isOn(old.box, pointer);

        if (isOver) {
            old.isEntered = true;
        } else if (old.isEntered) {
            old.box = undefined;
        }

        return (
            isOver || Math.hypot(pointer.x - from.x, pointer.y - from.y) < LIFT
        );
    };

    const find = (): Target => {
        isInTree = isInside(beside, pointer);

        if (isInTree) {
            if (isHome()) {
                return home;
            }

            const next = aimInRows(
                rows,
                pointer.y - inTree!.top + inTree!.scroll,
                { ...dragged, id: source.id },
                blocks,
                catalogue,
            );

            return 'spot' in next && staysAt(next.spot) ? home : next;
        }

        if (!isInside(onPage, pointer)) {
            return outside;
        }

        if (isHome()) {
            return type?.children.length
                ? { stays: msg('A block cannot go inside itself') }
                : home;
        }

        const { box } = chart!;
        const next = aimAt(
            chart!,
            {
                // Beside the page it is the nearest place on it.
                x: clamp(
                    pointer.x - origin.left,
                    box.left,
                    box.left + box.width,
                ),
                y: clamp(
                    pointer.y - origin.top + onPage!.scroll - scrolled,
                    box.top,
                    box.top + box.height,
                ),
            },
            dragged,
        );

        return 'spot' in next && staysAt(next.spot) ? home : next;
    };

    const staysAt = (spot: Spot) =>
        source.id !== undefined &&
        moveTo(blocks, source.id, spot, catalogue, root) === blocks;

    /** Draw where it would go, when that is another place than before. */
    const show = (next: Target) => {
        aim = next;
        const mark = 'mark' in next ? next.mark : null;
        const spot = 'spot' in next ? next.spot : null;
        const says =
            'stays' in next
                ? t(next.stays)
                : 'refusal' in next
                  ? next.refusal
                  : next.where;
        const line = 'line' in next ? next.line : null;
        const refused =
            'refusal' in next
                ? 'mark' in next
                    ? next.holder
                    : next.id
                : undefined;
        const key = [
            says,
            spot?.parentId,
            spot?.index,
            line?.left,
            line?.top,
            refused,
            mark?.at,
            mark?.side,
        ].join('/');

        if (key === shown) {
            return;
        }

        shown = key;
        note = null;
        showNote(ghost, says, refused !== undefined);
        drawPlaces(overlay, placesAt(spot, refused));
        drawLine(overlay, line, spot?.parentId);
        drawRows(mark);

        // Over a block that refuses, the others wait. Elsewhere they go home.
        if (!calm && refused === undefined) {
            part(
                line && 'at' in next
                    ? neighboursOf(next as Extract<Aim, { spot: Spot }>)
                    : new Map(),
            );
        }
    };

    /** What is around the place, and what one can go into from there. All the containers of the page at once are only noise. */
    const placesAt = (
        spot: Spot | null,
        refused: string | undefined,
    ): Place[] => {
        const placeOf = (
            id: string | undefined,
            kind: Place['kind'],
        ): Place[] => {
            const holder = id === undefined ? undefined : holders.get(id);
            const box = holder?.box ?? boxes(chart!).get(id ?? '');

            return id !== undefined && box
                ? [
                      {
                          id,
                          kind,
                          box,
                          title: holder?.title ?? '',
                          isEmpty: holder?.items.length === 0,
                      },
                  ]
                : [];
        };

        if (refused !== undefined) {
            return placeOf(refused, 'refused');
        }

        if (!spot) {
            return [];
        }

        const { parentId } = spot;
        const around =
            parentId === undefined ? [] : trail(blocks, parentId).slice(0, -1);
        const inside =
            parentId === undefined
                ? blocks
                : (locate(blocks, parentId)?.block.children ?? []);

        return [
            ...(dragged.isSection
                ? []
                : [
                      ...around,
                      ...inside.filter(
                          (block) =>
                              block.id !== source.id &&
                              holders.has(block.id) &&
                              accepts(
                                  typeOf(catalogue, block.type),
                                  dragged.type,
                              ),
                      ),
                  ].flatMap(({ id }) => placeOf(id, 'open'))),
            ...placeOf(parentId, 'target'),
        ];
    };

    /** The same in the navigator: a line between two rows, or a row that takes the block. */
    const drawRows = (mark: RowAim['mark']) => {
        const line = tree?.querySelector<HTMLElement>('[data-part=tree-line]');

        if (!line) {
            return;
        }

        rowElements.forEach((row, index) =>
            row.toggleAttribute(
                'data-target',
                mark?.side === 'in' && mark.at === index,
            ),
        );
        const isGap = mark !== null && mark.side !== 'in';
        const gap = !isGap ? 0 : mark.side === 'after' ? mark.at + 1 : mark.at;
        rowElements.forEach((row, index) => {
            const by = isGap && !calm ? shiftAt(index - gap, PART_ROWS) : 0;
            row.style.translate = by === 0 ? '' : `0px ${by}px`;
        });

        if (!isGap) {
            put(line, null);

            return;
        }

        const { top, height, depth } = rows[mark.at];
        const left = 16 + depth * 14;
        put(
            line,
            {
                left,
                top: top + (mark.side === 'after' ? height : 0) - 1.5,
                width: tree!.clientWidth - left - 12,
                height: 3,
            },
            time.base,
        );
    };

    /** The blocks beside the gap, and how far each goes. */
    const neighboursOf = ({
        holder,
        at,
        line,
    }: Extract<Aim, { spot: Spot }>) => {
        const moved = new Map<HTMLElement, string>();
        const siblings =
            holder.id === undefined
                ? blocks
                : (locate(blocks, holder.id)?.block.children ?? []);

        for (const [index, item] of holder.items.entries()) {
            const by = shiftAt(index - at, PART / scale);

            // Beside each other only those of the same row: another one stays.
            if (
                by === 0 ||
                (holder.isRow &&
                    (item.box.top > line!.top + line!.height ||
                        item.box.top + item.box.height < line!.top))
            ) {
                continue;
            }

            for (const element of elements.of(siblings[item.index].id)) {
                moved.set(
                    element,
                    holder.isRow ? `${by}px 0px` : `0px ${by}px`,
                );
            }
        }

        return moved;
    };

    const part = (moved: Map<HTMLElement, string>) => {
        for (const element of new Set([...parted.keys(), ...moved.keys()])) {
            element.style.transition = `translate ${time.slow}ms ${ease.out}`;
            element.style.translate = moved.get(element) ?? '';
        }

        parted = new Map([...parted, ...moved]);
    };

    /** The page as it was, with all of its blocks. */
    const restore = () => {
        for (const element of [...blockElements(), ...ownRows()]) {
            element.style.display = '';
        }

        for (const element of [...blockElements(), ...parted.keys()]) {
            element.style.transition = '';
            element.style.translate = '';
            element.style.opacity = '';
        }
    };

    let released = false;

    const stop = () => {
        stopping.abort();
        cancelAnimationFrame(request);

        if (state === 'pressed') {
            return;
        }

        for (const name of ['data-held', 'data-up', 'data-refused']) {
            ghost.removeAttribute(name);
        }

        originals().forEach((element) => element.removeAttribute('data-held'));
        rowOf(source.id)?.removeAttribute('data-held');
        drawRows(null);
        drawPlaces(overlay, []);
        drawLine(overlay, null);
        // The click that follows the drag is none.
        const swallow = (event: Event) => {
            event.preventDefault();
            event.stopPropagation();
        };
        window.addEventListener('click', swallow, {
            capture: true,
            once: true,
        });
        const forget = () =>
            setTimeout(
                () => window.removeEventListener('click', swallow, true),
                50,
            );

        // After Escape the button is still down: the click comes when it goes up, however late.
        if (released) {
            forget();
        } else {
            window.addEventListener('pointerup', forget, {
                capture: true,
                once: true,
            });
        }
    };

    /** How the copy becomes the block. "dim": how much of the block is seen when it starts. */
    const flightTo = (goal: Flight['goal'], dim: number): Flight => ({
        goal,
        land: (goal, box) =>
            land(ghost, copy, goal, box, {
                dim,
                isNew: source.id === undefined,
            }),
    });

    const cancel = () => {
        if (state === 'pressed') {
            stop();

            return;
        }

        const [first] = originals();
        const dim =
            state === 'lifted' || !first
                ? 0
                : Number(getComputedStyle(first).opacity);
        stop();
        glide(
            scene,
            () => {
                letGo();
                holdStill(restore);
                flushSync(onEnd);
            },
            { flight: flightTo(originals, dim) },
        );
    };

    const drop = () => {
        // A quick one: the last move may not have been drawn.
        if (state === 'lifted') {
            show(find());
        }

        if (state !== 'lifted' || !aim || !('spot' in aim)) {
            const why =
                aim && 'refusal' in aim && aim !== outside ? aim.refusal : null;
            cancel();

            if (why) {
                onRefused(why);
            }

            return;
        }

        const { spot } = aim;
        const inNavigator = isInTree;
        let id = '';
        stop();
        glide(
            scene,
            () => {
                letGo();
                restore();
                // Drawn now, so that the copy knows where to fly.
                flushSync(() => {
                    id = onDrop(spot, inNavigator);
                    onEnd();
                });
            },
            {
                flight: flightTo(() => {
                    const row = inNavigator ? rowOf(id) : undefined;

                    return row ? [row] : elements.of(id);
                }, 0),
            },
        );
    };

    window.addEventListener(
        'pointermove',
        (event) => {
            if (event.pointerId !== press.pointerId) {
                return;
            }

            pointer.x = event.clientX;
            pointer.y = event.clientY;

            const across = Math.abs(pointer.x - from.x);
            const down = Math.abs(pointer.y - from.y);

            if (
                state === 'pressed' &&
                Math.hypot(across, down) >= START &&
                // A finger that goes up or down scrolls the library, and the browser is about to take the press back.
                (press.pointerType === 'mouse' ||
                    source.id !== undefined ||
                    across > down)
            ) {
                hold();
            }

            hasLeft ||= taken !== undefined && !isOn(taken, pointer);
        },
        { signal, passive: true },
    );
    window.addEventListener(
        'pointerup',
        (event) => {
            if (event.pointerId !== press.pointerId) {
                return;
            }

            released = true;
            // Where it is let go counts, also when no move led there.
            pointer.x = event.clientX;
            pointer.y = event.clientY;

            if (state === 'pressed') {
                stop();
            } else if (
                source.id === undefined &&
                !hasLeft &&
                isOn(taken, pointer)
            ) {
                cancel();
                onClick();
            } else {
                drop();
            }
        },
        { signal },
    );

    for (const name of ['pointercancel', 'blur', 'resize']) {
        window.addEventListener(
            name,
            () => {
                // No release follows these.
                released = true;
                cancel();
            },
            { signal },
        );
    }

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
    // It lies over what would scroll.
    ghostPart(ghost, 'shield').addEventListener(
        'wheel',
        ({ deltaX, deltaY }) =>
            (isInside(inTree, pointer) ? tree! : scroller).scrollBy(
                deltaX,
                deltaY,
            ),
        { signal, passive: true },
    );
    // The event comes when the layout is clean, so this reads without a new one.
    scroller.addEventListener(
        'scroll',
        () => {
            if (onPage && Math.abs(pace) < 0.01) {
                onPage.scroll = scroller.scrollTop;
            }
        },
        { signal, passive: true },
    );
    tree?.addEventListener(
        'scroll',
        () => {
            if (inTree && Math.abs(pace) < 0.01) {
                inTree.scroll = tree.scrollTop;
            }
        },
        { signal, passive: true },
    );
}

/** The three on each side of a gap part, the nearest one most. "from" counts from the first one after it. */
const shiftAt = (from: number, by: number) => {
    const step = from < 0 ? -1 - from : from;

    return step > 2 ? 0 : ((from < 0 ? -1 : 1) * by) / 2 ** step;
};

const holdersIn = ({ items }: Holder): Holder[] =>
    items.flatMap(({ inside }) =>
        inside ? [inside, ...holdersIn(inside)] : [],
    );

const boxes = ({ items }: Holder): Map<string, Box> =>
    new Map(
        items.flatMap(({ id, box, inside }): [string, Box][] => [
            [id, box],
            ...(inside ? boxes(inside) : []),
        ]),
    );

/** The block that is under this one on the screen. */
function blockUnder(
    blocks: BlockInstance[],
    id: string,
    elements: Scene['elements'],
): string | undefined {
    const { parent, siblings, index } = locate(blocks, id)!;
    const holder = elements.of(id)[0]?.parentElement;
    const isBeside = parent !== undefined && holder && isRowOf(holder);
    const next = isBeside ? undefined : siblings[index + 1];

    return next?.id ?? (parent && blockUnder(blocks, parent.id, elements));
}

type Copy = {
    /** Where the pointer is for the copy, a little behind the real one. */
    x: number;
    y: number;
    tilt: number;
    scale: number;
    /** The scale once it is up. */
    goal: number;
    width: number;
    height: number;
    /** The point of the copy under the pointer. */
    gripX: number;
    gripY: number;
    /** How far that point was from the pointer when it was taken. */
    offX: number;
    offY: number;
    note: { x: number; y: number } | null;
};

/** Put a picture of the block in the copy that follows the pointer. */
function fillGhost(
    ghost: HTMLElement,
    originals: HTMLElement[],
    { width, height, gripX, gripY }: Copy,
    source: DragSource,
    page: HTMLElement,
) {
    const holder = ghostPart(ghost, 'copy');
    const paper = ghostPart(ghost, 'paper');
    const isBlock = source.id !== undefined && !source.row;
    const scale =
        page.getBoundingClientRect().width / (page.offsetWidth || 1) || 1;

    if (isBlock) {
        const [first] = originals;
        paper.style.background = backgroundOf(first);
        paper.style.borderRadius = `${(parseFloat(getComputedStyle(first).borderTopLeftRadius) || 0) * scale}px`;
        paper.replaceChildren(
            paint(page, scale, originals, first.parentElement, {
                width,
                height,
            }),
        );
    } else {
        const clone = copyOf(originals[0]);
        clone.className +=
            ' absolute! inset-0 size-full! bg-card! translate-0!';
        paper.style.background = '';
        paper.style.borderRadius = '';
        paper.replaceChildren(clone);
    }

    paper.toggleAttribute('data-row', Boolean(source.id && source.row));
    holder.getAnimations?.().forEach((animation) => animation.cancel());
    holder.style.width = `${width}px`;
    holder.style.height = `${height}px`;
    holder.style.transformOrigin = `${gripX}px ${gripY}px`;
    ghost.dataset.held = '';
    ghost.hidden = false;
}

/** The copy flies to the block and becomes it. */
function land(
    ghost: HTMLElement,
    copy: Copy,
    goal: HTMLElement[],
    box: Box | undefined,
    { dim, isNew }: { dim: number; isNew: boolean },
) {
    const holder = ghostPart(ghost, 'copy');
    const clear = () => {
        // A new drag may have it.
        if (!ghost.hasAttribute('data-held')) {
            ghost.hidden = true;
            ghostPart(ghost, 'paper').replaceChildren();
        }
    };

    if (isCalm()) {
        clear();

        return;
    }

    const view = goal[0]
        ?.closest('[data-canvas], [role=tree], .overflow-y-auto')
        ?.getBoundingClientRect();

    if (
        !box ||
        !view ||
        box.top > view.bottom ||
        box.top + box.height < view.top
    ) {
        run(holder, [{ opacity: 1 }, { opacity: 0 }], {
            duration: time.base,
            easing: 'ease',
            fill: 'forwards',
            after: clear,
        });

        return;
    }

    const scale = Math.min(box.width / copy.width, box.height / copy.height);
    const to = (start: number, size: number, own: number, grip: number) =>
        start + size / 2 - grip - (own / 2 - grip) * scale;
    const x = to(box.left, box.width, copy.width, copy.gripX);
    const y = to(box.top, box.height, copy.height, copy.gripY);
    const isTile = goal[0].hasAttribute('data-tile');
    run(
        holder,
        [
            { transform: holder.style.transform },
            {
                transform: `translate(${x}px, ${y}px) rotate(0deg) scale(${scale})`,
            },
        ],
        { fill: 'forwards', after: clear },
    );
    play(
        holder,
        [
            { opacity: 1 },
            { opacity: 1, offset: isTile ? 0.9 : 0.5 },
            { opacity: 0 },
        ],
        { duration: time.slow, fill: 'forwards' },
    );

    if (isTile) {
        return;
    }

    for (const element of goal) {
        run(
            element,
            [
                { opacity: dim },
                { opacity: dim, offset: 0.35 },
                { opacity: 1, offset: 0.8 },
                { opacity: 1 },
            ],
            { easing: 'linear' },
        );

        if (isNew) {
            run(
                element,
                [{ transform: 'scale(0.92)' }, { transform: 'none' }],
                { easing: ease.settle },
            );
        }
    }
}
