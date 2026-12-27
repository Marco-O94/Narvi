import type { SiteTokens } from '@/components/blocks/site-theme';
import type { Auth } from '@/types/auth';
import type { ModuleEntry } from '@/types/navigation';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            /** Of the panel, on its screens only. */
            panelLanguage?: string;
            panelLanguages?: Record<string, string>;
            auth: Auth;
            /** The menu entries of the modules that the user may see, in the order of the menu. */
            moduleNavigation: ModuleEntry[];
            /** How many of the core wait for a person. Null for who is not in the panel. */
            waiting: {
                pages: number;
                blocks: number;
                integrations: number;
                users: number;
            } | null;
            /** Whether a module has a service to connect. */
            hasIntegrations: boolean;
            sidebarOpen: boolean;
            /** Of the public site, for the previews. Only on the screens under /admin. */
            siteTheme?: SiteTokens;
            [key: string]: unknown;
        };
    }
}
