import {
    CalendarDays,
    ChartColumn,
    Inbox,
    Newspaper,
    Puzzle,
    ShoppingBag,
    TextSearch,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { own } from '@/lib/own';

/** The names that "icon" can have in the composer.json of a module. Add one here and in docs/modules.md. */
const icons: Record<string, LucideIcon> = {
    'calendar-days': CalendarDays,
    'chart-column': ChartColumn,
    inbox: Inbox,
    newspaper: Newspaper,
    'shopping-bag': ShoppingBag,
    'text-search': TextSearch,
};

/** The icon of a module, in the menu and wherever its name is. */
export const moduleIcon = (name: string | null): LucideIcon =>
    (name !== null && own(icons, name)) || Puzzle;
