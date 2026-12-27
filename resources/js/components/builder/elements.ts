/** Where the blocks are on the page. Not state: read it in effects and in the handlers of events, never while rendering. */
export function createElements() {
    const all = new Map<string, Set<HTMLElement>>();

    return {
        /** What marks the elements of a block, for observeUsing() of a Fragment ref. React tells it when they change. */
        mark(id: string, type: string) {
            return {
                observe(element: HTMLElement) {
                    element.dataset.block = id;
                    element.dataset.type = type;
                    all.set(id, (all.get(id) ?? new Set()).add(element));
                },
                unobserve(element: HTMLElement) {
                    const elements = all.get(id);
                    elements?.delete(element);

                    if (elements?.size === 0) {
                        all.delete(id);
                    }
                },
                disconnect() {},
            };
        },
        /** A block can draw several elements, or none. */
        of: (id: string): HTMLElement[] => [...(all.get(id) ?? [])],
        ids: () => [...all.keys()],
    };
}

export type Elements = ReturnType<typeof createElements>;

/** The block that an element belongs to. */
export const blockAt = (target: EventTarget | null) =>
    target instanceof Element
        ? target.closest<HTMLElement>('[data-block]')?.dataset.block
        : undefined;

/** The one that is shown: a block can hold a text once more, for a page of another width. The first when none is, as without a layout. */
export const shownOf = (texts: HTMLElement[]): HTMLElement | undefined =>
    texts.find((text) => text.getClientRects().length > 0) ?? texts[0];

/** Left and top in a window, or in the stage of the canvas. */
export type Box = { left: number; top: number; width: number; height: number };

/** The box around all the elements of a block. Undefined when nothing of it is shown, such as in a closed tab. */
export function boxOf(
    elements: Element[],
    origin = { left: 0, top: 0 },
): Box | undefined {
    const rects = elements
        .map((element) => element.getBoundingClientRect())
        .filter(({ width, height }) => width > 0 || height > 0);

    if (rects.length === 0) {
        return undefined;
    }

    const left = Math.min(...rects.map((rect) => rect.left));
    const top = Math.min(...rects.map((rect) => rect.top));

    return {
        left: left - origin.left,
        top: top - origin.top,
        width: Math.max(...rects.map((rect) => rect.right)) - left,
        height: Math.max(...rects.map((rect) => rect.bottom)) - top,
    };
}

/** Whether what an element holds stands beside each other. */
export function isRowOf(holder: Element) {
    const { display, flexDirection, gridTemplateColumns } =
        getComputedStyle(holder);

    return (
        (display.endsWith('flex') && flexDirection.startsWith('row')) ||
        (display.endsWith('grid') && gridTemplateColumns.split(' ').length > 1)
    );
}
