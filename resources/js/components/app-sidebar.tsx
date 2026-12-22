import { Link, router, usePage } from '@inertiajs/react';
import {
    Blocks,
    FileText,
    FolderGit2,
    Globe,
    Images,
    LayoutGrid,
    Puzzle,
} from 'lucide-react';
import { useEffect } from 'react';
import AppLogo from '@/components/app-logo';
import { NavFooter } from '@/components/nav-footer';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import { index as blocks } from '@/routes/admin/blocks';
import { index as media } from '@/routes/admin/media';
import { index as pages } from '@/routes/admin/pages';
import { edit as site } from '@/routes/admin/site';
import type { NavItem } from '@/types';

const mainNavItems: NavItem[] = [
    {
        title: 'Dashboard',
        href: dashboard(),
        icon: LayoutGrid,
    },
    {
        title: 'Pages',
        href: pages(),
        icon: FileText,
    },
    {
        title: 'Media',
        href: media(),
        icon: Images,
    },
    {
        title: 'Blocks',
        href: blocks(),
        icon: Blocks,
    },
];

const adminNavItems: NavItem[] = [
    {
        title: 'Site',
        href: site(),
        icon: Globe,
    },
];

const footerNavItems: NavItem[] = [
    {
        title: 'Repository',
        href: 'https://github.com/Marco-O94/Narvi',
        icon: FolderGit2,
    },
];

export function AppSidebar() {
    const { auth, moduleNavigation } = usePage().props;
    const { setOpenMobile } = useSidebar();

    // The layout stays from one screen to the next, and on a phone the open menu would cover the new one.
    useEffect(
        () => router.on('navigate', () => setOpenMobile(false)),
        [setOpenMobile],
    );

    const moduleNavItems: NavItem[] = moduleNavigation.map((item) => ({
        ...item,
        icon: Puzzle,
    }));

    return (
        <Sidebar collapsible="icon" variant="inset">
            <nav aria-label="Admin panel" className="contents">
                <SidebarHeader>
                    <SidebarMenu>
                        <SidebarMenuItem>
                            <SidebarMenuButton size="lg" asChild>
                                <Link href={dashboard()} prefetch>
                                    <AppLogo />
                                </Link>
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                    </SidebarMenu>
                </SidebarHeader>

                <SidebarContent>
                    <NavMain
                        items={[
                            ...mainNavItems,
                            ...moduleNavItems,
                            ...(auth.user.is_admin ? adminNavItems : []),
                        ]}
                    />
                </SidebarContent>

                <SidebarFooter>
                    <NavFooter items={footerNavItems} className="mt-auto" />
                    <NavUser />
                </SidebarFooter>
            </nav>
        </Sidebar>
    );
}
