// @vitest-environment jsdom
import { dayIn } from '@/components/date-field.testing';
import { act } from 'react';
import type { ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import type { Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, test, vi } from 'vite-plus/test';
import { ModuleParts } from '@/components/builder/module-parts';
import Article from '@/pages/modules/articles/builder/article';
import type { ArticleProps } from '@/pages/modules/articles/builder/article';

const { sent, saving } = vi.hoisted(() => {
    vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe() {}
            unobserve() {}
            disconnect() {}
        },
    );
    vi.stubGlobal('matchMedia', () => ({
        matches: false,
        addEventListener() {},
        removeEventListener() {},
    }));

    return { sent: vi.fn(), saving: { onSuccess: () => {} } };
});

vi.mock('@inertiajs/react', () => ({
    Form: () => null,
    Link: ({ children }: { children: ReactNode }) => <a>{children}</a>,
    router: { on: () => () => {} },
    useForm: () => {
        let transform = () => ({});

        return {
            errors: {},
            processing: false,
            transform: (callback: typeof transform) => {
                transform = callback;
            },
            put: (address: string, options: { onSuccess: () => void }) => {
                sent(address, transform());
                saving.onSuccess = options.onSuccess;
            },
        };
    },
}));

const props: ArticleProps = {
    article: null,
    authors: [{ id: 1, name: 'Anna', picture: null }],
    categories: [
        { id: 7, name: 'Garden' },
        { id: 8, name: 'Water' },
    ],
    templateUrl: null,
    address: '/admin/articles/pages/3',
    authorsUrl: '/admin/articles/authors',
    categoriesUrl: '/admin/articles/categories',
};

const stored = {
    template: 'default' as const,
    author_id: 1,
    published_on: '2027-03-01',
    updated_on: null,
    reviewed_on: null,
    reviewer_id: null,
    sources: [],
    categories: [8],
    revision: 4,
};

let root: Root;
const onDirty = vi.fn();
const show = (changed: Partial<ArticleProps> = {}) =>
    act(async () =>
        root.render(<Article {...props} {...changed} onDirty={onDirty} />),
    );
const press = (name: string) =>
    act(async () =>
        [...document.querySelectorAll<HTMLElement>('button, label')]
            .find((element) => element.textContent?.trim() === name)!
            .click(),
    );
beforeEach(() => {
    const container = document.body.appendChild(document.createElement('div'));
    root = createRoot(container);
});

afterEach(async () => {
    await act(async () => root.unmount());
    document.body.innerHTML = '';
    vi.clearAllMocks();
});

test('what was changed stays when the fields are closed, and is saved on the revision that was read', async () => {
    await show({ article: stored });
    // Closed at first, as every group but the one with the title.
    await press('ArticleAnna, Water');
    expect(document.body.textContent).toContain(
        'LayoutTemplate of the siteAuthorAnnaPublishedMar 1, 2027CategoryWater',
    );
    await press('Edit the article');
    await press('Garden');
    expect(onDirty).toHaveBeenLastCalledWith(true);

    await act(async () =>
        document.activeElement!.dispatchEvent(
            new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }),
        ),
    );
    expect(document.body.textContent).toContain('that are not saved');
    // Also while the group is closed.
    await press('ArticleAnna, Water');
    expect(document.body.textContent).not.toContain('AuthorAnna');
    expect(document.body.textContent).toContain('that are not saved');
    await press('ArticleAnna, Water');

    // Somebody else changed it meanwhile: what is open here is still based on what it was.
    await show({ article: { ...stored, revision: 5 } });
    await press('Edit the article');
    await press('Save article');
    expect(sent).toHaveBeenCalledWith(props.address, {
        ...stored,
        categories: [7, 8],
        revision: 4,
    });
});

test('the question about an article that goes takes the place of its fields, and the focus comes back', async () => {
    await show({ article: stored });
    await press('ArticleAnna, Water');
    await press('Edit the article');
    await press('Not an article');
    const open = () => [
        ...document.querySelectorAll('[role="dialog"], [role="alertdialog"]'),
    ];
    await vi.waitFor(() => expect(open()).toHaveLength(1));
    expect(open()[0].textContent).toContain('Turn it back into a page?');
    expect(open()[0].textContent).toContain('needs a title of its own');
    // Radix moves the focus a moment after the fields are gone.
    await act(async () => new Promise((done) => setTimeout(done, 20)));
    expect(open()[0].contains(document.activeElement)).toBe(true);

    await act(async () =>
        document.activeElement!.dispatchEvent(
            new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }),
        ),
    );
    await vi.waitFor(() =>
        expect(document.activeElement?.textContent).toBe('Edit the article'),
    );
});

test('a page that becomes an article keeps its own layout, and an administrator finds the way to the template', async () => {
    await show({ templateUrl: '/admin/articles/template' });
    await press('ArticleNot an article');
    await press('Make it an article');
    expect(document.querySelector('#article-template')?.textContent).toBe(
        'Custom',
    );
    expect(document.body.textContent).toContain('Edit the template');
    await press('Save article');
    expect(sent).toHaveBeenCalledWith(
        props.address,
        expect.objectContaining({ template: 'custom', revision: 0 }),
    );
});

test('the choice of the layout is saved with the article', async () => {
    await show({ article: { ...stored, template: 'custom' } });
    await press('ArticleAnna, Water');
    await press('Edit the article');
    expect(document.body.textContent).not.toContain('Edit the template');
    const select = document.querySelector<HTMLSelectElement>(
        '#article-form select',
    )!;
    await act(async () => {
        select.value = 'default';
        select.dispatchEvent(new Event('change', { bubbles: true }));
    });
    await press('Save article');
    expect(sent).toHaveBeenCalledWith(props.address, stored);
});

test('the builder finds the part by the name that the module gives', async () => {
    await act(async () =>
        root.render(
            <ModuleParts
                parts={[
                    { name: 'articles/article', props },
                    { name: 'articles/nothing', props: {} },
                ]}
                onDirty={onDirty}
            />,
        ),
    );
    await vi.waitFor(() =>
        expect(document.querySelectorAll('h3')).toHaveLength(1),
    );
});

// Without a change, the new props take their place before the save says that it is done.
test.each([
    ['with a change', true],
    ['with nothing typed', false],
])('after a save %s it shows what the server stored', async (_, changes) => {
    await show();
    await press('ArticleNot an article');
    await press('Make it an article');

    if (changes) {
        await press('Water');
    }

    await press('Save article');
    await show({ article: { ...stored, author_id: null, revision: 1 } });
    await act(async () => saving.onSuccess());

    expect(onDirty).toHaveBeenLastCalledWith(false);
    expect(document.body.textContent).toContain(
        'AuthorNobody yetPublishedMar 1, 2027',
    );
    await press('Edit the article');
    expect(dayIn('article-published_on')).toBe('2027-03-01');
});
