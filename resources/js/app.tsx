import { createInertiaApp } from '@inertiajs/react';
import type { ComponentType } from 'react';
import type { BlockNode } from '@/blocks/render';
import type { actionIcon } from '@/components/action-icon';
import { ButtonIconContext } from '@/components/ui/button';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { fixAppearance, initializeTheme } from '@/hooks/use-appearance';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { keepDataFresh } from '@/lib/fresh-data';
import { showHttpErrors } from '@/lib/http-errors';
import { measurePage } from '@/lib/measure';
import { language, speak } from '@/lib/t';
import { watchTravel } from '@/lib/travel';

const appName = import.meta.env.VITE_APP_NAME || 'Narvi';

const pages = import.meta.glob<{ default: ComponentType }>('./pages/**/*.tsx');

/** The pages for visitors, of the core and of the modules. The others are of the panel. */
const isPublic = (name: string) => /^(site|modules\/[^/]+\/site)\//.test(name);

/** Loaded with the first page of the panel, so that the public site does not download it. */
let pickIcon: typeof actionIcon | undefined;

watchTravel();

void createInertiaApp({
    resolve: async (name, page) => {
        // Before anything is awaited: initializeTheme(), below, must find it.
        if (typeof window !== 'undefined') {
            fixAppearance(
                isPublic(name)
                    ? (page?.props.appearance as 'light' | 'dark' | undefined)
                    : undefined,
            );
        }

        const [{ default: Page }] = await Promise.all([
            pages[`./pages/${name}.tsx`](),
            // English for the public site: the renderer of the server draws both, one after the other.
            speak(isPublic(name) ? undefined : page?.props.panelLanguage),
        ]);

        if (page && typeof window !== 'undefined') {
            const isHere =
                new URL(page.url, window.location.href).pathname ===
                window.location.pathname;
            // Inertia changes the address after this, and says so.
            measurePage(
                page,
                isHere
                    ? undefined
                    : new Promise((done) =>
                          document.addEventListener('inertia:navigate', done, {
                              once: true,
                          }),
                      ),
            );
        }

        if (isPublic(name) && page) {
            const { loadBlocks } = await import('@/blocks/public-components');
            const { header, blocks, footer } = page.props as Partial<
                Record<string, BlockNode[]>
            >;
            await loadBlocks(header, blocks, footer);

            // Loaded here, so that the panel does not download it.
            if (name.startsWith('modules/')) {
                const { default: layout } =
                    await import('@/layouts/site-layout');
                Object.assign(Page, { layout });
            }
        }

        if (!isPublic(name)) {
            // Signing in can change it without a full load.
            if (typeof document !== 'undefined') {
                document.documentElement.lang = language();
            }

            ({ actionIcon: pickIcon } =
                await import('@/components/action-icon'));
        }

        return Page;
    },
    title: (title, page) => {
        // The server composes the titles of the public site, with the name of the site.
        if (isPublic(page.component)) {
            return title;
        }

        return title ? `${title} - ${appName}` : appName;
    },
    layout: (name) => {
        switch (true) {
            case isPublic(name) || name === 'error':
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
                <ButtonIconContext value={(...button) => pickIcon?.(...button)}>
                    {app}
                </ButtonIconContext>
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
