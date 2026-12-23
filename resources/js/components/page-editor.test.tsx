// @vitest-environment jsdom
import { act, useState } from 'react';
import { createRoot } from 'react-dom/client';
import { afterEach, expect, test, vi } from 'vite-plus/test';
import Edit from '@/pages/admin/pages/edit';

vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);
vi.stubGlobal(
    'ResizeObserver',
    class {
        observe() {}
        unobserve() {}
        disconnect() {}
    },
);

const sent = vi.fn();
const visited = vi.fn();
const state = vi.hoisted(() => ({
    processing: false,
    flash: {} as { revision?: number },
    props: {} as object,
}));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Form: () => null,
    Link: () => null,
    usePage: () => ({ url: '/admin/pages/1/edit', props: {} }),
    router: { on: () => () => {} },
    useHttp: () => ({
        submit: () => Promise.resolve(),
        transform: () => {},
        cancel: () => {},
        processing: false,
    }),
    useForm: (initial: Record<string, unknown>) => {
        // eslint-disable-next-line react-hooks/rules-of-hooks
        const [data, setData] = useState(initial);
        let transform = (value: Record<string, unknown>) => value;

        return {
            data,
            errors: {},
            clearErrors: () => {},
            processing: state.processing,
            setData: (name: string, value: unknown) =>
                setData((current) => ({ ...current, [name]: value })),
            transform: (callback: typeof transform) => {
                transform = callback;
            },
            submit: (
                to: string,
                { onSuccess }: { onSuccess: (page: object) => void },
            ) => {
                visited(to);
                sent(transform(data));
                onSuccess({ flash: state.flash, props: state.props });
            },
        };
    },
}));
vi.mock('@/routes/admin/pages', () => ({
    // The routes of the panel read it.
    default: {},
    index: () => '/admin/pages',
    edit: () => '/admin/pages/1/edit',
    create: () => '/admin/pages/create',
}));
vi.mock('@/actions/App/Http/Controllers/Admin/PageController', () => ({
    default: {
        update: () => 'update',
        store: () => 'store',
        publish: () => 'publish',
        unpublish: { form: () => ({}) },
    },
}));

afterEach(() => {
    sent.mockClear();
    visited.mockClear();
    state.flash = {};
    state.props = {};
});

function open(published: boolean, isNew = false) {
    const container = document.createElement('div');
    act(() =>
        createRoot(container).render(
            <Edit
                page={
                    isNew
                        ? null
                        : {
                              id: 1,
                              title: 'About',
                              path: '/about',
                              description: null,
                              share_image: null,
                              noindex: false,
                              layout: 'template',
                              blocks: [],
                              published,
                              revision: 3,
                          }
                }
                history={[]}
                catalogue={[]}
                frame={{ header: [], footer: [] }}
                canEditSite
            />,
        ),
    );
    const button = (name: string) =>
        [...container.querySelectorAll('button')].find(
            ({ textContent }) => textContent?.trim() === name,
        )!;
    act(() => button('Page').click());

    return {
        container,
        button,
        offer: () => container.textContent?.includes('Redirect /about'),
        moveTo: (path: string) => {
            const input = container.querySelector<HTMLInputElement>('#path')!;
            Object.getOwnPropertyDescriptor(
                HTMLInputElement.prototype,
                'value',
            )!.set!.call(input, path);
            act(() => {
                input.dispatchEvent(new Event('input', { bubbles: true }));
            });
        },
        save: () => {
            act(() => button(published ? 'Save' : 'Save draft').click());

            return sent.mock.lastCall![0];
        },
    };
}

test('moving a published page offers to redirect its old path', () => {
    const page = open(true);
    expect(page.offer()).toBe(false);
    expect(page.save().keep_redirect).toBe(false);

    page.moveTo('/about-us');
    expect(page.offer()).toBe(true);
    expect(page.save()).toMatchObject({
        path: '/about-us',
        keep_redirect: true,
        revision: 3,
    });
});

test('a save is based on the last answer, and one whose answer another request took does not count as saved', () => {
    const page = open(false);
    page.moveTo('/about-us');
    // The page can be the one that someone else saved.
    state.props = { page: { revision: 7 } };
    expect(page.save().revision).toBe(3);
    expect(page.container.textContent).toContain('Unsaved changes');

    state.flash = { revision: 4 };
    expect(page.save().revision).toBe(3);
    expect(page.container.textContent).not.toContain('Unsaved changes');
    expect(page.save().revision).toBe(4);
});

test('a new page that has an id was saved, also when another request took the answer', () => {
    const page = open(false, true);
    page.moveTo('/about');
    page.save();
    expect(page.container.textContent).toContain('Unsaved changes');

    state.props = { page: { revision: 1 } };
    page.save();
    expect(page.container.textContent).not.toContain('Unsaved changes');
    expect(page.save().revision).toBe(1);
});

test('moving a draft offers nothing: visitors never saw it', () => {
    const page = open(false);
    page.moveTo('/about-us');

    expect(page.offer()).toBe(false);
    expect(page.save().keep_redirect).toBe(false);
});

test('the button keeps the focus while the page is saved, and a second press sends nothing', () => {
    state.processing = true;
    const page = open(false);
    const button = page.button('Save draft');
    expect(button.getAttribute('aria-disabled')).toBe('true');
    expect(button.disabled).toBe(false);

    act(() => button.click());
    act(() => {
        page.container
            .querySelector('form')!
            .dispatchEvent(
                new Event('submit', { bubbles: true, cancelable: true }),
            );
    });
    expect(sent).not.toHaveBeenCalled();
    state.processing = false;
});

test('a draft is published with what is on the screen, and the next save is based on that', () => {
    const page = open(false);
    document.body.append(page.container);
    const publish = () => act(() => page.button('Publish').click());

    page.moveTo('/about-us');
    // The save has no answer: then nothing is published either.
    publish();
    expect(visited.mock.calls).toEqual([['update']]);

    state.flash = { revision: 4 };
    publish();
    expect(visited.mock.calls.slice(1)).toEqual([['update'], ['publish']]);
    expect(sent.mock.calls.slice(1)).toMatchObject([
        [{ path: '/about-us', revision: 3 }],
        [{ revision: 4 }],
    ]);
    // The Publish button goes away once the page is published.
    expect(document.activeElement).toBe(page.button('Save draft'));
    page.container.remove();
    expect(page.container.textContent).not.toContain('Unsaved changes');

    // Without an answer, the revision of the page can be of a change that someone else made.
    state.flash = {};
    state.props = { page: { revision: 9 } };
    publish();
    expect(visited).toHaveBeenLastCalledWith('publish');
    expect(sent).toHaveBeenLastCalledWith({ revision: 4 });

    state.flash = { revision: 5 };
    publish();
    expect(sent).toHaveBeenLastCalledWith({ revision: 4 });
    expect(page.save().revision).toBe(5);
});

test('a new page is saved and published at once', () => {
    const page = open(false, true);
    page.moveTo('/about');
    state.props = { page: { id: 8, revision: 1 } };
    act(() => page.button('Publish').click());

    expect(visited.mock.calls).toEqual([['store'], ['publish']]);
    expect(sent).toHaveBeenLastCalledWith({ revision: 1 });
});
