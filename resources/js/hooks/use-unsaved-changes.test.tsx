// @vitest-environment jsdom
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { expect, test, vi } from 'vite-plus/test';
import { reloadAnyway, useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import { watchTravel } from '@/lib/travel';

vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);

const router = vi.hoisted(() => ({
    before: null as ((event: object) => void) | null,
    visit: vi.fn(),
}));
vi.mock('@inertiajs/react', () => ({
    router: {
        visit: router.visit,
        on: (_: string, callback: (event: object) => void) => {
            router.before = callback;

            return () => (router.before = null);
        },
    },
}));

function Screen({ dirty }: { dirty: boolean }) {
    return useUnsavedChanges(dirty);
}

const stopped = (path: string, visit = {}) => {
    const preventDefault = vi.fn();
    router.before!({
        preventDefault,
        detail: {
            visit: {
                url: new URL(path, window.location.href),
                method: 'get',
                prefetch: false,
                ...visit,
            },
        },
    });

    return preventDefault.mock.calls.length > 0;
};

const button = (name: string) =>
    [...document.querySelectorAll('button')].find(
        (found) => found.textContent === name,
    );

test('leaving asks in a dialog only while there is something to lose', () => {
    const confirm = vi.spyOn(window, 'confirm');
    const root = createRoot(document.createElement('div'));

    act(() => root.render(<Screen dirty={false} />));
    expect(router.before).toBeNull();

    act(() => root.render(<Screen dirty />));
    expect(stopped('/admin', { method: 'put' })).toBe(false);
    expect(stopped('/admin', { prefetch: true })).toBe(false);
    expect(stopped(`${window.location.pathname}?page=2`)).toBe(false);
    expect(document.querySelector('[role="dialog"]')).toBeNull();

    act(() => expect(stopped('/admin')).toBe(true));
    expect(document.querySelector('[role="dialog"]')?.textContent).toContain(
        'Leave this screen?',
    );

    act(() => button('Stay')!.click());
    expect(document.querySelector('[role="dialog"]')).toBeNull();
    expect(router.visit).not.toHaveBeenCalled();

    act(() => expect(stopped('/admin')).toBe(true));
    act(() => button('Leave')!.click());
    expect(router.visit.mock.calls[0][0].pathname).toBe('/admin');
    // The visit that Leave starts goes through.
    expect(stopped('/admin')).toBe(false);
    expect(confirm).not.toHaveBeenCalled();

    act(() => root.render(<Screen dirty={false} />));
    expect(router.before).toBeNull();
});

test('Back and Forward ask too, and Leave goes where they went', () => {
    const navigation = Object.assign(new EventTarget(), {
        currentEntry: { index: 3 } as { index: number } | null,
    });
    vi.stubGlobal('navigation', navigation);
    // The one of jsdom is that of Safari.
    vi.spyOn(navigator, 'vendor', 'get').mockReturnValue('Google Inc.');
    const go = vi.spyOn(window.history, 'go').mockImplementation(() => {});
    const inertia = vi.fn();
    watchTravel();
    window.addEventListener('popstate', inertia);
    const root = createRoot(document.createElement('div'));

    const travel = (index: number, cancelable = true) =>
        act(() => {
            const goes = navigation.dispatchEvent(
                Object.assign(new Event('navigate', { cancelable }), {
                    navigationType: 'traverse',
                    destination: { index, sameDocument: true },
                }),
            );

            if (goes) {
                window.dispatchEvent(new PopStateEvent('popstate'));
            }
        });
    const dialog = () => document.querySelector('[role="dialog"]');

    act(() => root.render(<Screen dirty={false} />));
    travel(1);
    expect(inertia).toHaveBeenCalledOnce();

    act(() => root.render(<Screen dirty />));
    travel(1);
    expect(dialog()).not.toBeNull();
    act(() => button('Stay')!.click());
    expect(go).not.toHaveBeenCalled();

    // The browser does not let it be stopped twice in a row: it goes, and comes back before Inertia sees it.
    travel(1, false);
    expect(go).toHaveBeenLastCalledWith(2);
    travel(3, false);
    expect(inertia).toHaveBeenCalledOnce();
    expect(dialog()).not.toBeNull();

    act(() => button('Leave')!.click());
    expect(go).toHaveBeenLastCalledWith(-2);
    travel(1);
    expect(inertia).toHaveBeenCalledTimes(2);
    act(() => root.unmount());

    // Firefox may not say where it is: then it goes as it always did.
    navigation.currentEntry = null;
    const other = createRoot(document.createElement('div'));
    act(() => other.render(<Screen dirty />));
    travel(1);
    expect(inertia).toHaveBeenCalledTimes(3);
    expect(dialog()).toBeNull();

    act(() => other.unmount());
    window.removeEventListener('popstate', inertia);
    vi.unstubAllGlobals();
});

test('a reload that was chosen in the panel is not asked about again by the browser', () => {
    vi.useFakeTimers();
    const asks = () => {
        const event = new Event('beforeunload', { cancelable: true });
        window.dispatchEvent(event);

        return event.defaultPrevented;
    };
    const root = createRoot(document.createElement('div'));
    act(() => root.render(<Screen dirty />));
    expect(asks()).toBe(true);

    // jsdom cannot reload, and says so.
    const said = vi.spyOn(console, 'error').mockImplementation(() => {});
    reloadAnyway();
    expect(asks()).toBe(false);

    // The screen is still there: what is not saved is guarded again.
    vi.advanceTimersByTime(1000);
    expect(asks()).toBe(true);
    said.mockRestore();
    vi.useRealTimers();
    act(() => root.unmount());
});
