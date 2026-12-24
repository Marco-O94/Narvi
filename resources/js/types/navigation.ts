import type { InertiaLinkProps } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';

export type BreadcrumbItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
};

export type NavItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icon?: LucideIcon | null;
    /** How many of these wait for a person. Never a total. */
    waiting?: number;
};

/** What a module adds to the menu. */
export type ModuleEntry = {
    title: string;
    href: string;
    /** The title of the module. Null for its only entry, which stands with those of the core. */
    group: string | null;
    /** A key of components/module-icon.tsx. */
    icon: string | null;
    waiting: number;
};

/** A part of the menu that opens: the screens of one module. */
export type NavGroup = {
    title: string;
    icon: LucideIcon;
    items: NavItem[];
};

export type NavSection = {
    label: string | null;
    entries: (NavItem | NavGroup)[];
};
