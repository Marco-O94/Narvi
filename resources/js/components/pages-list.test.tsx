// @vitest-environment jsdom
import { act } from 'react';
import type { ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import { expect, test, vi } from 'vite-plus/test';
import Pages from '@/pages/admin/pages/index';

vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);

const visited = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ children }: { children: ReactNode }) => <a>{children}</a>,
    Form: () => null,
    router: {
        visit: (
            address: unknown,
            options: {
                data: { revision?: number };
                onError: (errors: object) => void;
            },
        ) => {
            visited(address, options.data);
            options.onError({
                revision: 'This page was changed.',
            });
        },
    },
}));
// The real one opens on a pointer, which jsdom does not have.
vi.mock('@/components/row-menu', () => ({
    RowMenu: ({ children }: { children: ReactNode }) => children,
}));
vi.mock('@/components/ui/dropdown-menu', () => ({
    DropdownMenu: ({ children }: { children: ReactNode }) => children,
    DropdownMenuTrigger: ({ children }: { children: ReactNode }) => children,
    DropdownMenuContent: ({ children }: { children: ReactNode }) => children,
    DropdownMenuGroup: ({ children }: { children: ReactNode }) => children,
    DropdownMenuLabel: ({ children }: { children: ReactNode }) => children,
    DropdownMenuSeparator: () => null,
    DropdownMenuItem: ({
        children,
        onSelect,
    }: {
        children: ReactNode;
        onSelect?: () => void;
    }) => <button onClick={onSelect}>{children}</button>,
}));
vi.mock('@/components/pagination', () => ({
    ListSearch: () => null,
    Pagination: () => null,
}));
vi.mock('@/routes/admin/pages', () => ({
    index: () => '',
    create: () => '',
    edit: () => '',
    trash: () => '',
}));

const version = (id: number, language: string, published = true) => ({
    id,
    title: `Page ${id}`,
    path: `/${id}`,
    language,
    published,
    proposed: false,
    revision: 2,
    updatedAt: '2026-12-22T00:00:00Z',
});

const show = (languages: string[], ...data: object[]) => {
    const container = document.createElement('div');
    act(() =>
        createRoot(container).render(
            <Pages
                pages={
                    { data, search: '', links: [] } as unknown as Parameters<
                        typeof Pages
                    >[0]['pages']
                }
                view="all"
                counts={{ all: data.length }}
                languages={languages}
                proposed={[]}
            />,
        ),
    );

    return {
        container,
        press: (name: string) =>
            act(() =>
                [...container.querySelectorAll('button')]
                    .find(
                        (button) =>
                            button.textContent === name ||
                            button.getAttribute('aria-label') === name,
                    )!
                    .click(),
            ),
    };
};
vi.mock('@/actions/App/Http/Controllers/Admin/PageController', () => {
    const action = (name: string) =>
        Object.assign((id: number) => `${name} ${id}`, { form: () => ({}) });

    return {
        default: {
            publish: action('publish'),
            unpublish: action('unpublish'),
            destroy: action('destroy'),
            translate: action('translate'),
        },
    };
});

test('a conflict in the list says that the same action works now', () => {
    const { container, press } = show(['en'], {
        ...version(1, 'en', false),
        versions: [],
    });

    expect(container.querySelector('[role=alert]')).toBeNull();
    press('Publish');
    expect(visited).toHaveBeenLastCalledWith('publish 1', { revision: 2 });
    expect(container.querySelector('[role=alert]')?.textContent).toBe(
        '“Page 1” is still a draftThis page was changed. The list is now up to date: check the page, then try again.',
    );
    expect(container.textContent).not.toContain('English');
});

test('each page has its languages beside it, and what is missing can be translated', () => {
    const { container, press } = show(
        ['en', 'it'],
        { ...version(1, 'en'), versions: [version(2, 'it', false)] },
        // Nobody wrote it in the language of the site.
        { ...version(3, 'it'), versions: [] },
    );
    const cells = [...container.querySelectorAll('tbody tr')].map((row) =>
        [...row.children].slice(0, 3).map(({ textContent }) => textContent),
    );
    expect(cells).toEqual([
        ['Page 1/1', 'Page 2/2Draft', 'Published'],
        ['Translate', 'Page 3/3', 'Published'],
    ]);

    // The draft that the menu of the first row publishes is the Italian one.
    press('Publish');
    expect(visited).toHaveBeenLastCalledWith('publish 2', { revision: 2 });
    press('Translate Page 3 into English');
    expect(visited).toHaveBeenLastCalledWith('translate 3', { language: 'en' });
});

test('many languages share one column', () => {
    const { container, press } = show(['en', 'it', 'de', 'fr'], {
        ...version(1, 'en'),
        versions: [version(2, 'it')],
    });
    expect(container.querySelectorAll('thead th')).toHaveLength(5);
    expect(container.textContent).toContain('2 of 4');
    press('Translate into German');
    expect(visited).toHaveBeenLastCalledWith('translate 1', { language: 'de' });
});
