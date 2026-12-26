// @vitest-environment jsdom
import { act } from 'react';
import type { ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import { expect, test, vi } from 'vite-plus/test';
import Pages from '@/pages/admin/pages/index';

vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);

const visited = vi.hoisted(() => vi.fn());
/** Why the server refuses every action. */
const refusal = vi.hoisted(() => ({
    errors: { revision: 'This page was changed.' } as Record<string, string>,
}));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ children, href }: { children: ReactNode; href: unknown }) => (
        <a data-to={JSON.stringify(href)}>{children}</a>
    ),
    Form: () => null,
    router: {
        on: () => () => {},
        get: (...asked: unknown[]) => visited(...asked),
        visit: (
            address: unknown,
            options: {
                data: { revision?: number };
                onError: (errors: object) => void;
            },
        ) => {
            visited(address, options.data);
            options.onError(refusal.errors);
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

type Listed = ReturnType<typeof version> & {
    versions: ReturnType<typeof version>[];
};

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

const show = (languages: string[], ...data: Listed[]) => {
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
                proposed={data
                    .flatMap((page) => [page, ...page.versions])
                    .filter(({ proposed }) => proposed)}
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

test('a draft that cannot be published says why, and Checks lists what is about its blocks', () => {
    const { container, press } = show(['en'], {
        ...version(1, 'en', false),
        versions: [],
    });
    const reasons = () => {
        press('Publish');

        return container.querySelector('[role=alert]')!.textContent;
    };
    const taken =
        'Another page uses this path now. Save the page at another path.';

    refusal.errors = { path: taken };
    expect(reasons()).toBe(`“Page 1” is still a draft${taken}`);

    refusal.errors = {
        path: taken,
        'blocks/0/props/text': 'The string must not be empty',
        'blocks/1/props/src': 'The string must not be empty',
    };
    expect(reasons()).toBe(
        `“Page 1” is still a draft${taken}2 things are left to fix in its blocks. Open the page: Checks lists what.`,
    );
    refusal.errors = { revision: 'This page was changed.' };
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

test('one proposed version is a link of the band, and several lead to the view of them', () => {
    const waiting = (id: number) => ({
        ...version(id, 'en'),
        proposed: true,
        versions: [],
    });
    const one = show(['en'], waiting(1));
    const links = (container: HTMLElement) =>
        [...container.querySelectorAll('a')]
            .filter(({ textContent }) =>
                /proposed version/i.test(textContent ?? ''),
            )
            .map(({ dataset }) => dataset.to);
    // In the band, in the state of the row and in its menu.
    expect(new Set(links(one.container)).size).toBe(1);
    expect(links(one.container)).toHaveLength(3);

    const two = show(['en'], waiting(1), waiting(2));
    expect(two.container.textContent).toContain(
        'An AI agent proposes new versions of your pages',
    );
    expect(links(two.container)).toHaveLength(4);
    two.press('See the pages to check');
    expect(visited).toHaveBeenLastCalledWith(
        '',
        { view: 'check' },
        expect.anything(),
    );
});
