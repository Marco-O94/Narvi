import { beforeEach, expect, test, vi } from 'vite-plus/test';
import { showHttpErrors } from '@/lib/http-errors';

type Listener = (event: {
    detail: { response: { status: number; headers: Record<string, string> } };
    preventDefault: () => void;
}) => void;

const { listeners, error } = vi.hoisted(() => ({
    listeners: {} as Record<string, Listener>,
    error: vi.fn(),
}));

vi.mock('@inertiajs/react', () => ({
    router: {
        on: (name: string, listener: Listener) => {
            listeners[name] = listener;
        },
    },
}));
vi.mock('sonner', () => ({ toast: { error } }));

beforeEach(() => {
    vi.stubEnv('DEV', false);
    error.mockClear();
    showHttpErrors();
});

function answer(status: number, headers: Record<string, string> = {}) {
    const preventDefault = vi.fn();
    listeners.httpException({
        detail: { response: { status, headers } },
        preventDefault,
    });

    return preventDefault;
}

test('a change that the server refused leaves the screen as it is and says why', () => {
    expect(answer(419)).toHaveBeenCalled();
    expect(error.mock.calls[0][0]).toBe('This page has expired');

    answer(502);
    expect(error.mock.calls[1][0]).toBe('Something went wrong');

    answer(401);
    expect(error.mock.calls[2][0]).toBe('Your session has ended');

    // From PHP or from the web server in front of it.
    answer(413);
    expect(error.mock.calls[3][0]).toBe('The file is too large');
});

test('an error page of the application is shown like any other page', () => {
    expect(answer(404, { 'x-inertia': 'true' })).not.toHaveBeenCalled();
    expect(error).not.toHaveBeenCalled();
});
