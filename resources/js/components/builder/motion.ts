import { useSyncExternalStore } from 'react';
import { boxOf } from '@/components/builder/elements';
import type { Box, Elements } from '@/components/builder/elements';

/** The timing of everything that moves in the builder, in milliseconds. */
export const time = { fast: 140, base: 180, slow: 280 };

export const ease = {
    out: 'cubic-bezier(0.3, 0.6, 0.2, 1)',
    /** Goes a little too far, and comes back. */
    settle: 'cubic-bezier(0.3, 1.3, 0.5, 1)',
};

// Chosen in the builder. It holds until the panel is loaded again.
let chosen = false;
const listeners = new Set<() => void>();

/** Whether the system asks for less movement, for every site. */
export const isCalmSystem = () =>
    typeof window.matchMedia === 'function' &&
    window.matchMedia('(prefers-reduced-motion: reduce)').matches;

/** Who asked for less movement sees things fade, and nothing travels. */
export const isCalm = () => chosen || isCalmSystem();

export function setCalm(on: boolean) {
    chosen = on;
    // For the movement written in CSS: see app.css.
    document.documentElement.toggleAttribute('data-calm', on);
    listeners.forEach((listener) => listener());
}

export const useCalm = () =>
    useSyncExternalStore(
        (listener) => {
            listeners.add(listener);

            return () => void listeners.delete(listener);
        },
        isCalm,
        () => false,
    );

/**
 * Of the browser, and not of the motion package: it leaves no style behind on an element of React, and its end needs no
 * cleaning when a new one takes over.
 */
export const play = (
    element: Element,
    frames: Keyframe[],
    options: KeyframeAnimationOptions,
): Animation | undefined => element.animate?.(frames, options);

let still = 0;

/** Whether blocks are on their way: where they are now is not where they will be. */
export const isMoving = () => performance.now() < still;

/**
 * Change the page, and let each block that has another place because of it slide there from where it was. What is new grows in.
 */
export function flip(elements: Elements, change: () => void) {
    if (isCalm()) {
        change();

        return;
    }

    still = performance.now() + time.slow;

    const measure = () => {
        const boxes = new Map<string, { element: HTMLElement; box: Box }>();

        for (const id of elements.ids()) {
            const [element] = elements.of(id);
            const box = element && boxOf([element]);

            if (box) {
                boxes.set(id, { element, box });
            }
        }

        return boxes;
    };
    const before = measure();
    change();
    const after = measure();

    const shift = (id: string | undefined) => {
        const was = id === undefined ? undefined : before.get(id)?.box;
        const is = id === undefined ? undefined : after.get(id)?.box;

        return was && is
            ? { x: was.left - is.left, y: was.top - is.top }
            : { x: 0, y: 0 };
    };

    for (const [id, { element, box }] of after) {
        // The parent takes it along.
        const parent =
            element.parentElement?.closest<HTMLElement>('[data-block]')?.dataset
                .block;

        if (!before.has(id)) {
            if (parent === undefined || before.has(parent)) {
                appear(element);
            }

            continue;
        }

        const own = shift(id);
        const carried = shift(parent);
        const scale = box.width / (element.offsetWidth || box.width) || 1;
        const x = (own.x - carried.x) / scale;
        const y = (own.y - carried.y) / scale;

        if (
            (Math.abs(x) > 0.5 || Math.abs(y) > 0.5) &&
            box.top - own.y < window.innerHeight + 200 &&
            box.top + box.height > -200
        ) {
            play(
                element,
                [{ translate: `${x}px ${y}px` }, { translate: '0px 0px' }],
                { duration: time.base, easing: ease.out },
            );
        }
    }
}

/** Change the size of the page, and let it grow or shrink to it from what it was. */
export function resize(page: HTMLElement, change: () => void) {
    if (isCalm()) {
        change();

        return;
    }

    const was = page.getBoundingClientRect();
    still = performance.now() + time.base;
    change();
    const is = page.getBoundingClientRect();
    const to = page.style.transform;

    if (is.width === was.width && is.left === was.left) {
        return;
    }

    play(
        page,
        [
            {
                transform: `translate(${was.left - is.left}px, ${was.top - is.top}px) scale(${was.width / is.width}) ${to}`,
            },
            { transform: to },
        ],
        { duration: time.base, easing: ease.out },
    );
}

export const appear = (element: Element) =>
    play(
        element,
        isCalm()
            ? [{ opacity: 0 }, { opacity: 1 }]
            : [
                  { opacity: 0, scale: 0.92 },
                  { opacity: 1, scale: 1 },
              ],
        { duration: time.slow, easing: isCalm() ? 'linear' : ease.settle },
    );
