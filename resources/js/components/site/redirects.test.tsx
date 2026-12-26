// @vitest-environment jsdom
import { act } from 'react';
import type { KeyboardEventHandler, ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import type { Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, test, vi } from 'vite-plus/test';
import { Redirects } from '@/components/site/redirects';

const page = vi.hoisted(() => {
    vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe() {}
            unobserve() {}
            disconnect() {}
        },
    );

    return { url: '', replace: vi.fn() };
});

vi.mock('@inertiajs/react', () => ({
    usePage: () => page,
    router: { replace: page.replace },
    Link: ({ children }: { children: ReactNode }) => <a>{children}</a>,
    Form: ({
        onSuccess,
        onKeyDown,
        children,
    }: {
        onSuccess: () => void;
        onKeyDown: KeyboardEventHandler<HTMLFormElement>;
        children: (state: object) => ReactNode;
    }) => (
        <form
            noValidate
            onKeyDown={onKeyDown}
            onSubmit={(event) => {
                event.preventDefault();
                onSuccess();
            }}
        >
            {children({ errors: {}, processing: false })}
        </form>
    ),
}));
vi.mock('@/actions/App/Http/Controllers/Admin/SiteController', () => {
    const action = Object.assign(() => ({}), {
        form: () => ({}),
        url: () => '',
    });

    return { default: new Proxy({}, { get: () => action }) };
});

let root: Root;

beforeEach(() => page.replace.mockClear());
afterEach(() => act(() => root.unmount()));

const pathField = (url: string) => {
    page.url = url;
    root = createRoot(document.body.appendChild(document.createElement('div')));
    act(() =>
        root.render(
            <Redirects
                redirects={{
                    data: [],
                    from: null,
                    to: null,
                    total: 0,
                    search: '',
                    links: [],
                }}
            />,
        ),
    );

    return document.querySelector<HTMLInputElement>('[name=path]');
};

test('the form is closed until somebody opens it', () => {
    expect(pathField('/admin/site')).toBeNull();
});

test('an address opens the form with the old path in it', () => {
    expect(
        pathField('/admin/site?redirect_from=%2F100%2525%20wool%3F#redirects')
            ?.value,
    ).toBe('/100%25 wool?');
});

test('the old path leaves the address once its redirect is there', () => {
    const url = '/admin/site?redirects_page=2&redirect_from=%2Fold#redirects';
    window.history.replaceState(null, '', url);
    pathField(url);
    act(() =>
        document
            .querySelector<HTMLFormElement>('[role=dialog] form')!
            .requestSubmit(),
    );

    expect(document.querySelector('[name=path]')).toBeNull();
    expect(page.replace).toHaveBeenCalledWith(
        expect.objectContaining({
            url: '/admin/site?redirects_page=2#redirects',
        }),
    );
});

test('Enter sends the form also from the box, which only Space ticks', () => {
    pathField('/admin/site?redirect_from=%2Fold');
    const box = document.querySelector<HTMLElement>('[role=checkbox]')!;
    const press = (key: string) =>
        act(
            () =>
                void box.dispatchEvent(
                    new KeyboardEvent('keydown', {
                        key,
                        bubbles: true,
                        cancelable: true,
                    }),
                ),
        );

    press(' ');
    expect(document.querySelector('[name=path]')).not.toBeNull();
    press('Enter');
    expect(box.ariaChecked).toBe('false');
    expect(document.querySelector('[name=path]')).toBeNull();
});
