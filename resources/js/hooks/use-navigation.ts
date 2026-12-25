import { usePage } from '@inertiajs/react';
import {
    Blocks,
    Bot,
    CircleArrowUp,
    FileText,
    Globe,
    Images,
    KeyRound,
    LayoutGrid,
    Plug,
    Store,
    Users,
} from 'lucide-react';
import { moduleIcon } from '@/components/module-icon';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { toUrl } from '@/lib/utils';
import { dashboard } from '@/routes';
import { ai } from '@/routes/admin';
import { index as blocks } from '@/routes/admin/blocks';
import { index as integrations } from '@/routes/admin/integrations';
import { index as marketplace } from '@/routes/admin/marketplace';
import { index as media } from '@/routes/admin/media';
import { index as pages } from '@/routes/admin/pages';
import { edit as site } from '@/routes/admin/site';
import { index as updates } from '@/routes/admin/updates';
import { edit as signIn } from '@/routes/authentication';
import { index as users } from '@/routes/users';
import type { NavGroup, NavItem, NavSection } from '@/types';

/** The menu of the panel for who is signed in, and where the screen that is open stands in it. */
export function useNavigation() {
    const { auth, moduleNavigation, hasIntegrations, waiting } =
        usePage().props;
    const { isCurrentUrl } = useCurrentUrl();

    const alone: NavItem[] = [];
    const groups = new Map<string, NavGroup>();

    for (const { group, icon, ...item } of moduleNavigation) {
        if (group === null) {
            alone.push({ ...item, icon: moduleIcon(icon) });
        } else if (groups.has(group)) {
            groups.get(group)!.items.push(item);
        } else {
            groups.set(group, {
                title: group,
                icon: moduleIcon(icon),
                items: [item],
            });
        }
    }

    const sections: NavSection[] = [
        {
            label: null,
            entries: [
                { title: 'Dashboard', href: dashboard(), icon: LayoutGrid },
                {
                    title: 'Pages',
                    href: pages(),
                    icon: FileText,
                    waiting: waiting?.pages,
                },
                { title: 'Media', href: media(), icon: Images },
                ...alone,
            ],
        },
        { label: 'Modules', entries: [...groups.values()] },
        {
            label: 'Build',
            entries: [
                { title: 'Blocks', href: blocks(), icon: Blocks },
                { title: 'AI', href: ai(), icon: Bot },
            ],
        },
    ];

    if (auth.user?.is_admin) {
        sections.push({
            label: 'Administration',
            entries: [
                { title: 'Site', href: site(), icon: Globe },
                { title: 'Marketplace', href: marketplace(), icon: Store },
                ...(hasIntegrations
                    ? [
                          {
                              title: 'Integrations',
                              href: integrations(),
                              icon: Plug,
                              waiting: waiting?.integrations,
                          },
                      ]
                    : []),
                {
                    title: 'Users',
                    href: users(),
                    icon: Users,
                    waiting: waiting?.users,
                },
                { title: 'Sign-in', href: signIn(), icon: KeyRound },
                { title: 'Updates', href: updates(), icon: CircleArrowUp },
            ],
        });
    }

    const here = sections
        .flatMap(({ entries }) =>
            entries.flatMap((entry) =>
                'items' in entry ? entry.items : [entry],
            ),
        )
        // The address of every section starts with that of the dashboard.
        .filter(({ href }) =>
            isCurrentUrl(href, undefined, toUrl(href) !== dashboard.url()),
        )
        // That of a screen may start with the one of another: the longest says where you are.
        .sort((a, b) => toUrl(b.href).length - toUrl(a.href).length)[0];
    const isActive = (item: NavItem) => item === here;

    /** What comes before the title of the screen in the breadcrumbs: the name of the module, or of the part of the menu. */
    const place =
        sections
            .flatMap(({ label, entries }) =>
                entries.map((entry) =>
                    'items' in entry
                        ? { name: entry.title, items: entry.items }
                        : { name: label, items: [entry] },
                ),
            )
            .find(({ items }) => items.some(isActive))?.name ?? null;

    return {
        sections: sections.filter(({ entries }) => entries.length > 0),
        isActive,
        place,
    };
}
