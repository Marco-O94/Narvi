import { useSyncExternalStore } from 'react';

/** The timing of everything that moves in the builder, in milliseconds. The curves are in app.css too. */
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
    mark();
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

/** The movements under way. The page is in its final state already, so each can be cut short, and "after" tidies up behind it. */
const running = new Map<Animation, (() => void) | undefined>();

/** Whether blocks are on their way: where they are now is not where they will be. */
export const isMoving = () => running.size > 0;

export function run(
    element: Element,
    frames: Keyframe[],
    {
        after,
        ...options
    }: KeyframeAnimationOptions & { after?: () => void } = {},
) {
    const animation = play(element, frames, {
        duration: time.slow,
        easing: ease.out,
        ...options,
    });

    if (!animation) {
        after?.();

        return;
    }

    running.set(animation, after);
    animation.onfinish = () => {
        if (running.delete(animation)) {
            after?.();
        }
    };
}

/** Everything at its end now, to be measured. */
export function settle() {
    for (const [animation, after] of running) {
        running.delete(animation);
        animation.cancel();
        after?.();
    }
}

/** For the movement written in CSS: see app.css. */
const mark = () =>
    document.documentElement.toggleAttribute('data-calm', isCalm());

/** While the builder is open the document says whether to move. */
export function watchCalm() {
    const media = window.matchMedia?.('(prefers-reduced-motion: reduce)');
    const update = () => {
        mark();
        listeners.forEach((listener) => listener());
    };
    mark();
    media?.addEventListener('change', update);

    return () => {
        media?.removeEventListener('change', update);
        document.documentElement.removeAttribute('data-calm');
    };
}
