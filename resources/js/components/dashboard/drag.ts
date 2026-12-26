import type { PointerEvent as ReactPointerEvent } from 'react';

/** So near to the top or the bottom of the window, in pixels, the page scrolls. Under the bars that stay at the top. */
const EDGE = 96;

/**
 * Drag a component by its grip into any [data-column], and drop it between the [data-card] there. builder/drag/item.ts moves an item
 * inside one list only. "onDrop" gets the column, and the position among the other cards of it.
 */
export function dragCard(
    { button, currentTarget, clientX, clientY }: ReactPointerEvent<HTMLElement>,
    onDrop: (column: string, index: number) => void,
) {
    if (button !== 0) {
        return;
    }

    const card = currentTarget.closest<HTMLElement>('[data-card]')!;
    const from = { x: clientX + window.scrollX, y: clientY + window.scrollY };
    let at = { x: clientX, y: clientY };
    let aim: { column: string; index: number } | null = null;
    let marked: HTMLElement | undefined;
    let request = 0;

    const mark = (element?: HTMLElement, side = '') => {
        if (marked !== element) {
            marked?.removeAttribute('data-aim');
        }

        marked = element;
        marked?.setAttribute('data-aim', side);
    };

    const draw = () => {
        const pace =
            Math.max(0, at.y - window.innerHeight + EDGE) -
            Math.max(0, EDGE - at.y);

        if (pace !== 0) {
            window.scrollBy(0, pace / 6);
        }

        card.style.translate = `${at.x + window.scrollX - from.x}px ${at.y + window.scrollY - from.y}px`;

        // The card itself lets the pointer through while it is dragged.
        const column = document
            .elementFromPoint(at.x, at.y)
            ?.closest<HTMLElement>('[data-column]');
        const others = [
            ...(column?.querySelectorAll<HTMLElement>('[data-card]') ?? []),
        ].filter((other) => other !== card);
        const under = others.findIndex((other) => {
            const { top, height } = other.getBoundingClientRect();

            return at.y < top + height / 2;
        });

        if (!column) {
            mark();
            aim = null;
        } else {
            const index = under < 0 ? others.length : under;
            mark(
                others[index] ?? others.at(-1) ?? column,
                index < others.length ? 'before' : 'after',
            );
            aim = { column: column.dataset.column!, index };
        }

        request = requestAnimationFrame(draw);
    };

    const all = new AbortController();
    const { signal } = all;
    const end = (isDropped: boolean) => {
        all.abort();
        cancelAnimationFrame(request);
        mark();
        card.style.translate = '';
        card.removeAttribute('data-dragged');

        if (isDropped && aim) {
            onDrop(aim.column, aim.index);
        }
    };

    card.setAttribute('data-dragged', '');
    request = requestAnimationFrame(draw);

    window.addEventListener(
        'pointermove',
        (event) => {
            at = { x: event.clientX, y: event.clientY };
        },
        { signal, passive: true },
    );
    window.addEventListener('pointerup', () => end(true), { signal });
    window.addEventListener('pointercancel', () => end(false), { signal });
    window.addEventListener('blur', () => end(false), { signal });
    window.addEventListener(
        'keydown',
        (event) => {
            // The layout must not change under the drag, and Escape is only for this.
            event.preventDefault();
            event.stopPropagation();

            if (event.key === 'Escape') {
                end(false);
            }
        },
        { signal, capture: true },
    );
}
