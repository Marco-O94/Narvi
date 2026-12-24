import { Link, router, usePage } from '@inertiajs/react';
import {
    Blocks,
    Bot,
    CircleArrowUp,
    FileText,
    ExternalLink,
    Globe,
    Images,
    Inbox,
    KeyRound,
    LayoutGrid,
    Plug,
    Puzzle,
    Store,
    Users,
} from 'lucide-react';
import { useEffect } from 'react';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { Button } from '@/components/ui/button';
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
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { dashboard, home } from '@/routes';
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
import type { NavItem } from '@/types';

const contentNavItems: NavItem[] = [
    { title: 'Dashboard', href: dashboard(), icon: LayoutGrid },
    { title: 'Pages', href: pages(), icon: FileText },
    { title: 'Media', href: media(), icon: Images },
];

const buildNavItems: NavItem[] = [
    { title: 'Blocks', href: blocks(), icon: Blocks },
    { title: 'AI', href: ai(), icon: Bot },
];

const adminNavItems: NavItem[] = [
    { title: 'Site', href: site(), icon: Globe },
    { title: 'Marketplace', href: marketplace(), icon: Store },
    { title: 'Integrations', href: integrations(), icon: Plug },
    { title: 'Users', href: users(), icon: Users },
    { title: 'Sign-in', href: signIn(), icon: KeyRound },
    { title: 'Updates', href: updates(), icon: CircleArrowUp },
];

export function AppSidebar() {
    const { auth, moduleNavigation, hasIntegrations } = usePage().props;
    const { setOpenMobile } = useSidebar();

    // The layout stays from one screen to the next, and on a phone the open menu would cover the new one.
    useEffect(
        () => router.on('navigate', () => setOpenMobile(false)),
        [setOpenMobile],
    );

    const moduleNavItems: NavItem[] = moduleNavigation.map((item) => ({
        ...item,
        icon: item.href.endsWith('/messages') ? Inbox : Puzzle,
    }));

    return (
        <Sidebar collapsible="icon" variant="inset">
            <nav aria-label="Admin panel" className="contents">
                <SidebarHeader>
                    <SidebarMenu>
                        <SidebarMenuItem className="flex items-center gap-1">
                            <SidebarMenuButton size="lg" asChild>
                                <Link href={dashboard()} prefetch>
                                    <AppLogo />
                                </Link>
                            </SidebarMenuButton>
                            <Tooltip>
                                <TooltipTrigger asChild>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        className="text-muted-foreground group-data-[collapsible=icon]:hidden hover:bg-sidebar-accent hover:text-sidebar-accent-foreground"
                                        asChild
                                    >
                                        {/* Not <Link>: only a full load changes <html lang> to the language of the site. */}
                                        <a
                                            href={home.url()}
                                            aria-label="View site"
                                        >
                                            <ExternalLink />
                                        </a>
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>View site</TooltipContent>
                            </Tooltip>
                        </SidebarMenuItem>
                    </SidebarMenu>
                </SidebarHeader>

                <SidebarContent>
                    <NavMain
                        label="Content"
                        items={[...contentNavItems, ...moduleNavItems]}
                    />
                    <NavMain label="Build" items={buildNavItems} />
                    {auth.user.is_admin && (
                        <NavMain
                            label="Administration"
                            items={adminNavItems.filter(
                                ({ icon }) => hasIntegrations || icon !== Plug,
                            )}
                        />
                    )}
                </SidebarContent>

                <SidebarFooter>
                    <NavUser />
                </SidebarFooter>
            </nav>
        </Sidebar>
    );
}
