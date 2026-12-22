// @vitest-environment jsdom
import { act, useState } from 'react';
import { createRoot } from 'react-dom/client';
import type { Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, test, vi } from 'vite-plus/test';
import Site from '@/pages/admin/site';

vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);
vi.stubGlobal('scrollTo', () => {});

const sent = vi.fn();
const answer = vi.hoisted(() => ({
    flash: {} as { revision?: number },
    errors: {} as Record<string, string>,
}));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Form: () => null,
    Link: () => null,
    router: { on: () => () => {} },
    useForm: (initial: Record<string, unknown>) => {
        // eslint-disable-next-line react-hooks/rules-of-hooks
        const [data, setData] = useState(initial);
        // eslint-disable-next-line react-hooks/rules-of-hooks
        const [errors, setErrors] = useState({});
        let transform = (value: Record<string, unknown>) => value;

        return {
            data,
            errors,
            processing: false,
            setData: (name: string, value: unknown) =>
                setData((current) => ({ ...current, [name]: value })),
            transform: (callback: typeof transform) => {
                transform = callback;
            },
            submit: (
                _: unknown,
                {
                    onSuccess,
                    onError,
                }: {
                    onSuccess: (page: object) => void;
                    onError: (errors: object) => void;
                },
            ) => {
                sent(transform(data));
                setErrors(answer.errors);

                if (Object.keys(answer.errors).length > 0) {
                    onError(answer.errors);
                } else {
                    onSuccess({ flash: answer.flash });
                }
            },
        };
    },
}));
vi.mock('@/components/blocks/preview', async () => {
    const { useState } = await import('react');

    return {
        usePreview: () => {
            const [errors, report] = useState({});

            return {
                invalid: Object.keys(errors).length > 0,
                report: (checked: { errors: object }) => report(checked.errors),
            };
        },
    };
});
vi.mock('@/components/blocks/block-workspace', () => ({
    BlockWorkspace: ({
        title,
        onChange,
    }: {
        title: string;
        onChange: (blocks: object[]) => void;
    }) => <button onClick={() => onChange([{ id: 'a' }])}>Edit {title}</button>,
}));
vi.mock('@/components/share-image-field', () => ({
    ShareImageField: () => null,
}));
vi.mock('@/components/site/redirects', () => ({
    Redirects: () => 'All redirects',
}));
vi.mock('@/components/site/theme-editor', async () => {
    const { useState } = await import('react');

    return {
        useThemePreview: () => {
            const [errors, report] = useState({});

            return { invalid: Object.keys(errors).length > 0, report };
        },
        ThemeEditor: ({ onChange }: { onChange: (theme: object) => void }) => (
            <button type="button" onClick={() => onChange({ radius: 'lg' })}>
                Round the corners
            </button>
        ),
    };
});
vi.mock('@/routes/admin/site', () => ({ edit: () => '/admin/site' }));
vi.mock('@/actions/App/Http/Controllers/Admin/SiteController', () => ({
    default: { update: () => ({}) },
}));

let root: Root;
let screen: HTMLElement;

const button = (name: string) =>
    [...screen.querySelectorAll('button')].find(({ textContent }) =>
        textContent?.startsWith(name),
    );
const press = (name: string) => act(() => button(name)!.click());
const rename = (name: string) => {
    const input = screen.querySelector<HTMLInputElement>('#name')!;
    Object.getOwnPropertyDescriptor(
        HTMLInputElement.prototype,
        'value',
    )!.set!.call(input, name);
    act(() => {
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });
};
const current = () => screen.querySelector('[aria-current]')?.textContent;
const unsaved = () => screen.textContent?.includes('Unsaved changes');

beforeEach(() => {
    window.location.hash = '';
    answer.flash = { revision: 4 };
    answer.errors = {};
    sent.mockClear();
    screen = document.body.appendChild(document.createElement('div'));
    root = createRoot(screen);
    act(() =>
        root.render(
            <Site
                site={{
                    name: 'Oak',
                    description: null,
                    language: 'en',
                    share_image: null,
                    discourage_search: false,
                    header: [],
                    footer: [],
                    theme: { radius: 'md' } as never,
                    revision: 3,
                }}
                redirects={{} as never}
                history={[]}
                catalogue={[]}
                themeOptions={{} as never}
                defaultTheme={{} as never}
            />,
        ),
    );
});

afterEach(() => {
    act(() => root.unmount());
    screen.remove();
});

test('one save sends the changes of every section, also from one that is not on screen', () => {
    rename('Oak & Co');
    press('Header');
    press('Edit Header');
    press('Theme');
    press('Round the corners');
    press('Redirects');
    expect(unsaved()).toBe(true);

    press('Save');
    expect(sent).toHaveBeenCalledExactlyOnceWith(
        expect.objectContaining({
            name: 'Oak & Co',
            header: [{ id: 'a' }],
            footer: [],
            theme: { radius: 'lg' },
            revision: 3,
        }),
    );
    expect(unsaved()).toBe(false);
    // Redirects save on their own.
    expect(button('Save')).toBeUndefined();

    press('Identity');
    expect(screen.querySelector<HTMLInputElement>('#name')!.value).toBe(
        'Oak & Co',
    );
    press('Save');
    expect(sent.mock.lastCall![0].revision).toBe(4);
});

test('a refused save opens the first section with an error and marks each one', () => {
    answer.errors = { description: 'Too long.', 'footer/0/type': 'Unknown.' };
    press('Save');

    expect(current()).toBe('Footerhas problems');
    expect(button('Search and sharing')!.textContent).toContain('has problems');
    expect(button('Identity')!.textContent).toBe('Identity');
    expect(window.location.hash).toBe('#footer');
});

test('a save whose answer another request took does not count as saved', () => {
    answer.flash = {};
    rename('Oak & Co');
    press('Save');
    expect(unsaved()).toBe(true);

    press('Save');
    expect(sent.mock.lastCall![0].revision).toBe(3);
});

test('the address opens a section', () => {
    act(() => root.unmount());
    window.location.hash = '#footer';
    root = createRoot(screen);
    act(() =>
        root.render(
            <Site
                site={{ header: [], footer: [] } as never}
                redirects={{} as never}
                history={[]}
                catalogue={[]}
                themeOptions={{} as never}
                defaultTheme={{} as never}
            />,
        ),
    );

    expect(current()).toBe('Footer');
});
