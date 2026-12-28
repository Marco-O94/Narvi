import { useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react';
import type {
    CSSProperties,
    MouseEvent,
    PointerEvent,
    ReactNode,
    RefObject,
} from 'react';
import { flushSync } from 'react-dom';
import { ActionScope } from '@/blocks/actions';
import { Blocks, Frame } from '@/blocks/frame';
import { PageWidthContext, pageWidthStyle } from '@/blocks/page-width';
import type { BlockNode } from '@/blocks/render';
import { locate, typeOf } from '@/components/blocks/tree';
import type { BlockInstance, BlockType, Moves } from '@/components/blocks/tree';
import {
    AnyPage,
    CanvasBlock,
    CanvasContext,
} from '@/components/builder/canvas-block';
import type { CanvasTools } from '@/components/builder/canvas-block';
import { ColumnHandle, seamOf } from '@/components/builder/column-handle';
import { placeOf } from '@/components/builder/document';
import { blockAt, boxOf } from '@/components/builder/elements';
import type { Box } from '@/components/builder/elements';
import { FormatBar } from '@/components/builder/format-bar';
import { glide, isGliding } from '@/components/builder/glide';
import type { Scene } from '@/components/builder/glide';
import { keepPlace } from '@/components/builder/keep-place';
import { isMoving, time } from '@/components/builder/motion';
import {
    BlockBar,
    drawFrame,
    Gaps,
    Overlay,
    partOf,
    placeBar,
    placeBlockBar,
    put,
    putBar,
    REACH,
} from '@/components/builder/overlay';
import type { Point } from '@/components/builder/point-menu';
import { useRoot } from '@/components/builder/root';
import { EditableText } from '@/components/builder/text-editor';
import type { Zoom } from '@/components/builder/view';
import { DialogThemeContext } from '@/components/ui/dialog';
import { BlockTextContext } from '@/lib/block-text';
import { t } from '@/lib/t';
import { cn } from '@/lib/utils';

/** The space around the page, in pixels. */
const MARGIN = 20;

const DESKTOP = 1280;

/** How near the pointer comes to the line between two sections before the button there shows, in pixels. */
const NEAR = { across: 220, down: 22 };

/** On its way from a text to the next, the pointer crosses what holds them: the outline waits a moment before it goes there. */
const PASS = 60;

const noImages = {};

/** The header and the footer of the site, and the template that the page has, if any. */
export type CanvasFrame = {
    header: BlockNode[];
    footer: BlockNode[];
    template?: {
        before: BlockNode[];
        after: BlockNode[];
        title: string;
        /** Its builder. Null for who cannot change it. */
        href: string | null;
    } | null;
};

export type CanvasRefs = {
    scroller: RefObject<HTMLDivElement | null>;
    stage: RefObject<HTMLDivElement | null>;
    page: RefObject<HTMLDivElement | null>;
    overlay: RefObject<HTMLDivElement | null>;
    /** Read the size of the page and of the room for it now. The browser tells of it only at the next frame. */
    measure: RefObject<() => void>;
};

/** The room for the page. While the panel slides the scroller goes on under it, with that much padding. */
function roomOf(scroller: HTMLElement) {
    const { paddingLeft, paddingRight } = getComputedStyle(scroller);

    return (
        scroller.clientWidth -
        (parseFloat(paddingLeft) || 0) -
        (parseFloat(paddingRight) || 0)
    );
}

export function Canvas({
    refs,
    scene,
    tools,
    name,
    blocks,
    catalogue,
    selected,
    moves,
    frame,
    theme,
    width: device,
    zoom,
    isPreview,
    isWriting,
    isDragging,
    pointed,
    onSelect,
    onGrab,
    onMove,
    onEdit,
    onMenu,
    onAdd,
    onAddInside,
    onColumns,
    onImage,
    onLocked,
    onLink,
    end,
    footer,
}: {
    refs: CanvasRefs;
    /** What moves when the page changes. */
    scene: () => Scene;
    tools: CanvasTools;
    /** What is built. */
    name: string;
    blocks: BlockInstance[];
    catalogue: BlockType[];
    selected: BlockInstance | undefined;
    moves: Moves | undefined;
    /** What is around the blocks. Null on a blank page. */
    frame: CanvasFrame | null;
    /** The colours and fonts of the site. */
    theme: CSSProperties | undefined;
    /** Of the page, in pixels. The one of a desktop grows with the window. */
    width: number;
    zoom: Zoom;
    /** The page as visitors use it, with nothing of the builder. */
    isPreview: boolean;
    /** Only to draw again what lies over the page. */
    isWriting: boolean;
    isDragging: boolean;
    /** The block that is pointed at in the navigator. */
    pointed: string | null;
    onSelect: (id: string | null) => void;
    onGrab: (event: globalThis.PointerEvent, id: string) => void;
    onMove: (blocks: BlockInstance[], label: string) => void;
    onEdit: () => void;
    onMenu: (at: Point) => void;
    /** Add a section at a position of the page. */
    onAdd: (index: number, at: Point) => void;
    onAddInside: (id: string) => void;
    /** Another press on an image of the selected block. "order" counts its images. */
    onImage: (id: string, order: number) => void;
    onLocked: (part: LockedPart) => void;
    /** Other columns for a grid. The changes of one drag have the same session. */
    onColumns: (id: string, columns: string, session: number) => void;
    /** A link that is pressed in the preview. */
    onLink: (address: string) => void;
    /** After the last block. */
    end: ReactNode;
    /** What is under the page. */
    footer: (scale: number) => ReactNode;
}) {
    const root = useRoot();
    const { elements, writing, finish } = tools;
    const [size, setSize] = useState({ room: 0, height: 0 });
    const hovered = useRef<string | null>(null);
    /** Where the mouse is in the window, also during a drag. */
    const mouse = useRef<{ x: number; y: number } | null>(null);
    const margin = isPreview ? 0 : MARGIN;
    const room = Math.max(0, size.room - margin * 2);
    const width =
        device === DESKTOP && size.room > 0
            ? Math.max(isPreview ? 0 : DESKTOP, room)
            : device;
    const scale =
        zoom === 'fit' || isPreview
            ? Math.min(1, room / width) || 1
            : Number(zoom);
    const selectedId = selected?.id;
    const parent =
        selectedId === undefined
            ? undefined
            : locate(blocks, selectedId)?.parent;
    // Its columns have a handle, also while one of them is selected.
    const grid = [selected, parent].find(
        (block) => block?.type === 'core/grid',
    );
    const gaps = useRef<number[]>([]);
    const passing = useRef(0);
    const titleOf = (type: string) => typeOf(catalogue, type)?.title ?? type;

    /** Put the frames and the bars where the blocks are now. They glide to another block, and hold on to one that is moved. */
    const drawnAt = useRef(0);
    const draw = (isStill = false, hasMoved = isGliding()) => {
        const overlay = refs.overlay.current;
        const stage = refs.stage.current;
        const scroller = refs.scroller.current;

        if (!overlay || !stage || !scroller || isDragging || isPreview) {
            return;
        }

        const corner = stage.getBoundingClientRect();
        const chosen = selectedId === undefined ? [] : elements.of(selectedId);
        const box = boxOf(chosen, corner);
        const around = scroller.getBoundingClientRect();
        const view: Box = {
            left: around.left - corner.left,
            top: around.top - corner.top,
            width: scroller.clientWidth,
            height: scroller.clientHeight,
        };
        const spotFor = (
            part: HTMLElement | null,
            beside: Element[],
            isOfBlock = false,
        ) => {
            const block = boxOf(beside, corner);

            if (
                !part ||
                !block ||
                block.top >= view.top + view.height ||
                block.top + block.height <= view.top
            ) {
                return null;
            }

            const size = { width: part.offsetWidth, height: part.offsetHeight };
            const texts = textsNear(stage, beside, block, corner, isOfBlock);

            return isOfBlock
                ? placeBlockBar(
                      size,
                      block,
                      view,
                      corner.width,
                      othersAround(refs.page.current!, beside, corner),
                      texts,
                  )
                : placeBar(
                      size,
                      block,
                      boxOf([beside[0].parentElement!], corner) ?? block,
                      view,
                      corner.width,
                      texts,
                  );
        };

        const written = stage.querySelector('[data-writing]');
        const bar = partOf(overlay, 'bar');
        const format = partOf(overlay, 'format');
        drawnAt.current = scroller.scrollTop;
        // Read first, write after.
        const barSpot = writing.current() ? null : spotFor(bar, chosen, true);
        const formatSpot =
            written?.getAttribute('data-format') === 'inline'
                ? spotFor(format, [written])
                : null;
        drawFrame(overlay, 'selected', box ?? null, isStill ? 0 : time.base);
        putBar(bar, barSpot, isStill);

        if (format) {
            putBar(format, formatSpot, isStill);
        }

        // Another block may be under the mouse now.
        hover(hasMoved ? under() : hovered.current);

        // The first press selects and the second one writes: only there the pointer says so.
        for (const text of stage.querySelectorAll('[data-text]')) {
            text.toggleAttribute('data-ready', blockAt(text) === selectedId);
        }

        placeGaps(overlay, corner);
        placeColumns(overlay, corner, isStill);
    };

    const placeGaps = (overlay: HTMLElement, corner: DOMRect) => {
        const boxes = blocks.map(({ id }) => boxOf(elements.of(id), corner));
        const last = boxes.at(-1);
        gaps.current = [
            ...boxes.map((box) => box?.top ?? -1000),
            ...(last ? [last.top + last.height] : []),
        ];
        overlay
            .querySelectorAll<HTMLElement>(':scope > [data-gap]')
            .forEach((gap, index) => {
                gap.style.translate = `0px ${gaps.current[index]}px`;
            });
    };

    const placeColumns = (
        overlay: HTMLElement,
        corner: DOMRect,
        isStill: boolean,
    ) => {
        const handle = partOf(overlay, 'columns');
        // An empty grid has a button where the line would be.
        const element =
            grid && grid.children.length > 0
                ? elements.of(grid.id)[0]
                : undefined;
        const box = element && boxOf([element], corner);
        const seam = box && seamOf(element!, grid!.props.columns);

        if (handle) {
            put(
                handle,
                box && seam !== undefined && !writing.current()
                    ? {
                          left: box.left + seam * scale - 10,
                          top: box.top,
                          width: 20,
                          height: box.height,
                      }
                    : null,
                isStill ? 0 : time.base,
            );
        }
    };

    /** What the mouse is on now that the page has changed, without waiting for the browser to say it. */
    const under = () => {
        const { x, y } = mouse.current ?? { x: -1, y: -1 };
        const target = document
            .elementsFromPoint?.(x, y)
            .find((element) => !element.closest('[data-overlay]'));

        return refs.page.current!.contains(target ?? null)
            ? (blockAt(target!) ?? lockedHover(target!))
            : pointed;
    };

    const hover = (what: string | null) => {
        hovered.current = what;
        const overlay = refs.overlay.current;

        if (!overlay || isDragging) {
            return;
        }

        // It waits for the page.
        if (isMoving() && !isGliding()) {
            again.current();

            return;
        }

        const corner = refs.stage.current!.getBoundingClientRect();

        const part = lockedParts.find((part) => lockedId(part) === what);

        if (part) {
            const locked = lockedPart(refs.page.current!, part);
            drawFrame(
                overlay,
                'hover',
                (locked && boxOf([locked], corner)) ?? null,
                time.fast,
                t(
                    part === 'header'
                        ? 'Header, locked'
                        : part === 'footer'
                          ? 'Footer, locked'
                          : 'Template, locked',
                ),
            );
            partOf(overlay, 'hover').dataset.locked = '';

            return;
        }

        delete partOf(overlay, 'hover').dataset.locked;
        const shown = what !== null && what !== selectedId;
        const [element] = shown ? elements.of(what) : [];
        drawFrame(
            overlay,
            'hover',
            (shown && boxOf(elements.of(what), corner)) || null,
            time.fast,
            element && titleOf(element.dataset.type!),
        );
    };

    /** From one block to another at once, and to what holds it, or to none, after a moment. */
    const pass = (what: string | null) => {
        clearTimeout(passing.current);

        if (what === hovered.current) {
            return;
        }

        const holds =
            what === null ||
            (typeOf(catalogue, elements.of(what)[0]?.dataset.type ?? '')
                ?.children.length ?? 0) > 0;

        if (hovered.current !== null && holds) {
            passing.current = window.setTimeout(() => hover(what), PASS);
        } else {
            hover(what);
        }
    };

    useEffect(() => () => clearTimeout(passing.current), []);

    const again = useRef(() => {});
    const drawn = useRef(selectedId);
    useLayoutEffect(() => {
        if (!isMoving() || isGliding()) {
            draw();
        } else if (selectedId !== drawn.current) {
            // The page is measured at rest, and goes on from where it is.
            glide(scene(), draw);
        } else {
            again.current();
        }

        drawn.current = selectedId;
    });

    useLayoutEffect(() => hover(pointed), [pointed]);

    // The keys go through the page block by block, and not through each of its links and buttons.
    useLayoutEffect(() => {
        const page = refs.page.current!;

        if (isPreview) {
            for (const element of page.querySelectorAll<HTMLElement>(
                '[data-tab-index]',
            )) {
                const { tabIndex: was } = element.dataset;
                delete element.dataset.tabIndex;

                if (element.getAttribute('role') === 'tab') {
                    // Only the open one is in the order, and that may be another one now.
                    element.tabIndex =
                        element.getAttribute('aria-selected') === 'true'
                            ? 0
                            : -1;
                } else if (was === '') {
                    element.removeAttribute('tabindex');
                } else {
                    element.setAttribute('tabindex', was!);
                }
            }

            return;
        }

        for (const element of page.querySelectorAll<HTMLElement>(
            'a[href], button, input, select, textarea, summary, iframe, video',
        )) {
            // These are of the builder.
            if (
                element.tabIndex >= 0 &&
                !element.closest('[data-empty-block], [data-page-end]')
            ) {
                element.dataset.tabIndex =
                    element.getAttribute('tabindex') ?? '';
                element.tabIndex = -1;
            }
        }
    });

    // The latest one, for what the browser says between two draws.
    const latest = useRef({ draw, selectedId, isDragging });
    useLayoutEffect(() => {
        latest.current = { draw, selectedId, isDragging };
    });

    // What a new panel leaves changes the width of the page, and that changes its height.
    const known = useRef(0);
    useLayoutEffect(() => {
        refs.measure.current = () => {
            for (let pass = 0; pass < 2; pass += 1) {
                const room = roomOf(refs.scroller.current!);
                const height = refs.page.current!.offsetHeight;
                known.current = room;
                flushSync(() =>
                    setSize((size) =>
                        size.room === room && size.height === height
                            ? size
                            : { room, height },
                    ),
                );
            }

            // The page was scrolled back to where it was, and the bar may have another place there.
            if (drawnAt.current !== refs.scroller.current!.scrollTop) {
                latest.current.draw();
            }
        };
    }, [refs]);

    useEffect(() => {
        const scroller = refs.scroller.current!;
        const page = refs.page.current!;
        let request = 0;
        const later = (hasMoved = false) => {
            cancelAnimationFrame(request);
            request = requestAnimationFrame(() =>
                // The frames are at the end of the way already.
                isMoving() ? later(true) : latest.current.draw(true, hasMoved),
            );
        };
        const soon = () => later();
        again.current = soon;
        const onMouse = ({
            pointerType,
            clientX: x,
            clientY: y,
        }: globalThis.PointerEvent) => {
            mouse.current = pointerType === 'mouse' ? { x, y } : null;
        };
        const observer = new ResizeObserver(() => {
            // During a drag the page is as it was measured.
            if (latest.current.isDragging) {
                return;
            }

            const room = roomOf(scroller);

            if (known.current !== 0 && known.current !== room) {
                // The window gave it another room.
                keepPlace(
                    scroller,
                    page,
                    elements.of(latest.current.selectedId ?? '')[0],
                    refs.measure.current,
                );
            } else {
                known.current = room;
                setSize((size) =>
                    size.room === room && size.height === page.offsetHeight
                        ? size
                        : { room, height: page.offsetHeight },
                );
            }

            later();
        });
        observer.observe(scroller);
        observer.observe(page);

        // An image that arrives, a carousel that scrolls, an answer that opens: they move blocks without a change of the page.
        const events = ['load', 'scroll', 'toggle', 'transitionend'];
        events.forEach((name) => scroller.addEventListener(name, soon, true));
        const onAway = () => {
            mouse.current = null;
        };
        const { documentElement } = document;
        window.addEventListener('pointermove', onMouse, { passive: true });
        documentElement.addEventListener('pointerleave', onAway);

        return () => {
            cancelAnimationFrame(request);
            observer.disconnect();
            events.forEach((name) =>
                scroller.removeEventListener(name, soon, true),
            );
            window.removeEventListener('pointermove', onMouse);
            documentElement.removeEventListener('pointerleave', onAway);
        };
    }, [refs, elements]);

    const lockedAt = (target: EventTarget) =>
        lockedParts.find(
            (part) =>
                part !== root &&
                lockedPart(refs.page.current!, part)?.contains(target as Node),
        );
    const lockedHover = (target: EventTarget) => {
        const part = lockedAt(target);

        return part ? lockedId(part) : null;
    };

    const onPointerDown = (event: PointerEvent) => {
        const target = event.target as Element;

        if (
            target.closest('[data-writing]') ||
            !refs.page.current!.contains(target)
        ) {
            return;
        }

        finish(false);
        const scroller = refs.scroller.current!;
        // Who uses the mouse needs no ring around the whole page.
        scroller.dataset.pointer = '';
        scroller.focus({ preventScroll: true });
        const id = blockAt(target);

        // On a touch screen a finger on the page scrolls it, and the handle of the bar moves the block.
        if (id && event.button === 0 && event.pointerType === 'mouse') {
            onGrab(event.nativeEvent, id);
        }
    };

    /** In the preview all of it works, but for what would leave the builder. */
    const onPreviewClick = (event: MouseEvent) => {
        const link = (event.target as Element).closest('a[href]');

        if (link) {
            event.preventDefault();
            event.stopPropagation();
            onLink(link.getAttribute('href')!);
        }
    };

    const onClick = (event: MouseEvent) => {
        const target = event.target as Element;

        // A menu that a block with code opened is drawn over the builder. It works as for visitors, or nobody could close it.
        if (!refs.page.current!.contains(target)) {
            onPreviewClick(event);

            return;
        }

        if (
            // The builder opens a tab, to show what is in it.
            refs.scroller.current!.hasAttribute('data-revealing') ||
            target.closest('[data-page-end]')
        ) {
            return;
        }

        // It only places the caret, and that is done: the text can be in a link, or in a question that would close.
        if (target.closest('[data-writing]')) {
            event.preventDefault();
            event.stopPropagation();

            return;
        }

        const id = blockAt(target);
        const isSelected = id !== undefined && id === selectedId;

        // What opens a part of the block works once the block is selected. On the open one the press is for its text.
        const opener = target.closest(
            '[role=tab]:not([aria-selected=true]), details:not([open]) > summary, [aria-roledescription=carousel] > button, [aria-roledescription=carousel] button',
        );

        if (isSelected && opener && !target.closest('[data-action]')) {
            return;
        }

        // A link, a form or a button of the page would do what it does for visitors.
        event.preventDefault();
        event.stopPropagation();

        const locked = lockedAt(target);

        if (locked) {
            onLocked(locked);

            return;
        }

        if (id === undefined) {
            onSelect(null);

            return;
        }

        if (target.closest('[data-empty-block]')) {
            onAddInside(id);

            return;
        }

        if (isSelected || event.detail > 1) {
            const image = target.closest('img');
            const text =
                target.closest<HTMLElement>('[data-text]') ??
                (image ? null : textBeside(target, id));

            if (text) {
                onSelect(id);
                writing.open(text, id, {
                    x: event.clientX,
                    y: event.clientY,
                    word: event.detail > 1,
                });

                return;
            }

            if (image) {
                const images = elements
                    .of(id)
                    .flatMap((element) =>
                        element.matches('img')
                            ? [element]
                            : [...element.querySelectorAll('img')],
                    );
                onImage(id, images.indexOf(image as HTMLImageElement));
            }
        }

        onSelect(id);
    };

    const onPoint = (event: PointerEvent) => {
        const isStill =
            event.clientX === mouse.current?.x &&
            event.clientY === mouse.current.y;

        if (
            !isDragging &&
            event.pointerType === 'mouse' &&
            // A block on its way passes under a mouse that nobody moves.
            !(isMoving() && isStill)
        ) {
            pass(blockAt(event.target) ?? lockedHover(event.target));
        }
    };

    /** Show the button of the line between two sections that the pointer comes near to. */
    const onNear = (event: PointerEvent) => {
        const overlay = refs.overlay.current;

        if (!overlay || isDragging || event.pointerType !== 'mouse') {
            return;
        }

        const corner = refs.stage.current!.getBoundingClientRect();
        const isMiddle =
            Math.abs(event.clientX - corner.left - corner.width / 2) <
            NEAR.across;
        const y = event.clientY - corner.top;
        const near = isMiddle
            ? gaps.current.findIndex((top) => Math.abs(y - top) < NEAR.down)
            : -1;
        overlay
            .querySelectorAll(':scope > [data-gap]')
            .forEach((gap, index) =>
                gap.toggleAttribute('data-near', index === near),
            );
    };

    // They open over the builder, in its whole width: here as wide as on the page.
    const windows = useMemo(
        () => ({
            ...theme,
            ...pageWidthStyle(width),
            ...(width < DESKTOP && {
                width: `min(100%, ${width * 0.9}px)`,
            }),
        }),
        [theme, width],
    );
    const places = blocks.map((_, index) => placeOf(blocks, index, catalogue));
    const around = (part: 'before' | 'after') => {
        const blocks = frame?.template?.[part] ?? [];

        return (
            blocks.length > 0 && (
                <div data-around={part}>
                    <Blocks blocks={blocks} />
                </div>
            )
        );
    };
    const built = (
        <ActionScope>
            <BlockTextContext value={isPreview ? null : EditableText}>
                <CanvasContext value={tools}>
                    {blocks.map((block, index) => (
                        <CanvasBlock
                            key={block.id}
                            block={block}
                            place={places[index]}
                        />
                    ))}
                </CanvasContext>
            </BlockTextContext>
            {!isPreview && end}
        </ActionScope>
    );

    return (
        <>
            <div
                ref={refs.scroller}
                data-canvas=""
                tabIndex={0}
                role="group"
                aria-label={isPreview ? t('Preview') : name}
                aria-describedby={isPreview ? undefined : 'canvas-keys'}
                onKeyDown={(event) => {
                    delete event.currentTarget.dataset.pointer;
                }}
                onPointerDown={(event) => {
                    // Beside the page.
                    if (event.target === event.currentTarget) {
                        finish(false);
                        onSelect(null);
                    }
                }}
                onPointerMove={onNear}
                onPointerLeave={() => !isDragging && pass(null)}
                className={cn(
                    'relative min-h-0 flex-1 overflow-auto overscroll-contain outline-none [overflow-anchor:none] focus-visible:ring-2 focus-visible:ring-ring/50 focus-visible:ring-inset data-pointer:ring-0!',
                    isPreview
                        ? 'bg-background'
                        : 'bg-[#ebe6dc] dark:bg-[#0c0b0b]',
                )}
            >
                <div
                    ref={refs.stage}
                    className={cn(
                        'relative mx-auto',
                        // In the preview it is the room of the bar that floats there, so that nothing of the page stays under it.
                        isPreview ? 'mb-20' : 'mt-5 mb-16',
                    )}
                    style={{
                        width: width * scale,
                        height: size.height * scale,
                    }}
                >
                    <div
                        ref={refs.page}
                        data-root={root}
                        data-preview={isPreview ? '' : undefined}
                        className={cn(
                            'absolute top-0 left-0 origin-top-left font-sans ring-border data-preview:[&_[data-empty-block]]:hidden',
                            !isPreview && 'shadow-card ring-1 select-none',
                            // Its scale is not known before the first measure.
                            size.room === 0 && 'invisible',
                        )}
                        style={{
                            ...theme,
                            ...pageWidthStyle(width),
                            width,
                            transform: `scale(${scale})`,
                        }}
                        onSubmitCapture={(event) => {
                            event.preventDefault();
                            event.stopPropagation();
                        }}
                        {...(isPreview
                            ? { onClickCapture: onPreviewClick }
                            : {
                                  onPointerDownCapture: onPointerDown,
                                  // The focus stays on the canvas, whose keys work on the block.
                                  onMouseDownCapture: (event: MouseEvent) =>
                                      !(event.target as Element).closest(
                                          '[data-writing]',
                                      ) && event.preventDefault(),
                                  onClickCapture: onClick,
                                  onContextMenu: (event: MouseEvent) => {
                                      const id = blockAt(event.target);

                                      if (
                                          id !== undefined &&
                                          !(event.target as Element).closest(
                                              '[data-writing]',
                                          )
                                      ) {
                                          event.preventDefault();
                                          onSelect(id);
                                          onMenu({
                                              x: event.clientX,
                                              y: event.clientY,
                                          });
                                      }
                                  },
                                  onDragStart: (event: MouseEvent) =>
                                      event.preventDefault(),
                                  onPointerMove: onPoint,
                                  // After a drag the browser says it of a pointer that stays where it is.
                                  onPointerOver: onPoint,
                                  onPointerLeave: (event: PointerEvent) =>
                                      !isDragging &&
                                      // On a button over the page the pointer is still on its block.
                                      !(
                                          event.relatedTarget instanceof
                                              Element &&
                                          event.relatedTarget.closest(
                                              '[data-overlay]',
                                          )
                                      ) &&
                                      pass(null),
                              })}
                    >
                        <div
                            className={cn(
                                'bg-background [background-image:var(--texture)] text-foreground',
                                !isPreview &&
                                    // A dialog of the page is drawn open, or nobody could write in it.
                                    "[&_[data-block]_[data-closed-dialog]]:flex [&_[data-closed-dialog]]:w-[90%] [&_[data-closed-dialog][data-block]]:flex [&_[data-type='core/spacer']]:bg-current/5",
                            )}
                        >
                            <PageWidthContext value={width}>
                                <DialogThemeContext value={windows}>
                                    <Frame
                                        images={noImages}
                                        isStill={!isPreview}
                                        header={
                                            root === 'header'
                                                ? built
                                                : (frame?.header ?? [])
                                        }
                                        footer={
                                            root === 'footer'
                                                ? built
                                                : (frame?.footer ?? [])
                                        }
                                    >
                                        {root === 'page' ? (
                                            <>
                                                {around('before')}
                                                {built}
                                                {around('after')}
                                            </>
                                        ) : (
                                            <AnyPage />
                                        )}
                                    </Frame>
                                </DialogThemeContext>
                            </PageWidthContext>
                        </div>
                    </div>
                    {!isPreview && (
                        <Overlay
                            ref={refs.overlay}
                            isDragging={isDragging}
                            bar={
                                <BlockBar
                                    title={
                                        selected ? titleOf(selected.type) : ''
                                    }
                                    onGrab={(event) => {
                                        event.preventDefault();

                                        if (selectedId !== undefined) {
                                            onGrab(
                                                event.nativeEvent,
                                                selectedId,
                                            );
                                        }
                                    }}
                                    onEdit={onEdit}
                                    onUp={
                                        moves?.up &&
                                        (() => onMove(moves.up!, t('Move up')))
                                    }
                                    onDown={
                                        moves?.down &&
                                        (() =>
                                            onMove(moves.down!, t('Move down')))
                                    }
                                    onMore={(button) =>
                                        onMenu(button.getBoundingClientRect())
                                    }
                                />
                            }
                        >
                            <Gaps
                                names={blocks.map(
                                    ({ type }, index) =>
                                        places[index] ?? titleOf(type),
                                )}
                                hasLast={root !== 'page' && blocks.length > 0}
                                onAdd={(index, button) =>
                                    onAdd(index, button.getBoundingClientRect())
                                }
                            />
                            {grid && (
                                <ColumnHandle
                                    columns={grid.props.columns}
                                    boxOfGrid={() =>
                                        boxOf(elements.of(grid.id))
                                    }
                                    onChange={(columns, session) =>
                                        onColumns(grid.id, columns, session)
                                    }
                                />
                            )}
                            {isWriting && (
                                <FormatBar onLeave={() => finish(false)} />
                            )}
                        </Overlay>
                    )}
                </div>
            </div>
            {!isPreview && (
                <p id="canvas-keys" className="sr-only">
                    {t(
                        'Arrow keys select a block, Enter writes in it, Shift and F10 open its menu, and the question mark lists the keys.',
                    )}
                </p>
            )}
            {footer(scale)}
        </>
    );
}

/** The other blocks of the page, and the locked parts around it. What holds the block is none of them. */
const othersAround = (page: HTMLElement, block: Element[], corner: DOMRect) =>
    [
        ...page.querySelectorAll('[data-block]'),
        ...lockedParts.map((part) => lockedPart(page, part)),
    ].flatMap((other) =>
        other === null ||
        block.some(
            (element) => element.contains(other) || other.contains(element),
        )
            ? []
            : (boxOf([other], corner) ?? []),
    );

/** The lines and the pictures around a block, or inside it, that its bar could hide. A picture can bear that better. */
function textsNear(
    stage: HTMLElement,
    block: Element[],
    { top, height }: Box,
    corner: DOMRect,
    isInside: boolean,
) {
    const isNear = (box: DOMRect) =>
        box.width > 0 &&
        box.height > 0 &&
        box.bottom - corner.top > top - REACH &&
        box.top - corner.top < top + height + REACH;

    return [
        ...stage.querySelectorAll('[data-text], [data-writing], a, img'),
    ].flatMap((text) => {
        if (
            block.some((element) => element.contains(text)) !== isInside ||
            !isNear(text.getBoundingClientRect())
        ) {
            return [];
        }

        // The element of a title is as wide as its section: only its lines count.
        const lines = document.createRange();
        lines.selectNodeContents(text);
        const isImage = text.matches('img');

        return (
            isImage
                ? [text.getBoundingClientRect()]
                : [...(lines.getClientRects?.() ?? [])]
        )
            .filter(isNear)
            .map((line) => ({
                left: line.left - corner.left,
                top: line.top - corner.top,
                width: line.width,
                height: line.height,
                weight: isImage ? 0.3 : 1,
            }));
    });
}

/** The text for a press beside its last word: what was pressed, or what is around it, says nothing else. */
function textBeside(target: Element, id: string): HTMLElement | null {
    for (
        let around: Element | null = target;
        around && blockAt(around) === id;
        around = around.parentElement
    ) {
        const texts = [
            ...around.querySelectorAll<HTMLElement>('[data-text]'),
        ].filter((text) => blockAt(text) === id);

        if (texts.length > 0) {
            return texts[0].textContent === around.textContent
                ? texts[0]
                : null;
        }
    }

    return null;
}

/** What is around the page and is changed elsewhere. The template of a page has a part before its blocks and one after them. */
type LockedPart = 'header' | 'footer' | 'before' | 'after';

const lockedParts: LockedPart[] = ['header', 'footer', 'before', 'after'];

/** What the mouse is on when it is a locked part: no block has such an id, and one may well be called "header". */
const lockedId = (part: LockedPart) => ` ${part}`;

/** The header or the footer that Frame draws around <main>, and not one that a block has. */
const lockedPart = (page: HTMLElement, part: LockedPart) =>
    page.querySelector(
        {
            header: 'header:has(+ main)',
            footer: 'main + footer',
            before: 'main > [data-around=before]',
            after: 'main > [data-around=after]',
        }[part],
    );
