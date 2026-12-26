import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test, vi } from 'vite-plus/test';
import { useNavigation } from '@/hooks/use-navigation';

const { page } = vi.hoisted(() => ({ page: { url: '' } }));

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({
        ...page,
        props: {
            auth: { user: null },
            moduleNavigation: ['', '/authors'].map((end) => ({
                group: 'Blog',
                icon: 'newspaper',
                title: end || 'List',
                href: `/admin/blog${end}`,
            })),
        },
    }),
}));

function Current() {
    const { sections, isActive } = useNavigation();

    return sections
        .flatMap(({ entries }) => entries)
        .flatMap((entry) => ('items' in entry ? entry.items : [entry]))
        .filter(isActive)
        .map(({ title }) => title)
        .join();
}

test('one entry is the current one, also when its address starts with that of another', () => {
    for (const [url, title] of [
        ['/admin/blog?page=2', 'List'],
        ['/admin/blog/authors/3', '/authors'],
        ['/admin/pages/3/edit', 'Pages'],
        ['/settings/profile', ''],
    ]) {
        page.url = url;
        expect(renderToStaticMarkup(<Current />)).toBe(title);
    }
});
