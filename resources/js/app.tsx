import { createInertiaApp } from '@inertiajs/react';
import type { ComponentType } from 'react';
import type { BlockNode } from '@/blocks/render';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { keepDataFresh } from '@/lib/fresh-data';
import { showHttpErrors } from '@/lib/http-errors';
import { watchTravel } from '@/lib/travel';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

const pages = import.meta.glob<{ default: ComponentType }>('./pages/**/*.tsx');

watchTravel();

void createInertiaApp({
    resolve: async (name, page) => {
        const { default: Page } = await pages[`./pages/${name}.tsx`]();

        if (name.startsWith('site/') && page) {
            const { loadBlocks } = await import('@/blocks/public-components');
            const { header, blocks, footer } = page.props as Partial<
                Record<string, BlockNode[]>
            >;
            await loadBlocks(header, blocks, footer);
        }

        return Page;
    },
    title: (title, page) => {
        // The server composes the titles of the public site, with the name of the site.
        if (page.component.startsWith('site/')) {
            return title;
        }

        return title ? `${title} - ${appName}` : appName;
    },
    layout: (name) => {
        switch (true) {
            case name.startsWith('site/') || name === 'error':
                return null;
            // The builder takes the whole window.
            case name === 'admin/pages/edit' || name === 'admin/site-part':
                return null;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    strictMode: true,
    withApp(app) {
        return (
            <TooltipProvider delayDuration={0}>
                {app}
                <Toaster />
            </TooltipProvider>
        );
    },
    progress: {
        color: '#4B5563',
    },
});

// This will set light / dark mode on load...
initializeTheme();

showHttpErrors();
keepDataFresh();
