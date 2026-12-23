import type { PointerEvent as ReactPointerEvent } from 'react';
import { ease, isCalm, play, time } from '@/components/builder/motion';

/** So near to an end of the panel, in pixels, the list scrolls. */
const EDGE = 48;

/**
 * Drag an item of a list of the panel by its grip. The item stays in its list, and the others make room for it. "onDrop" gets
 * where it was and where it goes, and changes the list before it returns.
 */
export function dragItem(
    { button, currentTarget, clientY: start }: ReactPointerEvent<HTMLElement>,
    onDrop: (from: number, to: number) => void,
) {
    if (button !== 0) {
        return;
    }

    const item = currentTarget.closest<HTMLElement>('[data-item]')!;
    const list = item.parentElement!;
    const rowsNow = () =>
        [...list.children].filter(
            (row): row is HTMLElement =>
                row instanceof HTMLElement && row.hasAttribute('data-item'),
        );
    const { length } = rowsNow();

    // What is being written ends first: an emptied item goes then, and the press may be on another one than it was.
    if (document.activeElement instanceof HTMLElement) {
        document.activeElement.blur();
    }

    const rows = rowsNow();

    if (rows.length !== length) {
        return;
    }

    const from = rows.indexOf(item);
    const scroller = item.closest<HTMLElement>('.overflow-y-auto');
    const area = scroller?.getBoundingClientRect();
    // Read once: from here on the pointer moves without the layout.
    const rects = rows.map((row) => row.getBoundingClientRect());
    const top = scroller?.scrollTop ?? 0;
    const most = scroller ? scroller.scrollHeight - scroller.clientHeight : 0;
    // What the others leave or take: its height, and the space between two of them.
    const room =
        rects[from].height +
        (rects.length > 1 ? rects[1].top - rects[0].bottom : 0);
    let scroll = top;
    let y = start;
    let to = from;
    let request = 0;

    const draw = () => {
        const at = y + scroll - top;
        const by = Math.max(
            rects[0].top - rects[from].top - 8,
            Math.min(at - start, rects.at(-1)!.bottom - rects[from].bottom + 8),
        );
        item.style.translate = `0 ${by}px`;

        const under = rects.findIndex(({ bottom }) => at < bottom);
        const next = under < 0 ? rows.length - 1 : under;

        if (next !== to) {
            to = next;
            rows.forEach((row, index) => {
                if (row !== item) {
                    const shift =
                        index > from && index <= to
                            ? -room
                            : index < from && index >= to
                              ? room
                              : 0;
                    row.style.translate = shift ? `0 ${shift}px` : '';
                }
            });
        }
    };

    const roll = () => {
        request = 0;
        const pace = area
            ? Math.max(0, y - area.bottom + EDGE) -
              Math.max(0, area.top + EDGE - y)
            : 0;
        const next = Math.max(0, Math.min(most, scroll + pace / 4));

        if (next !== scroll) {
            scroll = next;
            scroller!.scrollTop = next;
            draw();
            request = requestAnimationFrame(roll);
        }
    };

    const all = new AbortController();
    const end = (isDropped: boolean) => {
        all.abort();
        cancelAnimationFrame(request);
        const were = rows.map((row) => row.getBoundingClientRect().top);

        for (const row of rows) {
            row.style.translate = '';
            row.style.transition = '';
        }

        item.removeAttribute('data-dragged');
        const order = rows.map((_, index) => index);

        if (isDropped && to !== from) {
            order.splice(to, 0, ...order.splice(from, 1));
            // The elements stay, and what they show moves from one to another.
            onDrop(from, to);
        }

        if (isCalm()) {
            return;
        }

        rows.map((row) => row.getBoundingClientRect().top).forEach(
            (now, index) => {
                const by = were[order[index]] - now;
                const isIt = order[index] === from;

                if (Math.abs(by) > 0.5) {
                    play(
                        rows[index],
                        [
                            {
                                translate: `0 ${by}px`,
                                zIndex: isIt ? 1 : 0,
                            },
                            { translate: '0 0', zIndex: isIt ? 1 : 0 },
                        ],
                        isIt
                            ? { duration: time.slow, easing: ease.settle }
                            : { duration: time.base, easing: ease.out },
                    );
                }
            },
        );
    };

    item.setAttribute('data-dragged', '');

    if (!isCalm()) {
        for (const row of rows) {
            if (row !== item) {
                row.style.transition = `translate ${time.base}ms ${ease.out}`;
            }
        }
    }

    const { signal } = all;
    window.addEventListener(
        'pointermove',
        (event) => {
            y = event.clientY;
            draw();
            request ||= requestAnimationFrame(roll);
        },
        { signal, passive: true },
    );
    scroller?.addEventListener(
        'scroll',
        () => {
            scroll = scroller.scrollTop;
            draw();
        },
        { signal, passive: true },
    );
    window.addEventListener('pointerup', () => end(true), { signal });
    window.addEventListener('pointercancel', () => end(false), { signal });
    window.addEventListener('blur', () => end(false), { signal });
    window.addEventListener(
        'keydown',
        (event) => {
            // The list must not change under the drag, and Escape is only for this.
            event.preventDefault();
            event.stopPropagation();

            if (event.key === 'Escape') {
                end(false);
            }
        },
        { signal, capture: true },
    );
}
