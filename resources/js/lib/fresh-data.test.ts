// @vitest-environment jsdom
import { beforeEach, expect, test, vi } from 'vite-plus/test';
import { keepDataFresh } from '@/lib/fresh-data';

type Visit = { preserveState: boolean; onFinish: () => void };

const { listeners, flushAll, visit } = vi.hoisted(() => ({
    listeners: {} as Record<string, (event: { detail: object }) => void>,
    flushAll: vi.fn(),
    visit: vi.fn<(url: string, options: Visit) => void>(),
}));

vi.mock('@inertiajs/react', () => ({
    router: {
        on: (name: string, listener: (typeof listeners)[string]) => {
            listeners[name] = listener;
        },
        flushAll,
        visit,
    },
}));

beforeEach(() => {
    vi.clearAllMocks();
    document.body.innerHTML = '<div id="app"></div>';
    keepDataFresh();
});

const finish = (method: string) =>
    listeners.finish({ detail: { visit: { method } } });
const navigate = (component: string, type: string) =>
    listeners.navigate({ detail: { page: { component }, type } });

test('after a save no screen opens as it was fetched before', () => {
    finish('get');
    expect(flushAll).not.toHaveBeenCalled();
    finish('put');
    expect(flushAll).toHaveBeenCalledTimes(1);
});

test('an editor that the Back button brings back is fetched again before anyone changes it', () => {
    const app = document.getElementById('app')!;

    for (const editor of [
        'admin/site',
        'admin/site-part',
        'admin/pages/edit',
    ]) {
        visit.mockClear();
        navigate(editor, 'history');
        expect(visit).toHaveBeenCalledTimes(1);
        const [url, options] = visit.mock.calls[0];
        expect(url).toBe(window.location.href);
        // With the state of the old screen, the old blocks would be saved on the new revision.
        expect(options.preserveState).toBe(false);
        expect(app.inert).toBe(true);
        options.onFinish();
        expect(app.inert).toBe(false);
    }
});

test('a screen that was just fetched, or that edits nothing, is left alone', () => {
    navigate('admin/site', 'visit');
    navigate('admin/site', 'initial');
    navigate('admin/pages/index', 'history');
    expect(visit).not.toHaveBeenCalled();
});
