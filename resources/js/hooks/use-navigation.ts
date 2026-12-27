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
import { t } from '@/lib/t';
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
import { edit as login } from '@/routes/authentication';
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
        // From the providers of the modules, where the check of the texts finds them.
        item.title = t(item.title);

        if (group === null) {
            alone.push({ ...item, icon: moduleIcon(icon) });
        } else if (groups.has(group)) {
            groups.get(group)!.items.push(item);
        } else {
            groups.set(group, {
                title: t(group),
                icon: moduleIcon(icon),
                items: [item],
            });
        }
    }

    const sections: NavSection[] = [
        {
            label: null,
            entries: [
                { title: t('Dashboard'), href: dashboard(), icon: LayoutGrid },
                {
                    title: t('Pages'),
                    href: pages(),
                    icon: FileText,
                    waiting: waiting?.pages,
                },
                { title: t('Media'), href: media(), icon: Images },
                ...alone,
            ],
        },
        { label: t('Modules'), entries: [...groups.values()] },
        {
            label: t('Build'),
            entries: [
                {
                    title: t('Blocks'),
                    href: blocks(),
                    icon: Blocks,
                    waiting: waiting?.blocks,
                },
                { title: t('AI'), href: ai(), icon: Bot },
            ],
        },
    ];

    if (auth.user?.is_admin) {
        sections.push({
            label: t('Administration'),
            entries: [
                { title: t('Site'), href: site(), icon: Globe },
                { title: t('Marketplace'), href: marketplace(), icon: Store },
                ...(hasIntegrations
                    ? [
                          {
                              title: t('Integrations'),
                              href: integrations(),
                              icon: Plug,
                              waiting: waiting?.integrations,
                          },
                      ]
                    : []),
                {
                    title: t('Users'),
                    href: users(),
                    icon: Users,
                    waiting: waiting?.users,
                },
                { title: t('Login'), href: login(), icon: KeyRound },
                { title: t('Updates'), href: updates(), icon: CircleArrowUp },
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
