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
    Form: ({ children }: { children: (slot: object) => ReactNode }) =>
        children({
            processing: false,
            errors: { revision: 'This page was changed.' },
        }),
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
    const action = { form: () => ({}) };

    return { default: { publish: action, unpublish: action, destroy: action } };
});

test('a conflict in the list says that the same button works now', () => {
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
                                revision: 2,
                                updatedAt: '2026-12-22T00:00:00Z',
                            },
                        ],
                    } as unknown as Parameters<typeof Pages>[0]['pages']
                }
            />,
        ),
    );

    expect(container.querySelector('[role=alert]')?.textContent).toBe(
        'This page was changed. The list is now up to date: check the page, then try again.',
    );
});
