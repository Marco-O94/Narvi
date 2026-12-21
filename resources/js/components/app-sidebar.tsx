import { Link, usePage } from '@inertiajs/react';
import {
    Blocks,
    FileText,
    FolderGit2,
    Globe,
    Images,
    LayoutGrid,
} from 'lucide-react';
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
    const { auth } = usePage().props;

    return (
        <Sidebar collapsible="icon" variant="inset">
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
                    items={
                        auth.user.is_admin
                            ? [...mainNavItems, ...adminNavItems]
                            : mainNavItems
                    }
                />
            </SidebarContent>

            <SidebarFooter>
                <NavFooter items={footerNavItems} className="mt-auto" />
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
