/** The part used here of the Navigation API of browsers, which the types of TypeScript 5 do not have. */
type Navigation = EventTarget & { currentEntry?: { index: number } | null };
type NavigateEvent = Event & {
    navigationType: 'push' | 'replace' | 'reload' | 'traverse';
    destination: { index: number; sameDocument: boolean };
};

/** Gets how many steps in the history, less than zero for Back, and says whether to stop them. */
type Guard = (steps: number) => boolean;
let guard: Guard | null = null;

/** Ask a screen before Back and Forward leave it for another screen of the panel. */
export function guardTravel(next: Guard) {
    guard = next;

    return () => {
        guard = null;
    };
}

/**
 * Call it before Inertia starts. Inertia has no event that stops Back and Forward, and Chrome calls the listeners of the window
 * in the order in which they were added.
 *
 * shortcut: Back leaves without asking where the browser does not say how far it goes. Those are Safari, which counts wrong and
 * loses its place after a stop, Firefox when Back or Forward opened the screen, and any browser without the Navigation API (before
 * Chrome 102 and Firefox 147). Try them again when they change.
 */
export function watchTravel() {
    const navigation = (globalThis as { navigation?: Navigation }).navigation;

    if (!navigation || navigator.vendor.startsWith('Apple')) {
        return;
    }

    let gone = 0;
    let isReturning = false;

    navigation.addEventListener('navigate', (event) => {
        const { navigationType, destination } = event as NavigateEvent;
        const at = navigation.currentEntry?.index;
        gone = 0;

        if (
            isReturning ||
            navigationType !== 'traverse' ||
            at === undefined ||
            destination.index < 0
        ) {
            return;
        }

        const steps = destination.index - at;

        if (event.cancelable) {
            if (guard?.(steps)) {
                event.preventDefault();
            }
        } else if (destination.sameDocument) {
            gone = steps;
        }
    });

    // Chrome lets a page stop Back only once after each click or key in it. The next time it goes, and this returns before
    // Inertia changes the screen.
    window.addEventListener(
        'popstate',
        (event) => {
            if (isReturning) {
                isReturning = false;
                event.stopImmediatePropagation();
            } else if (gone !== 0 && guard?.(gone)) {
                event.stopImmediatePropagation();
                isReturning = true;
                window.history.go(-gone);
            }
        },
        true,
    );
}
