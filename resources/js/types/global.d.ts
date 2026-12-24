import type { SiteTokens } from '@/components/blocks/site-theme';
import type { Auth } from '@/types/auth';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            /** The menu entries of the modules that the user may see. */
            moduleNavigation: { title: string; href: string }[];
            /** Whether a module has a service to connect. */
            hasIntegrations: boolean;
            sidebarOpen: boolean;
            /** Of the public site, for the previews. Only on the screens under /admin. */
            siteTheme?: SiteTokens;
            [key: string]: unknown;
        };
    }
}
