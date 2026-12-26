import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { useState } from 'react';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { useNavigation } from '@/hooks/use-navigation';
import { t, tx } from '@/lib/t';
import { cn } from '@/lib/utils';
import type { NavGroup, NavItem } from '@/types';

type IsActive = (item: NavItem) => boolean;

const row =
    'relative h-8 before:absolute before:left-0 before:hidden before:h-4 before:w-[3px] before:rounded-full before:bg-primary data-[active=true]:before:block [&>svg]:text-muted-foreground data-[active=true]:[&>svg]:text-sidebar-accent-foreground';

/** The parts of the menu: what everybody uses, the modules, then what builds and what administers the site. */
export function NavMain() {
    const { sections, isActive } = useNavigation();

    return sections.map(({ label, entries }) => (
        <SidebarGroup key={label} className="px-2 py-0">
            {label && (
                <SidebarGroupLabel className="h-6 group-data-[collapsible=icon]:-mt-6">
                    {label}
                </SidebarGroupLabel>
            )}
            <SidebarMenu className="gap-0.5">
                {entries.map((entry) =>
                    'items' in entry ? (
                        <Group
                            key={entry.title}
                            group={entry}
                            isActive={isActive}
                        />
                    ) : (
                        <Item
                            key={entry.title}
                            item={entry}
                            isActive={isActive(entry)}
                        />
                    ),
                )}
            </SidebarMenu>
        </SidebarGroup>
    ));
}

/** How many wait for a person. Nothing when none does. */
function Count({
    waiting = 0,
    className,
}: {
    waiting?: number;
    className?: string;
}) {
    return waiting > 0 ? (
        <span
            title={t(':count to look at', { count: waiting })}
            className={cn(
                'ml-auto h-5 min-w-5 shrink-0 rounded-full bg-sidebar-accent px-1.5 text-center text-xs/5 font-medium text-sidebar-accent-foreground tabular-nums group-data-[collapsible=icon]:hidden in-data-[active=true]:bg-card',
                className,
            )}
        >
            {tx(':count<rest> to look at</rest>', {
                count: waiting,
                rest: (words) => <span className="sr-only">{words}</span>,
            })}
        </span>
    ) : null;
}

const hint = (title: string, waiting = 0) =>
    waiting > 0
        ? t(':title, :count to look at', { title, count: waiting })
        : title;

function Item({
    item,
    isActive,
    nested = false,
}: {
    item: NavItem;
    isActive: boolean;
    nested?: boolean;
}) {
    return (
        <SidebarMenuItem>
            <SidebarMenuButton
                asChild
                isActive={isActive}
                tooltip={{ children: hint(item.title, item.waiting) }}
                className={cn(row, nested && 'pl-8')}
            >
                <Link
                    href={item.href}
                    prefetch
                    aria-current={isActive ? 'page' : undefined}
                >
                    {item.icon && <item.icon aria-hidden="true" />}
                    <span className="truncate">{item.title}</span>
                    <Count waiting={item.waiting} />
                </Link>
            </SidebarMenuButton>
        </SidebarMenuItem>
    );
}

/** The screens of a module. It opens where you are, and a click opens another. */
function Group({
    group: { title, icon: Icon, items },
    isActive,
}: {
    group: NavGroup;
    isActive: IsActive;
}) {
    const { state, isMobile } = useSidebar();
    const isHere = items.some(isActive);
    const [wasHere, setWasHere] = useState(isHere);
    const [open, setOpen] = useState(isHere);
    const waiting = items.reduce((sum, item) => sum + (item.waiting ?? 0), 0);

    if (isHere !== wasHere) {
        setWasHere(isHere);
        setOpen(isHere);
    }

    // The menu is as narrow as its icons, with no room for what is inside.
    if (state === 'collapsed' && !isMobile) {
        return (
            <SidebarMenuItem>
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <SidebarMenuButton
                            isActive={isHere}
                            aria-label={hint(title, waiting)}
                            title={hint(title, waiting)}
                            className={row}
                        >
                            <Icon aria-hidden="true" />
                        </SidebarMenuButton>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent
                        side="right"
                        align="start"
                        className="min-w-48"
                    >
                        <DropdownMenuLabel>{title}</DropdownMenuLabel>
                        {items.map((item) => (
                            <DropdownMenuItem key={item.title} asChild>
                                <Link
                                    href={item.href}
                                    aria-current={
                                        isActive(item) ? 'page' : undefined
                                    }
                                    className="aria-[current]:font-medium"
                                >
                                    {item.title}
                                    <Count
                                        waiting={item.waiting}
                                        className="bg-muted text-foreground"
                                    />
                                </Link>
                            </DropdownMenuItem>
                        ))}
                    </DropdownMenuContent>
                </DropdownMenu>
            </SidebarMenuItem>
        );
    }

    return (
        <Collapsible open={open} onOpenChange={setOpen} asChild>
            <SidebarMenuItem>
                <CollapsibleTrigger asChild>
                    <SidebarMenuButton
                        isActive={isHere && !open}
                        className={cn(row, 'group/trigger')}
                    >
                        <Icon aria-hidden="true" />
                        <span className="truncate">{title}</span>
                        {/* Open, the screens say it themselves. */}
                        <Count
                            waiting={waiting}
                            className="group-data-[state=open]/trigger:hidden"
                        />
                        <ChevronRight
                            aria-hidden="true"
                            className={cn(
                                'size-3.5! transition-[rotate] duration-180 ease-out group-data-[state=open]/trigger:ml-auto group-data-[state=open]/trigger:rotate-90',
                                waiting === 0 && 'ml-auto',
                            )}
                        />
                    </SidebarMenuButton>
                </CollapsibleTrigger>
                <CollapsibleContent asChild>
                    <SidebarMenu className="mt-0.5 gap-0.5">
                        {items.map((item) => (
                            <Item
                                key={item.title}
                                item={item}
                                isActive={isActive(item)}
                                nested
                            />
                        ))}
                    </SidebarMenu>
                </CollapsibleContent>
            </SidebarMenuItem>
        </Collapsible>
    );
}
