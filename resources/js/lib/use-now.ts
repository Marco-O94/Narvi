import { useSyncExternalStore } from 'react';

let now = Date.now();
let timer: ReturnType<typeof setInterval> | undefined;
const listeners = new Set<() => void>();

function subscribe(listener: () => void) {
    listeners.add(listener);

    if (listeners.size === 1) {
        now = Date.now();
        timer = setInterval(() => {
            now = Date.now();
            listeners.forEach((notify) => notify());
        }, 1000);
    }

    return () => {
        listeners.delete(listener);

        if (listeners.size === 0) {
            clearInterval(timer);
        }
    };
}

/**
 * The one way for a block to know the time, in milliseconds, new at each second. Null on the server and in the first render in the
 * browser, so that both write the same HTML. Every block of the page shares one timer.
 */
export const useNow = (): number | null =>
    useSyncExternalStore(
        subscribe,
        () => now,
        () => null,
    );
