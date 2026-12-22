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
}));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Form: () => null,
    useHttp: () => ({ submit: () => Promise.resolve(), processing: false }),
    useForm: (initial: Record<string, unknown>) => {
        // eslint-disable-next-line react-hooks/rules-of-hooks
        const [data, setData] = useState(initial);
        let transform = (value: Record<string, unknown>) => value;

        return {
            data,
            errors: {},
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
                onSuccess({ flash: state.flash });
            },
        };
    },
}));
vi.mock('@/components/blocks/preview', () => ({
    Preview: () => null,
    usePreview: () => ({ errors: {}, tree: [], failed: false, invalid: false }),
}));
vi.mock('@/routes/admin/pages', () => ({ index: () => '/admin/pages' }));
vi.mock('@/actions/App/Http/Controllers/Admin/PageController', () => ({
    default: { update: () => ({}), store: () => ({}) },
}));

afterEach(() => sent.mockClear());

function open(published: boolean) {
    const container = document.createElement('div');
    act(() =>
        createRoot(container).render(
            <Edit
                page={{
                    id: 1,
                    title: 'About',
                    path: '/about',
                    description: null,
                    share_image: null,
                    noindex: false,
                    blocks: [],
                    published,
                    revision: 3,
                }}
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

test('a save is based on the last answer, also when another tab took it', () => {
    const page = open(false);
    expect(page.save().revision).toBe(3);
    expect(page.save().revision).toBe(3);

    state.flash = { revision: 4 };
    page.save();
    expect(page.save().revision).toBe(4);
    state.flash = {};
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
