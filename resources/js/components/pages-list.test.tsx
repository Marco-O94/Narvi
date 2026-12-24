// @vitest-environment jsdom
import { act } from 'react';
import type { ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import { expect, test, vi } from 'vite-plus/test';
import Pages from '@/pages/admin/pages/index';

vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: () => null,
    Form: () => null,
    router: {
        visit: (
            _: unknown,
            {
                data,
                onError,
            }: {
                data: { revision: number };
                onError: (errors: object) => void;
            },
        ) => {
            expect(data.revision).toBe(2);
            onError({ revision: 'This page was changed.' });
        },
    },
}));
// The real one opens on a pointer, which jsdom does not have.
vi.mock('@/components/row-menu', () => ({
    RowMenu: ({ children }: { children: ReactNode }) => children,
}));
vi.mock('@/components/ui/dropdown-menu', () => ({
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
vi.mock('@/actions/App/Http/Controllers/Admin/PageController', () => {
    const action = Object.assign(() => ({}), { form: () => ({}) });

    return { default: { publish: action, unpublish: action, destroy: action } };
});

test('a conflict in the list says that the same action works now', () => {
    const container = document.createElement('div');
    act(() =>
        createRoot(container).render(
            <Pages
                pages={
                    {
                        data: [
                            {
                                id: 1,
                                title: 'About',
                                path: '/about',
                                published: false,
                                language: 'it',
                                versions: [
                                    { id: 2, language: 'en', published: false },
                                ],
                                revision: 2,
                                updatedAt: '2026-12-22T00:00:00Z',
                            },
                        ],
                    } as unknown as Parameters<typeof Pages>[0]['pages']
                }
            />,
        ),
    );

    expect(container.querySelector('[role=alert]')).toBeNull();
    expect(container.textContent).toContain('Italian, also in English (draft)');
    act(() =>
        [...container.querySelectorAll('button')]
            .find(({ textContent }) => textContent === 'Publish')!
            .click(),
    );
    expect(container.querySelector('[role=alert]')?.textContent).toBe(
        '“About” is still a draftThis page was changed. The list is now up to date: check the page, then try again.',
    );
});
