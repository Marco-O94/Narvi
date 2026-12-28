import { boxOf, isRowOf } from '@/components/builder/elements';
import type { Box, Elements } from '@/components/builder/elements';
import {
    ease,
    isCalm,
    play,
    run,
    settle,
    time,
} from '@/components/builder/motion';
import { HOLDER, UNDER } from '@/components/builder/root';

/** What moves when the page changes, or what is around it. */
export type Scene = {
    /** What scrolls. */
    scroller: HTMLElement;
    /** Everything on the page is placed from its corner. */
    stage: HTMLElement;
    /** The page itself, at its scale. */
    page: HTMLElement;
    /** The lines and frames over it. None in the preview. */
    overlay: HTMLElement | null;
    /** The rows of the navigator, while it is open. */
    tree: HTMLElement | null;
    elements: Elements;
    /** Give the stage the size of the page now, without waiting for the browser to say that it is another one. */
    measure: () => void;
};

/** The copy of a drag that lands on a block, instead of the block that comes by itself. */
export type Flight = {
    goal: () => HTMLElement[];
    land: (goal: HTMLElement[], box: Box | undefined) => void;
};

type Place = {
    drawn: HTMLElement[];
    box: Box;
    /** The block around it. */
    parent: string | undefined;
    holder: Element | null;
    isRow: boolean;
};
type Base = { left: number; top: number; scale: number };
type Places = {
    page: Base & { width: number; box: Box };
    all: Map<string, Place>;
    marks: Map<string, Box>;
    sides: Map<string, { element: HTMLElement; box: Box; scrolled: number[] }>;
    slides: Map<string, { element: HTMLElement; box: Box }>;
};

/** The parts of the window around the page, by "data-side", and where each goes. */
const away: Record<string, string> = {
    top: '0% -100%',
    left: '-100% 0%',
    right: '100% 0%',
    bottom: '0% 100%',
};

const appOf = ({ scroller }: Scene) =>
    scroller.closest<HTMLElement>('[data-builder]')!;
const scrolling = (element: HTMLElement) => [
    ...element.querySelectorAll<HTMLElement>('.overflow-y-auto'),
];

let isChanging = false;

/** Whether the page is being changed right now: what gets another place goes there with the page. */
export const isGliding = () => isChanging;

/** Where everything is now, as it is seen. */
function placesOf(scene: Scene): Places {
    const { stage, page, overlay, tree, elements } = scene;
    const paper = boxOf([page]) ?? { left: 0, top: 0, width: 0, height: 0 };
    const all: Places['all'] = new Map();
    const add = (key: string, drawn: HTMLElement[], isRow = false) => {
        const box = boxOf(drawn);

        if (box) {
            const holder = drawn[0].parentElement;
            const parent =
                holder?.closest<HTMLElement>('[data-block]')?.dataset.block;
            all.set(key, { drawn, box, parent, holder, isRow });
        }
    };

    for (const id of elements.ids()) {
        add(id, elements.of(id));
    }

    for (const part of page.querySelectorAll<HTMLElement>(UNDER)) {
        add(`part ${part.localName} ${part.dataset.around}`, [part]);
    }

    for (const row of tree?.querySelectorAll<HTMLElement>('[data-row]') ?? []) {
        add(`row ${row.dataset.row}`, [row], true);
    }

    const measured = (selector: string, name: string) =>
        [...appOf(scene).querySelectorAll<HTMLElement>(selector)].flatMap(
            (element) => {
                const box = boxOf([element]);

                return box
                    ? [[element.dataset[name]!, { element, box }] as const]
                    : [];
            },
        );

    return {
        page: {
            left: paper.left,
            top: paper.top,
            scale: paper.width / (page.offsetWidth || 1) || 1,
            width: page.offsetWidth,
            box: paper,
        },
        all,
        marks: new Map(
            [
                ...(overlay ?? stage).querySelectorAll<HTMLElement>(
                    ':scope > :is([data-part=hover], [data-part=selected], [data-part=bar])[data-shown]',
                ),
            ].map((mark) => [mark.dataset.part!, boxOf([mark])!]),
        ),
        sides: new Map(
            measured('[data-side]', 'side').map(([side, place]) => [
                side,
                {
                    ...place,
                    scrolled: scrolling(place.element).map(
                        ({ scrollTop }) => scrollTop,
                    ),
                },
            ]),
        ),
        slides: new Map(measured('[data-slide]', 'slide')),
    };
}

/**
 * Change what is on screen. Then what is in another place starts from where it was seen, what is new opens and what is gone
 * closes. "change" leaves the page in its final state, and may scroll. "isEcho": the page has another width or other colours, and
 * its old look fades over the new one. "over": the block that passes over the others.
 */
export function glide(
    scene: Scene,
    change: () => void,
    {
        isEcho = false,
        flight,
        over,
    }: { isEcho?: boolean; flight?: Flight; over?: string } = {},
) {
    const { page, stage } = scene;

    // Not in jsdom, and not one inside another. Nor in a tab that the browser does not paint: no movement ends there, and the copy of
    // the page that fades over the new one, with all of its buttons, would stay.
    if (isChanging || !page.animate || document.hidden) {
        change();
        scene.measure();
        flight?.land(flight.goal(), undefined);

        return;
    }

    const before = placesOf(scene);
    const echo = isEcho ? echoOf(scene, before) : null;
    const overlay = scene.overlay;
    settle();
    isChanging = true;

    try {
        change();
        scene.measure();
    } finally {
        isChanging = false;
    }

    scene.overlay = stage.querySelector<HTMLElement>('[data-overlay]');
    scene.tree = appOf(scene).querySelector<HTMLElement>('[role=tree]');

    // Read first, write after.
    const after = placesOf(scene);
    const goal = flight?.goal() ?? [];
    const goalBox = boxOf(goal);
    const starts = isCalm()
        ? appearing(before, after, goal)
        : [
              ...(isEcho ? [] : movesOf(scene, before, after, goal, over)),
              ...sidesOf(scene, before, after),
              ...(isEcho || flight ? [] : marksOf(scene, before, after)),
          ];

    if (!isEcho && !isCalm()) {
        starts.push(...pageOf(scene, before, after));
    }

    if (echo) {
        starts.push(() => fadeEcho(scene, echo, before, after));
    }

    if (overlay && !scene.overlay) {
        const copy = copyOf(overlay);
        copy.style.width = `${before.page.box.width}px`;
        copy.style.height = `${before.page.box.height}px`;
        copy.style.transformOrigin = '0 0';
        const [from, to] = followOf(before, after);
        copy.style.transform = to;
        starts.push(() => {
            fadeOut(stage, copy, time.base);

            // The block is on its way there.
            if (!isCalm()) {
                play(copy, [{ transform: from }, { transform: to }], {
                    duration: time.slow,
                    easing: ease.out,
                });
            }
        });
    } else if (!overlay && scene.overlay) {
        const back = scene.overlay;
        starts.push(
            () =>
                void play(back, [{ opacity: 0 }, { opacity: 1 }], {
                    duration: time.base,
                }),
        );
    }

    if (flight) {
        starts.push(() => {
            flight.land(goal, goalBox);

            if (isCalm()) {
                return;
            }

            // The frame and the bar come when the copy has landed.
            for (const name of ['selected', 'bar']) {
                const mark = scene.overlay?.querySelector(
                    `:scope > [data-part=${name}][data-shown]`,
                );

                if (mark) {
                    run(
                        mark,
                        [{ opacity: 0 }, { opacity: 0 }, { opacity: 1 }],
                        { easing: 'linear' },
                    );
                }
            }
        });
    }

    starts.forEach((start) => start());
}

/** From where to where the lines of a page go when it is laid out again without them: along with the selected block. */
function followOf(before: Places, after: Places) {
    const by = after.page.scale / before.page.scale || 1;
    const frame = before.marks.get('selected');
    const [key, was] =
        [...before.all].find(
            ([, { box }]) =>
                frame &&
                Math.abs(box.left - frame.left - 2) < 2 &&
                Math.abs(box.top - frame.top - 2) < 2 &&
                Math.abs(box.width - frame.width + 4) < 3,
        ) ?? [];
    const is = key === undefined ? undefined : after.all.get(key);
    const along = (side: 'left' | 'top') =>
        was && is
            ? is.box[side] -
              after.page[side] -
              (was.box[side] - before.page[side]) * by
            : 0;

    return [
        `translate(0px, 0px) scale(${by})`,
        `translate(${along('left')}px, ${along('top')}px) scale(${by})`,
    ];
}

type Starts = (() => void)[];

/** Of what is new, the outermost ones. */
const isNew = (key: string, { parent }: Place, before: Places) =>
    !before.all.has(key) && (parent === undefined || before.all.has(parent));

/** For who asked for less movement: what is new fades in at its place. */
const appearing = (
    before: Places,
    after: Places,
    goal: HTMLElement[],
): Starts =>
    [...after.all]
        .filter(
            ([key, place]) =>
                goal.includes(place.drawn[0]) || isNew(key, place, before),
        )
        .map(
            ([, { drawn }]) =>
                () =>
                    drawn.forEach((element) =>
                        run(element, [{ opacity: 0 }, { opacity: 1 }], {
                            duration: time.fast,
                            easing: 'linear',
                        }),
                    ),
        );

/** The page goes as a whole when it has another scale or another middle. Then the blocks move in it, and else in the window. */
const isCarried = ({ page: was }: Places, { page: is }: Places) =>
    Math.abs(was.scale - is.scale) > 0.0005 ||
    Math.abs(was.left - is.left) > 0.5;

/** The blocks of the page and the rows of the navigator. */
function movesOf(
    scene: Scene,
    before: Places,
    after: Places,
    goal: HTMLElement[],
    over: string | undefined,
): Starts {
    const starts: Starts = [];
    const carried = isCarried(before, after);
    const { scale } = after.page;
    const view = scene.scroller.getBoundingClientRect();
    const isInSight = ({ box }: Place) =>
        box.top < view.bottom + 80 && box.top + box.height > view.top - 80;
    const inPage = ({ box }: Place, { page }: Places) =>
        carried
            ? {
                  x: (box.left - page.left) / page.scale,
                  y: (box.top - page.top) / page.scale,
              }
            : { x: box.left / scale, y: box.top / scale };
    // From far away it comes from the edge of the view.
    const far = view.height / scale;
    const shifts = new Map<string, { x: number; y: number }>();
    const shiftOf = (key: string | undefined): { x: number; y: number } => {
        const was = key === undefined ? undefined : before.all.get(key);
        const is = key === undefined ? undefined : after.all.get(key);

        if (!was || !is || goal.includes(is.drawn[0])) {
            return { x: 0, y: 0 };
        }

        const known = shifts.get(key!);

        if (known) {
            return known;
        }

        const [from, to] = [inPage(was, before), inPage(is, after)];
        const shift = {
            x: from.x - to.x,
            y: Math.max(-far, Math.min(far, from.y - to.y)),
        };
        shifts.set(key!, shift);

        return shift;
    };

    for (const [key, place] of after.all) {
        const { drawn, box, parent, isRow, holder } = place;

        if (goal.includes(drawn[0])) {
            continue;
        }

        const was = before.all.get(key);

        if (!was) {
            if (isRow) {
                if (before.sides.has('right')) {
                    starts.push(() =>
                        run(
                            drawn[0],
                            [
                                { opacity: 0 },
                                { opacity: 0, offset: 0.25 },
                                { opacity: 1 },
                            ],
                            { easing: 'linear' },
                        ),
                    );
                }
            } else if (isInSight(place) && isNew(key, place, before)) {
                const isBeside =
                    parent !== undefined && holder && isRowOf(holder);
                starts.push(() =>
                    drawn.forEach((element) =>
                        run(
                            element,
                            isBeside
                                ? [
                                      { opacity: 0, transform: 'scale(0.96)' },
                                      { opacity: 1, transform: 'scale(1)' },
                                  ]
                                : [
                                      {
                                          opacity: 0,
                                          clipPath: 'inset(-4px -4px 100%)',
                                      },
                                      {
                                          opacity: 1,
                                          clipPath: 'inset(-4px -4px -4px)',
                                      },
                                  ],
                        ),
                    ),
                );
            }

            continue;
        }

        if (!isInSight(was) && !isInSight(place) && !isRow) {
            continue;
        }

        if (isRow) {
            const y = was.box.top - box.top;

            if (Math.abs(y) >= 0.5) {
                starts.push(() =>
                    run(drawn[0], [
                        { transform: `translateY(${y}px)` },
                        { transform: 'none' },
                    ]),
                );
            }

            continue;
        }

        // The parent takes it along.
        const own = shiftOf(key);
        const along = shiftOf(parent);
        const x = own.x - along.x;
        const y = own.y - along.y;

        if (Math.hypot(x, y) * scale >= 0.5) {
            starts.push(() =>
                drawn.forEach((element) => {
                    if (key === over) {
                        element.style.position = 'relative';
                        element.style.zIndex = '1';
                    }

                    run(
                        element,
                        [
                            { transform: `translate(${x}px, ${y}px)` },
                            { transform: 'translate(0px, 0px)' },
                        ],
                        {
                            after: () => {
                                if (key === over) {
                                    element.style.position = '';
                                    element.style.zIndex = '';
                                }
                            },
                        },
                    );
                }),
            );
        }

        const taller = box.height / scale - was.box.height / before.page.scale;

        if (Math.abs(taller) > 0.5 && drawn.length === 1) {
            starts.push(growing(drawn[0], taller));
        }
    }

    if (!carried && scene.overlay) {
        const { overlay } = scene;

        for (const [key, place] of before.all) {
            const { drawn, holder, parent, isRow } = place;

            if (
                !isRow &&
                drawn.length === 1 &&
                !after.all.has(key) &&
                !drawn[0].isConnected &&
                isInSight(place) &&
                (parent === undefined || after.all.has(parent))
            ) {
                starts.push(() =>
                    leave(scene, overlay, drawn[0], holder, place.box, after),
                );
            }
        }
    }

    return starts;
}

/**
 * A block that has another height opens to it, or gives the room back: until what is under it arrives, its colour goes on below it.
 */
function growing(element: HTMLElement, taller: number): () => void {
    if (taller > 0) {
        return () =>
            run(element, [
                { clipPath: `inset(-24px -24px ${taller}px)` },
                { clipPath: 'inset(-24px -24px 0px)' },
            ]);
    }

    const { backgroundColor, boxShadow } = getComputedStyle(element);
    const own = boxShadow === 'none' ? '' : `, ${boxShadow}`;

    return isClear(backgroundColor)
        ? () => {}
        : () =>
              run(element, [
                  {
                      boxShadow: `0px ${-taller}px 0px 0px ${backgroundColor}${own}`,
                  },
                  { boxShadow: `0px 0px 0px 0px ${backgroundColor}${own}` },
              ]);
}

const isClear = (colour: string) =>
    /^transparent$|[,/] ?0\)$/.test(colour) || colour === '';

/** What one sees behind a block. */
export function backgroundOf(element: Element): string {
    for (
        let holder: Element | null = element;
        holder;
        holder = holder.parentElement
    ) {
        const { backgroundColor } = getComputedStyle(holder);

        if (!isClear(backgroundColor)) {
            return backgroundColor;
        }
    }

    return 'transparent';
}

/** A copy that is only looked at. */
export function copyOf(element: HTMLElement) {
    const copy = element.cloneNode(true) as HTMLElement;

    for (const inner of [copy, ...copy.querySelectorAll('[id]')]) {
        inner.removeAttribute('id');
    }

    copy.querySelectorAll('iframe, video, audio').forEach((inner) =>
        inner.remove(),
    );
    copy.inert = true;
    copy.ariaHidden = 'true';

    return copy;
}

/** Blocks drawn outside the page, with the colours, the size and the breakpoints that they have there. */
export function paint(
    page: HTMLElement,
    scale: number,
    drawn: HTMLElement[],
    holder: Element | null,
    { width, height }: { width: number; height: number },
) {
    const site = document.createElement('div');
    site.className =
        '@container absolute top-0 left-0 origin-top-left font-sans text-foreground';
    site.style.cssText = page.style.cssText;
    site.style.width = `${page.offsetWidth}px`;
    site.style.transform = `scale(${scale})`;
    const copies = drawn.map((element) => {
        const copy = copyOf(element);
        copy.style.margin = '0';

        if (drawn.length === 1) {
            copy.style.width = `${width / scale}px`;
            copy.style.maxWidth = 'none';
            copy.style.height = `${height / scale}px`;
        }

        for (const name of ['display', 'opacity', 'transition', 'translate']) {
            copy.style.removeProperty(name);
        }

        return copy;
    });
    // On a band everything has other colours.
    const around = document.createElement('div');
    around.className = holder?.closest('.band') ? 'band bg-transparent!' : '';
    around.append(...copies);
    site.append(around);

    return site;
}

/** A block that is gone closes at its old place, under the ones that come up. */
function leave(
    { page }: Scene,
    overlay: HTMLElement,
    element: HTMLElement,
    holder: Element | null,
    box: Box,
    after: Places,
) {
    const leaving = document.createElement('div');
    leaving.ariaHidden = 'true';
    leaving.className = 'pointer-events-none absolute overflow-hidden';
    leaving.style.cssText = `left:${box.left - after.page.left}px;top:${box.top - after.page.top}px;width:${box.width}px;height:${box.height}px`;
    leaving.append(paint(page, after.page.scale, [element], holder, box));
    overlay.prepend(leaving);
    run(
        leaving,
        [
            { opacity: 1, clipPath: 'inset(0px 0px 0%)' },
            { opacity: 0, clipPath: 'inset(0px 0px 100%)' },
        ],
        { after: () => leaving.remove() },
    );
}

/** The page itself: its scale, and the edges of its paper. */
function pageOf({ stage, page }: Scene, before: Places, after: Places): Starts {
    const { page: was } = before;
    const { page: is } = after;

    if (!isCarried(before, after) || was.width === 0) {
        return [];
    }

    const wider = is.width - was.width;

    return [
        // With all that lies over it: the frames stay on their blocks.
        () =>
            run(stage, [
                {
                    transformOrigin: '0 0',
                    transform: `translate(${was.left - is.left}px, ${was.top - is.top}px) scale(${was.scale / is.scale})`,
                },
                {
                    transformOrigin: '0 0',
                    transform: 'translate(0px, 0px) scale(1)',
                },
            ]),
        () => {
            if (wider > 0.5) {
                run(page, [
                    { clipPath: `inset(-4px ${wider}px -4px -4px)` },
                    { clipPath: 'inset(-4px)' },
                ]);
            } else if (wider < -0.5) {
                run(page, [
                    { boxShadow: `${-wider}px 0px 0px 0px var(--background)` },
                    { boxShadow: '0px 0px 0px 0px var(--background)' },
                ]);
            }
        },
    ];
}

/** The outlines and the bar hold on to their block all the way. */
function marksOf({ overlay }: Scene, before: Places, after: Places): Starts {
    const base = isCarried(before, after) ? before.page : after.page;
    const ratio = after.page.scale / base.scale;

    return [...after.marks].flatMap(([name, is]) => {
        const was = before.marks.get(name);
        const mark = overlay?.querySelector(`:scope > [data-part=${name}]`);

        if (!was || !mark) {
            return [];
        }

        const place = (box: Box, { left, top }: Base, by: number) => ({
            translate: `${(box.left - left) * by}px ${(box.top - top) * by}px`,
            // The bar has a size of its own.
            ...(name !== 'bar' && {
                width: `${box.width * by}px`,
                height: `${box.height * by}px`,
            }),
        });

        return [
            () =>
                run(mark, [place(was, base, ratio), place(is, after.page, 1)]),
        ];
    });
}

/**
 * The bars around the page. Each comes from its side of the window and goes back there. Meanwhile the canvas is under all of them,
 * so that the page is not cut at an edge that is not there yet.
 */
function sidesOf(scene: Scene, before: Places, after: Places): Starts {
    const { scroller } = scene;
    const app = appOf(scene);
    const starts: Starts = [];

    for (const [side, from] of Object.entries(away)) {
        const was = before.sides.get(side);
        const is = after.sides.get(side);

        if (is && !was) {
            starts.push(() =>
                run(is.element, [{ translate: from }, { translate: '0% 0%' }]),
            );
        } else if (was && !is) {
            starts.push(() => {
                const copy = copyOf(was.element);
                const { left, top, width, height } = was.box;
                copy.hidden = false;
                copy.style.cssText = `position:fixed;left:${left}px;top:${top}px;width:${width}px;height:${height}px;max-width:none`;
                delete copy.dataset.side;
                app.append(copy);
                scrolling(copy).forEach((inner, index) => {
                    inner.scrollTop = was.scrolled[index] ?? 0;
                });
                run(copy, [{ translate: '0% 0%' }, { translate: from }], {
                    after: () => copy.remove(),
                });
            });
        } else if (is && was && Math.abs(was.box.top - is.box.top) >= 0.5) {
            starts.push(() =>
                run(is.element, [
                    { translate: `0px ${was.box.top - is.box.top}px` },
                    { translate: '0px 0px' },
                ]),
            );
        }
    }

    if (starts.length === 0) {
        return [];
    }

    for (const [name, { element, box }] of after.slides) {
        const was = before.slides.get(name)?.box;
        // The zoom stands at the right, and its words change.
        const edge = ({ left, width }: Box) =>
            left + (name === 'end' ? width : 0);
        const by = was ? edge(was) - edge(box) : 0;

        if (Math.abs(by) >= 0.5) {
            starts.push(() =>
                run(element, [
                    { translate: `${by}px 0px` },
                    { translate: '0px 0px' },
                ]),
            );
        }
    }

    const window = app.getBoundingClientRect();
    const spread = (element: HTMLElement, isWide: boolean) => {
        const box = element.getBoundingClientRect();
        const style = getComputedStyle(element);
        const room = {
            Left: box.left - window.left,
            Right: window.right - box.right,
            ...(!isWide && {
                Top: box.top - window.top,
                Bottom: window.bottom - box.bottom,
            }),
        };

        return Object.entries(room).map(
            ([side, by]) =>
                [
                    element,
                    side,
                    by,
                    parseFloat(
                        style.getPropertyValue(`padding-${side.toLowerCase()}`),
                    ) || 0,
                ] as const,
        );
    };
    const spreads = [
        ...spread(scroller, false),
        ...(after.sides.has('bottom')
            ? spread(after.sides.get('bottom')!.element, true)
            : []),
    ];

    return [
        () => {
            for (const [element, side, by, padding] of spreads) {
                element.style.setProperty(
                    `margin-${side.toLowerCase()}`,
                    `${-by}px`,
                );
                element.style.setProperty(
                    `padding-${side.toLowerCase()}`,
                    `${padding + by}px`,
                );
            }

            run(app, [{ opacity: 1 }, { opacity: 1 }], {
                after: () =>
                    spreads.forEach(([element, side]) => {
                        element.style.removeProperty(
                            `margin-${side.toLowerCase()}`,
                        );
                        element.style.removeProperty(
                            `padding-${side.toLowerCase()}`,
                        );
                    }),
            });
        },
        ...starts,
    ];
}

/** The page as it is now, with the frames and the bar around its blocks. Of what is out of sight only the room stays. */
function echoOf({ scroller, page, overlay }: Scene, { page: was }: Places) {
    const view = scroller.getBoundingClientRect();
    const copy = copyOf(page);
    copy.style.transform = '';
    const blocks = [...page.querySelectorAll(`${HOLDER} > *`)];
    copy.querySelectorAll(`${HOLDER} > *`).forEach((block, index) => {
        const { top, bottom, height } = blocks[index].getBoundingClientRect();

        if (bottom < view.top || top > view.bottom) {
            const room = document.createElement('div');
            room.style.height = `${height / was.scale}px`;
            block.replaceWith(room);
        }
    });
    const echo = document.createElement('div');
    echo.ariaHidden = 'true';
    echo.className =
        'pointer-events-none absolute top-0 left-0 z-20 origin-top-left';
    echo.style.width = `${was.width}px`;
    echo.style.height = `${was.box.height / was.scale}px`;
    echo.append(copy);

    if (overlay) {
        const marks = copyOf(overlay);
        marks.style.cssText = `width:${was.box.width}px;height:${was.box.height}px;transform-origin:0 0;transform:scale(${1 / was.scale})`;
        echo.append(marks);
    }

    return echo;
}

function fadeEcho(
    { stage, page, overlay }: Scene,
    echo: HTMLElement,
    { page: was }: Places,
    { page: is }: Places,
) {
    echo.style.transform = `translate(${was.left - is.left}px, ${was.top - is.top}px) scale(${was.scale})`;
    stage.append(echo);
    const calm = isCalm();
    /** The part of a paper, in the pixels of a page. The rest is for its line. */
    const cut = (paper: Box, base: Places['page'], by = 4) => {
        const edge = (value: number) => `${value / base.scale - by}px`;

        return `inset(${edge(paper.top - base.top)} ${edge(base.box.left + base.box.width - paper.left - paper.width)} ${edge(base.box.top + base.box.height - paper.top - paper.height)} ${edge(paper.left - base.left)})`;
    };
    const isResized =
        !calm &&
        (Math.abs(was.box.width - is.box.width) > 0.5 ||
            Math.abs(was.left - is.left) > 0.5);
    run(
        echo,
        [
            {
                opacity: 1,
                ...(isResized && { clipPath: cut(was.box, was) }),
            },
            { opacity: 0, ...(isResized && { clipPath: cut(is.box, was) }) },
        ],
        {
            duration: calm ? time.fast : time.slow,
            easing: calm ? 'linear' : ease.out,
            after: () => echo.remove(),
        },
    );

    if (isResized) {
        run(page, [
            { clipPath: cut(was.box, is) },
            { clipPath: cut(is.box, is) },
        ]);

        if (overlay) {
            // The bar can stand out a little.
            const screen = { ...is, scale: 1 };
            run(overlay, [
                { clipPath: cut(was.box, screen) },
                { clipPath: cut(is.box, screen, 16) },
            ]);
        }
    }
}

/** What lies over the page fades when it goes. */
export function fadeOut(holder: Element, copy: HTMLElement, duration: number) {
    holder.append(copy);
    const fading = play(copy, [{ opacity: 1 }, { opacity: 0 }], {
        duration,
        easing: 'ease',
    });

    if (fading) {
        fading.onfinish = () => copy.remove();
    } else {
        copy.remove();
    }
}
