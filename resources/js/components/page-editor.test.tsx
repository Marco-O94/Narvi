// @vitest-environment jsdom
import { act, useState } from 'react';
import { createRoot } from 'react-dom/client';
import { afterEach, expect, test, vi } from 'vite-plus/test';
import { TooltipProvider } from '@/components/ui/tooltip';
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
const went = vi.fn();
const state = vi.hoisted(() => ({
    processing: false,
    flash: {} as { revision?: number },
    props: {} as object,
    errors: {} as Record<string, string>,
}));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Form: () => null,
    Link: () => null,
    usePage: () => ({ url: '/admin/pages/1/edit', props: {}, flash: {} }),
    router: {
        on: () => () => {},
        visit: (...visit: unknown[]) => went(...visit),
    },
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
            errors: state.errors,
            clearErrors: () => {},
            processing: state.processing,
            setData: (name: string, value: unknown) =>
                setData((current) => ({ ...current, [name]: value })),
            transform: (callback: typeof transform) => {
                transform = callback;
            },
            submit: (
                to: string,
                {
                    onSuccess,
                    onError,
                }: {
                    onSuccess: (page: object) => void;
                    onError: (errors: object) => void;
                },
            ) => {
                visited(to);
                sent(transform(data));

                if (Object.keys(state.errors).length > 0) {
                    onError(state.errors);

                    return;
                }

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
        translate: (id: number) => `translate ${id}`,
        publish: () => 'publish',
        unpublish: { form: () => ({}) },
        revision: { url: () => '/revision' },
    },
}));

afterEach(() => {
    sent.mockClear();
    visited.mockClear();
    state.flash = {};
    state.props = {};
    state.errors = {};
});

/** The page is in Italian, with a version in English. */
const translated = {
    language: 'it',
    versions: [{ id: 2, path: '/en/about', language: 'en', published: false }],
};

function open(published: boolean, isNew = false, languages = ['it']) {
    const container = document.createElement('div');
    act(() =>
        createRoot(container).render(
            <TooltipProvider>
                <Edit
                    page={
                        isNew
                            ? null
                            : {
                                  id: 1,
                                  title: 'About',
                                  path: '/about',
                                  description: null,
                                  seo_title: null,
                                  share_image: null,
                                  noindex: false,
                                  layout: 'template',
                                  appearance: 'auto',
                                  blocks: [],
                                  published,
                                  revision: 3,
                                  ...(languages.length > 1 && translated),
                              }
                    }
                    history={null}
                    catalogue={[]}
                    frame={{ header: [], footer: [] }}
                    site={{
                        url: 'https://oak.example',
                        name: 'Oak',
                        description: 'Tables made to last.',
                        share_image: null,
                        discourage_search: false,
                        languages,
                    }}
                    canEditSite
                />
            </TooltipProvider>,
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
        group: (title: string) =>
            [...container.querySelectorAll('h3 > button')].find((button) =>
                button.textContent?.startsWith(title),
            ) as HTMLButtonElement,
        offer: () => container.textContent?.includes('Redirect /about'),
        write: (id: string, text: string) => {
            const input = container.querySelector<HTMLInputElement>(`#${id}`)!;
            Object.getOwnPropertyDescriptor(
                HTMLInputElement.prototype,
                'value',
            )!.set!.call(input, text);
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

    page.write('path', '/about-us');
    expect(page.offer()).toBe(true);
    expect(page.save()).toMatchObject({
        path: '/about-us',
        keep_redirect: true,
        revision: 3,
    });
});

test('a save is based on the last answer, and one whose answer another request took does not count as saved', () => {
    const page = open(false);
    page.write('path', '/about-us');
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
    page.write('path', '/about');
    page.save();
    expect(page.container.textContent).toContain('Unsaved changes');

    state.props = { page: { revision: 1 } };
    page.save();
    expect(page.container.textContent).not.toContain('Unsaved changes');
    expect(page.save().revision).toBe(1);
});

test('moving a draft offers nothing: visitors never saw it', () => {
    const page = open(false);
    page.write('path', '/about-us');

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

    page.write('path', '/about-us');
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
    page.write('path', '/about');
    state.props = { page: { id: 8, revision: 1 } };
    act(() => page.button('Publish').click());

    expect(visited.mock.calls).toEqual([['store'], ['publish']]);
    expect(sent).toHaveBeenLastCalledWith({ revision: 1 });
});

test('the preview shows the title that the public site gives to search engines and to a shared link', () => {
    const { container, button, group, write } = open(false);
    act(() => group('Search and sharing').click());
    const titles = () =>
        ['In search', 'When shared'].map((name) => {
            act(() => button(name).click());

            return container.querySelector('[role=group] ~ * p.font-medium')
                ?.textContent;
        });

    expect(titles()).toEqual(['About · Oak', 'About']);
    expect(container.textContent).toContain('oak.example/about');
    expect(container.textContent).toContain('Tables made to last.');

    write('seo-title', 'Who makes our tables');
    expect(titles()).toEqual(['Who makes our tables', 'Who makes our tables']);
    // Only for one that is cut.
    expect(container.textContent).not.toContain('of about 60');
    write('seo-title', 'a'.repeat(72));
    expect(container.textContent).toContain('72 characters of about 60');
});

test('a site with one language says nothing of it, and one with more shows the versions of the page', () => {
    const one = open(false);
    expect(one.container.querySelector('#language')).toBeNull();
    expect(JSON.parse(JSON.stringify(one.save()))).not.toHaveProperty(
        'language',
    );

    const { container, button, group, write, save } = open(false, false, [
        'it',
        'en',
        'de',
    ]);
    expect(group('Languages').textContent).toContain('Italian, English');
    act(() => group('Languages').click());
    expect(container.textContent).toContain('EnglishDraft');
    act(() => button('Translate into German').click());
    expect(went).toHaveBeenCalledWith(
        'translate 1',
        expect.objectContaining({ data: { language: 'de' } }),
    );

    // The version may have moved since: only a change of the group is sent.
    expect(save()).toMatchObject({ language: 'it', translation_of: undefined });
    act(() => button('Change the language or link a translation').click());
    write('translation-of', '');
    expect(button('Translate into German').ariaDisabled).toBe('true');
    expect(save()).toMatchObject({ language: 'it', translation_of: '' });
});

/** Opens the languages of the page and chooses one. */
function speak(page: ReturnType<typeof open>, name: string) {
    const field = () => page.container.querySelector<HTMLElement>('#language');

    if (page.group('Languages').ariaExpanded !== 'true') {
        act(() => page.group('Languages').click());
    }

    if (!field()) {
        act(() =>
            page.button('Change the language or link a translation').click(),
        );
    }

    act(() => field()!.click());
    act(() =>
        [...page.container.querySelectorAll<HTMLElement>('[role=option]')]
            .find(({ textContent }) => textContent?.startsWith(name))!
            .click(),
    );
}

test('a page in another language gets the path under its tag, and one that somebody wrote stays until they ask', () => {
    const languages = ['it', 'en', 'pt-BR'];
    const fresh = open(false, true, languages);
    speak(fresh, 'English');
    expect(fresh.save()).toMatchObject({ language: 'en', path: '/en' });
    expect(fresh.container.textContent).toContain('The path is now /en.');
    speak(fresh, 'Brazilian Portuguese');
    expect(fresh.save()).toMatchObject({ language: 'pt-BR', path: '/pt-br' });
    speak(fresh, 'Italian');
    expect(fresh.save()).toMatchObject({ language: 'it', path: '/' });

    fresh.write('path', '/chi-siamo');
    speak(fresh, 'English');
    expect(fresh.save()).toMatchObject({ language: 'en', path: '/chi-siamo' });
    expect(fresh.container.textContent).toContain('usually at /en/chi-siamo.');
    document.body.append(fresh.container);
    act(() => fresh.button('Use this path').click());
    // The button goes away.
    expect(document.activeElement?.id).toBe('language');
    fresh.container.remove();
    expect(fresh.save().path).toBe('/en/chi-siamo');
    expect(fresh.button('Use this path')).toBeUndefined();

    // Visitors know the path of a public page, so it is asked whether it leads to the new one.
    const stored = open(true, false, languages);
    expect(stored.offer()).toBe(false);
    speak(stored, 'Brazilian Portuguese');
    expect(stored.offer()).toBe(true);
    expect(stored.save()).toMatchObject({
        path: '/pt-br/about',
        keep_redirect: true,
    });
    speak(stored, 'Italian');
    expect(stored.save().path).toBe('/about');
});

test('every part of the Page tab has a title with its icon, and only the first one starts open', () => {
    const { container, group } = open(false);
    const titles = [...container.querySelectorAll('h3 > button')];

    expect(titles.map((title) => title.ariaExpanded)).toEqual([
        'true',
        'false',
        'false',
    ]);
    expect(titles.every((title) => title.querySelector('svg'))).toBe(true);
    expect(titles[0].textContent).toContain('General');

    act(() => group('General').click());
    expect(container.querySelector('#title')).toBeNull();
    // Closed it says where the page is.
    expect(group('General').textContent).toContain('/about');
});

test('what the person wants of the agent goes into the sentence to copy, and stays when it is closed', () => {
    const { container, button } = open(false);
    act(() => button('Ask an agent').click());
    const [wish, sentence] = container.querySelectorAll<HTMLTextAreaElement>(
        '[role=dialog] textarea',
    );
    expect(sentence.value).toBe(
        'On my Narvi site, change the page at /about (id 1):',
    );

    Object.getOwnPropertyDescriptor(
        HTMLTextAreaElement.prototype,
        'value',
    )!.set!.call(wish, 'a shorter title ');
    act(() => {
        wish.dispatchEvent(new Event('input', { bubbles: true }));
    });
    expect(sentence.value).toBe(
        'On my Narvi site, change the page at /about (id 1): a shorter title',
    );

    act(() => button('Ask an agent').click());
    expect(container.querySelector('[role=dialog]')).toBeNull();
    act(() => button('Ask an agent').click());
    expect(
        container.querySelector<HTMLTextAreaElement>('[role=dialog] textarea')
            ?.value,
    ).toBe('a shorter title ');
});

test('a group with something to fix opens when the save is refused, and stays as whoever closes it wants', () => {
    const { container, group, save } = open(false);
    const field = () => container.querySelector('#description');
    expect(field()).toBeNull();

    state.errors = { description: 'It is too long.' };
    save();
    expect(field()).not.toBeNull();
    expect(container.querySelector('#layout')).toBeNull();
    expect(container.textContent).toContain('It is too long.');

    act(() => group('Search and sharing').click());
    expect(field()).toBeNull();
    expect(group('Search and sharing').textContent).toContain('has problems');
});

test('a refused save of a public page says how to keep it unfinished, and one that is behind offers a reload once', () => {
    const { container, button, save, write } = open(true);
    state.errors = {
        'blocks/0/props/text': 'The string must not be empty',
        blocks: 'The page is public, so visitors would see this at once. Fix the violations.',
    };
    save();
    expect(container.textContent).toContain(
        'then save again. The page is public: to save it unfinished, unpublish it first.',
    );

    state.errors = { revision: 'This page was changed after you opened it.' };
    save();
    // The form of Inertia would draw again by itself.
    write('path', '/about-us');
    expect(button('Reload')).toBeDefined();
    expect(container.textContent).toContain('discards what you have not saved');
});

test('the bar has the same buttons in the same order for a new page, a draft and a public one', () => {
    const tools = (published: boolean, isNew = false) => {
        const names = [
            ...open(published, isNew).container.querySelectorAll(
                '[aria-label=Builder] button',
            ),
        ].map((button) => button.ariaLabel ?? button.textContent.trim());

        // From the first of the tools to the one before those that save.
        return names.slice(
            names.indexOf('Undo'),
            names.indexOf('Keyboard shortcuts') + 1,
        );
    };

    expect(tools(true)).toEqual([
        'Undo',
        'Redo',
        'Changes to undo',
        'History',
        'Checks0 nothing to fix',
        'Ask an agent',
        'Preview',
        'Keyboard shortcuts',
    ]);
    expect(tools(false)).toEqual(tools(true));
    expect(tools(false, true)).toEqual(tools(true));
});
