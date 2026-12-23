// @vitest-environment jsdom
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { expect, test, vi } from 'vite-plus/test';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';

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
