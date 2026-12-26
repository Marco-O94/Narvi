// @vitest-environment jsdom
import { act, useState } from 'react';
import type { ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import type { Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, test, vi } from 'vite-plus/test';
import { changeOf } from '@/components/site/languages';
import Site from '@/pages/admin/site';

vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);
vi.stubGlobal('scrollTo', () => {});
vi.stubGlobal(
    'ResizeObserver',
    class {
        observe() {}
        unobserve() {}
        disconnect() {}
    },
);

const sent = vi.fn();
const answer = vi.hoisted(() => ({
    flash: {} as { revision?: number },
    errors: {} as Record<string, string>,
    /** What the server says of the revision, to who asks. */
    latest: { revision: 3, change: null } as object,
}));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Form: () => null,
    Link: ({ href, children }: { href: string; children: ReactNode }) => (
        <a href={href}>{children}</a>
    ),
    router: { on: () => () => {} },
    useHttp: () => ({
        submit: (_: unknown, on: { onSuccess: (found: object) => void }) => {
            on.onSuccess(answer.latest);

            return Promise.resolve();
        },
    }),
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
// The real one opens on a pointer, which jsdom does not have.
vi.mock('@/components/row-menu', () => ({
    RowMenu: ({ children }: { children: ReactNode }) => children,
}));
vi.mock('@/components/ui/dropdown-menu', () => ({
    DropdownMenuItem: ({
        children,
        onSelect,
    }: {
        children: ReactNode;
        onSelect: () => void;
    }) => (
        <button type="button" onClick={onSelect}>
            {children}
        </button>
    ),
}));
vi.mock('@/components/blocks/image-input', () => ({ ImageInput: () => null }));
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
vi.mock('@/routes/admin/site/part', () => ({
    edit: (part: string) => `/admin/site/${part}`,
}));
vi.mock('@/actions/App/Http/Controllers/Admin/SiteController', () => ({
    default: {
        update: () => ({}),
        revision: { url: () => '/admin/site/revision' },
    },
}));

let root: Root;
let screen: HTMLElement;

const button = (name: string) =>
    [...screen.querySelectorAll('button')].find(({ textContent }) =>
        textContent?.startsWith(name),
    );
const press = (name: string) => act(() => button(name)!.click());
const type = (id: string, text: string) => {
    const input = screen.querySelector<HTMLInputElement>(`#${id}`)!;
    Object.getOwnPropertyDescriptor(
        HTMLInputElement.prototype,
        'value',
    )!.set!.call(input, text);
    act(() => {
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });
};
const rename = (name: string) => type('name', name);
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
                    languages: {},
                    share_image: null,
                    discourage_search: false,
                    icon: null,
                    google_verification: null,
                    bing_verification: null,
                    allow_ai_search: true,
                    allow_ai_training: true,
                    person_publishes: false,
                    theme: { radius: 'md' } as never,
                    revision: 3,
                }}
                redirects={{} as never}
                history={[]}
                rendering={null}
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
    press('Theme');
    press('Round the corners');
    press('Redirects');
    expect(unsaved()).toBe(true);

    press('Save');
    expect(sent).toHaveBeenCalledExactlyOnceWith(
        // Not the header and the footer, which are saved by their own builder.
        {
            name: 'Oak & Co',
            description: '',
            language: 'en',
            languages: {},
            share_image: '',
            discourage_search: false,
            icon: '',
            google_verification: '',
            bing_verification: '',
            allow_ai_search: true,
            allow_ai_training: true,
            person_publishes: false,
            theme: { radius: 'lg' },
            revision: 3,
        },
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

test('a save sends only what changes of the other languages', () => {
    expect(
        changeOf(
            {
                de: { header: false, footer: false },
                en: { header: true, footer: true },
            },
            {
                en: { header: false, footer: true },
                fr: { header: false, footer: false },
            },
        ),
    ).toEqual({ de: null, en: { header: null }, fr: {} });

    type('new-language', 'it');
    press('Add');
    expect(screen.textContent).toContain('Italian');
    press('Save');
    expect(sent.mock.lastCall![0].languages).toEqual({ it: {} });
});

test('a language that comes back before it is saved, or that the site must keep, has its own header still', () => {
    const it = { header: true, footer: false };
    act(() => root.unmount());
    root = createRoot(screen);
    act(() =>
        root.render(
            <Site
                site={
                    {
                        name: 'Oak',
                        language: 'en',
                        languages: { it, de: { header: false, footer: true } },
                        revision: 3,
                    } as never
                }
                redirects={{} as never}
                history={[]}
                rendering={null}
                themeOptions={{} as never}
                defaultTheme={{} as never}
            />,
        ),
    );
    const removeItalian = () =>
        act(() => {
            const [remove] = [...screen.querySelectorAll('button')].filter(
                ({ textContent }) => textContent === 'Remove Italian',
            );
            remove.focus();
            remove.click();
        });
    const names = () =>
        [...screen.querySelectorAll('tbody th .font-medium')].map(
            ({ textContent }) => textContent,
        );

    removeItalian();
    expect(names()).toEqual(['German de']);
    expect(document.activeElement?.id).toBe('new-language');
    type('new-language', 'IT');
    press('Add');
    expect(unsaved()).toBe(false);
    press('Save');
    expect(sent.mock.lastCall![0].languages).toEqual({ it: {}, de: {} });

    removeItalian();
    answer.errors = { 'languages/it': 'The site must keep it.' };
    press('Save');
    expect(sent.mock.lastCall![0].languages).toEqual({ it: null, de: {} });
    expect(names()).toEqual(['Italian it', 'German de']);
    expect(screen.querySelector('tbody [role=alert]')?.textContent).toBe(
        'The site must keep it.',
    );
    expect(screen.querySelector('#new-language-error')).toBeNull();
    expect(unsaved()).toBe(false);

    expect(screen.textContent).toContain('Its own, header in Italian');
    press('Use the header of the site');
    expect(screen.textContent).toContain('That of the site, header in Italian');
});

test('a refused save opens the first section with an error and marks each one', () => {
    answer.errors = { description: 'Too long.', 'theme/radius': 'Unknown.' };
    press('Save');

    expect(current()).toBe('Themehas problems');
    expect(button('Search and sharing')!.textContent).toContain('has problems');
    expect(button('Identity')!.textContent).toBe('Identity');
    expect(window.location.hash).toBe('#theme');
});

test('an error goes away when its field changes, in the form and in the row of sections', () => {
    answer.errors = {
        name: 'The name field is required.',
        description: 'Too long.',
    };
    rename('');
    press('Save');
    expect(screen.querySelector('#name-error')?.textContent).toBe(
        'Write a name.',
    );

    rename('Oak');
    expect(screen.querySelector('#name-error')).toBeNull();
    expect(button('Identity')!.textContent).toBe('Identity');
    expect(button('Search and sharing')!.textContent).toContain('has problems');
    expect(screen.textContent).toContain('Not saved');

    press('Search and sharing');
    const description = screen.querySelector('textarea')!;
    Object.getOwnPropertyDescriptor(
        HTMLTextAreaElement.prototype,
        'value',
    )!.set!.call(description, 'Short');
    act(() => {
        description.dispatchEvent(new Event('input', { bubbles: true }));
    });
    expect(screen.textContent).not.toContain('Not saved');
});

test('a save whose answer another request took does not count as saved', () => {
    answer.flash = {};
    rename('Oak & Co');
    press('Save');
    expect(unsaved()).toBe(true);

    press('Save');
    expect(sent.mock.lastCall![0].revision).toBe(3);
});

test('a change by somebody else is said when the window is used again, and stays when the fields go back', () => {
    const use = () => act(() => void window.dispatchEvent(new Event('focus')));
    use();
    expect(screen.textContent).not.toContain('was changed');

    answer.latest = {
        revision: 5,
        change: {
            revision: 4,
            summary: 'theme changed',
            user: { id: 1, name: 'Ada' },
            token: 'claude',
            replaced_at: new Date().toISOString(),
        },
    };
    rename('Oak & Co');
    use();
    expect(screen.textContent).toContain('This site was changed');
    expect(screen.textContent).toContain(
        'Ada with the token “claude”, just now: theme changed.',
    );
    expect(screen.textContent).toContain('discards what you have not saved');

    // Nothing to lose any more, and the form is still behind.
    rename('Oak');
    expect(unsaved()).toBe(false);
    expect(screen.textContent).toContain('This site was changed');
    expect(screen.textContent).not.toContain('discards');
    expect(button('Reload')).toBeDefined();

    // The refusal of a save says the same, once.
    answer.errors = { revision: 'This site was changed after you opened it.' };
    press('Save');
    expect(screen.textContent!.split('This site was changed')).toHaveLength(2);
    expect(screen.querySelectorAll('[role=alert]')).toHaveLength(1);
});

test('the address opens a section', () => {
    act(() => root.unmount());
    window.location.hash = '#history';
    root = createRoot(screen);
    act(() =>
        root.render(
            <Site
                site={{ language: 'en', languages: {} } as never}
                redirects={{} as never}
                history={[]}
                rendering={null}
                themeOptions={{} as never}
                defaultTheme={{} as never}
            />,
        ),
    );

    expect(current()).toBe('History');
});

test('the header and the footer open in the builder', () => {
    expect(
        [...screen.querySelectorAll('nav a')].map((link) => [
            link.textContent,
            link.getAttribute('href'),
        ]),
    ).toEqual([
        ['Header', '/admin/site/header'],
        ['Footer', '/admin/site/footer'],
    ]);
});
