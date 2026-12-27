// @vitest-environment jsdom
import { act, useState } from 'react';
import type { ComponentProps, ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import type { Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, test, vi } from 'vite-plus/test';
import { changeOf } from '@/components/site/languages';
import { TooltipProvider } from '@/components/ui/tooltip';
import SiteScreen from '@/pages/admin/site';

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
const visit = vi.hoisted(() => vi.fn());
const answer = vi.hoisted(() => ({
    flash: {} as { revision?: number; section?: string },
    errors: {} as Record<string, string>,
    /** What the server says of the revision, to who asks. */
    latest: { revision: 3, change: null } as object,
}));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Form: () => null,
    Link: ({
        href,
        children,
        'aria-current': current,
    }: {
        href: string;
        children: ReactNode;
        'aria-current'?: 'page';
    }) => (
        <a href={href} aria-current={current}>
            {children}
        </a>
    ),
    router: { on: () => () => {}, visit },
    usePage: () => ({ flash: answer.flash }),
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
vi.mock('@/routes/admin/site/texts', () => ({
    edit: ({ query }: { query: { language: string } }) =>
        `/admin/site/texts?language=${query.language}`,
}));
vi.mock('@/actions/App/Http/Controllers/Admin/SiteController', () => ({
    default: {
        update: () => ({}),
        revision: { url: () => '/admin/site/revision' },
        restore: () => ({}),
    },
}));

/** As the panel shows it. */
const Site = (props: ComponentProps<typeof SiteScreen>) => (
    <TooltipProvider>
        <SiteScreen {...props} />
    </TooltipProvider>
);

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
/** Of what the drop-down of a language finds, the first one. */
const chooseLanguage = (id: string, text: string) => {
    type(id, text);
    act(() => screen.querySelector<HTMLElement>('[role=option]')!.click());
};
const lists = {
    texts: { it: { all: 5, translated: 2 }, de: { all: 0, translated: 0 } },
    redirects: {} as never,
    history: {
        data: [],
        links: [],
        from: null,
        to: null,
        total: 0,
        search: '',
        authors: [],
        filters: { from: '', to: '', by: '' },
    },
    crawlers: {
        allow_ai_search: ['PerplexityBot'],
        allow_ai_training: ['GPTBot', 'CCBot'],
    },
    rendering: null,
    fonts: null,
    themeOptions: {} as never,
    defaultTheme: {} as never,
};
const current = () => screen.querySelector('[aria-current]')?.textContent;
const unsaved = () => screen.textContent?.includes('Unsaved changes');

beforeEach(() => {
    window.history.replaceState(null, '', '/');
    answer.flash = { revision: 4 };
    answer.errors = {};
    sent.mockClear();
    visit.mockClear();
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
                    agents_send_markup: false,
                    agents_send_code: false,
                    runs_code_blocks: true,
                    theme: { radius: 'md' } as never,
                    revision: 3,
                }}
                {...lists}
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
            agents_send_markup: false,
            agents_send_code: false,
            runs_code_blocks: true,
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

    chooseLanguage('new-language', 'it');
    expect(screen.textContent).toContain('Italian added.');
    press('Save');
    expect(sent.mock.lastCall![0].languages).toEqual({ it: {} });

    // What the site has is no longer there to add.
    type('new-language', 'italian');
    expect(
        [...screen.querySelectorAll('[role=option]')].map(
            ({ textContent }) => textContent,
        ),
    ).toEqual(['Italian (Italy)it-IT', 'Italian (Switzerland)it-CH']);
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
                {...lists}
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

    // German has no text of the site to translate.
    expect(
        [...screen.querySelectorAll('a[href*=texts]')].map((link) => [
            link.getAttribute('href'),
            link.textContent,
        ]),
    ).toEqual([
        [
            '/admin/site/texts?language=it',
            '2 of 5 texts translated, header and footer in Italian',
        ],
    ]);

    removeItalian();
    expect(names()).toEqual(['German de']);
    expect(document.activeElement?.id).toBe('new-language');
    chooseLanguage('new-language', 'it');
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

test('a language from before the list is shown as it is and can be chosen again', () => {
    act(() => root.unmount());
    root = createRoot(screen);
    act(() =>
        root.render(
            <Site
                site={{ language: 'italiano', languages: {} } as never}
                {...lists}
            />,
        ),
    );
    const language = screen.querySelector<HTMLInputElement>('#language')!;
    expect(language.value).toBe('italiano');

    chooseLanguage('language', 'it');
    expect(language.value).toBe('Italian (it)');
    chooseLanguage('language', 'italiano');
    expect(language.value).toBe('italiano');
});

test('a language that the site has in other letters is not there to add again', () => {
    act(() => root.unmount());
    root = createRoot(screen);
    act(() =>
        root.render(
            <Site
                site={
                    {
                        language: 'en-gb',
                        languages: {
                            'pt-br': { header: false, footer: false },
                        },
                    } as never
                }
                {...lists}
            />,
        ),
    );

    type('new-language', 'en-gb');
    expect(screen.querySelector('[role=option]')).toBeNull();
    type('new-language', 'pt-br');
    expect(screen.querySelector('[role=option]')).toBeNull();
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

const openAt = (hash: string) => {
    act(() => root.unmount());
    window.history.replaceState(null, '', hash);
    root = createRoot(screen);
    act(() =>
        root.render(
            <Site
                site={{ language: 'en', languages: {} } as never}
                {...lists}
            />,
        ),
    );
};

test('a restore opens the section of what it brought back', () => {
    answer.flash = { section: 'allow_ai_training' };
    openAt('/admin/site');
    expect(current()).toBe('Search and sharing');
    act(() =>
        screen
            .querySelector<HTMLElement>(
                '[aria-label="About Let the content train AI models"]',
            )!
            .focus(),
    );
    expect(document.querySelector('[role=tooltip]')!.textContent).toBe(
        'Asked in /robots.txt: GPTBot, CCBot.',
    );

    // Of what no section holds.
    answer.flash = { section: 'history' };
    openAt('/admin/site');
    expect(current()).toBe('History');
});

test('the address opens a section', () => {
    openAt('#history');
    expect(current()).toBe('History');
    expect(visit).not.toHaveBeenCalled();
});

test('the address of the header or of the footer leads to its builder', () => {
    openAt('#footer');
    expect(visit).toHaveBeenCalledExactlyOnceWith('/admin/site/footer', {
        // Or Back would lead here again.
        replace: true,
    });
    expect(current()).toBe('Footer opens the Builder');
    expect(screen.querySelector('#name')).toBeNull();
});

test('an address typed by hand opens its section', async () => {
    const typeAddress = (hash: string) =>
        act(
            () =>
                new Promise((done) => {
                    window.addEventListener('hashchange', done, { once: true });
                    window.location.hash = hash;
                }),
        );

    await typeAddress('#redirects');
    expect(current()).toBe('Redirects');

    await typeAddress('#nothing');
    expect(current()).toBe('Redirects');

    await typeAddress('#header');
    expect(visit).toHaveBeenCalledExactlyOnceWith('/admin/site/header');
    // Where Back leads, and where somebody is who stays because of what is not saved.
    expect(window.location.hash).toBe('#redirects');
    expect(current()).toBe('Redirects');
});
