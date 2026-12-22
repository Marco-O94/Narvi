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
const state = vi.hoisted(() => ({
    processing: false,
    flash: {} as { revision?: number },
    props: {} as object,
}));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Form: () => null,
    router: { on: () => () => {} },
    useHttp: () => ({ submit: () => Promise.resolve(), processing: false }),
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
                _: unknown,
                { onSuccess }: { onSuccess: (page: object) => void },
            ) => {
                sent(transform(data));
                onSuccess({ flash: state.flash, props: state.props });
            },
        };
    },
}));
vi.mock('@/components/blocks/preview', () => ({
    Preview: () => null,
    usePreview: () => ({ errors: {}, tree: [], failed: false, invalid: false }),
}));
vi.mock('@/routes/admin/pages', () => ({
    index: () => '/admin/pages',
    edit: () => '/admin/pages/1/edit',
    create: () => '/admin/pages/create',
}));
vi.mock('@/actions/App/Http/Controllers/Admin/PageController', () => ({
    default: { update: () => ({}), store: () => ({}), publish: () => ({}) },
}));

afterEach(() => {
    sent.mockClear();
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
                              blocks: [],
                              published,
                              revision: 3,
                          }
                }
                history={[]}
                catalogue={[]}
            />,
        ),
    );

    return {
        container,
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
            act(() => {
                container.querySelector('form')!.dispatchEvent(
                    new Event('submit', {
                        bubbles: true,
                        cancelable: true,
                    }),
                );
            });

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
    const button = page.container.querySelector<HTMLButtonElement>(
        'button[aria-disabled="true"]',
    );
    expect(button?.textContent).toBe('Save');
    expect(button?.disabled).toBe(false);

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

test('a draft is published from what is saved, and the next save is based on that', () => {
    const page = open(false);
    const publish = () =>
        [...page.container.querySelectorAll('button')].find(
            ({ textContent }) => textContent === 'Publish',
        )!;

    page.moveTo('/about-us');
    expect(page.container.textContent).toContain('Unsaved changes');
    act(() => publish().click());
    expect(sent).not.toHaveBeenCalled();

    state.flash = { revision: 4 };
    page.save();
    expect(page.container.textContent).not.toContain('Unsaved changes');

    // Without an answer, the revision of the page can be of a change that someone else made.
    state.flash = {};
    state.props = { page: { revision: 9 } };
    act(() => publish().click());
    expect(sent).toHaveBeenLastCalledWith({ revision: 4 });

    state.flash = { revision: 5 };
    act(() => publish().click());
    expect(sent).toHaveBeenLastCalledWith({ revision: 4 });
    expect(page.save().revision).toBe(5);
});
