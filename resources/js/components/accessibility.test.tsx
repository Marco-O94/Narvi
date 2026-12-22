// @vitest-environment jsdom
import { readFileSync } from 'node:fs';
import { act } from 'react';
import type { ReactElement, ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import { expect, test, vi } from 'vite-plus/test';
import { components } from '@/blocks/components';
import { RenderBlock } from '@/blocks/render';
import { AppSidebar } from '@/components/app-sidebar';
import TwoFactorSetupModal from '@/components/two-factor-setup-modal';
import { SidebarProvider, SidebarTrigger } from '@/components/ui/sidebar';
import { TooltipProvider } from '@/components/ui/tooltip';
import Trash from '@/pages/admin/pages/trash';
import TwoFactorChallenge from '@/pages/auth/two-factor-challenge';

const { listeners } = vi.hoisted(() => {
    // Read when use-mobile.tsx is imported: a phone.
    vi.stubGlobal('matchMedia', () => ({
        matches: true,
        addEventListener: () => {},
        removeEventListener: () => {},
    }));
    vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe() {}
            unobserve() {}
            disconnect() {}
        },
    );

    // Asked for by input-otp, and missing in jsdom.
    document.elementFromPoint = () => null;

    return { listeners: {} as Record<string, () => void> };
});

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ children }: { children: ReactNode }) => (
        <a href="/admin/media">{children}</a>
    ),
    Form: ({
        children,
    }: {
        children: ReactNode | ((slot: object) => ReactNode);
    }) =>
        typeof children === 'function'
            ? children({ processing: false, errors: {}, clearErrors: () => {} })
            : children,
    router: {
        on: (name: string, listener: () => void) => {
            listeners[name] = listener;

            return () => {};
        },
    },
    setLayoutProps: () => {},
    usePage: () => ({
        url: '/admin/pages',
        props: {
            auth: { user: { name: 'Ada', email: 'a@b.c', is_admin: true } },
            moduleNavigation: [],
        },
    }),
}));

function show(element: ReactElement) {
    const container = document.body.appendChild(document.createElement('div'));
    act(() => createRoot(container).render(element));

    return container;
}

const press = (selector: string) =>
    act(() => document.querySelector<HTMLElement>(selector)!.click());

/** Dialogs and input-otp finish in later tasks. */
const settle = () =>
    act(() => new Promise((resolve) => setTimeout(resolve, 60)));

test('the menu of a phone closes when another screen opens, and gives the focus back', async () => {
    show(
        <TooltipProvider>
            <SidebarProvider>
                <SidebarTrigger />
                <AppSidebar />
            </SidebarProvider>
        </TooltipProvider>,
    );
    const menu = () => document.querySelector('[role="dialog"]');

    press('[data-sidebar="trigger"]');
    expect(menu()).not.toBeNull();

    act(() => listeners.navigate());
    expect(menu()).toBeNull();

    await settle();
    expect(document.activeElement?.getAttribute('data-sidebar')).toBe(
        'trigger',
    );
});

test('the fields of two-factor authentication have a name', async () => {
    const challenge = show(<TwoFactorChallenge />);
    const name = () => challenge.querySelector('input')!.ariaLabel;
    expect(name()).toBe('Authentication code');

    act(() =>
        challenge
            .querySelector<HTMLButtonElement>('button[type="button"]')!
            .click(),
    );
    expect(name()).toBe('Recovery code');
    await settle();
});

test('the QR code keeps its colours in dark mode, and the field after it has a name', async () => {
    document.documentElement.classList.add('dark');
    localStorage.setItem('appearance', 'dark');
    show(
        <TwoFactorSetupModal
            isOpen
            onClose={() => {}}
            requiresConfirmation
            twoFactorEnabled={false}
            qrCodeSvg="<svg></svg>"
            manualSetupKey="KEY"
            clearSetupData={() => {}}
            fetchSetupData={() => Promise.resolve()}
            errors={[]}
        />,
    );
    const dialog = document.querySelector('[role="dialog"]')!;
    expect(dialog.querySelector('[style*="invert"]')).toBeNull();

    act(() =>
        [...dialog.querySelectorAll('button')]
            .find(({ textContent }) => textContent === 'Continue')!
            .click(),
    );
    expect(dialog.querySelector('input')!.ariaLabel).toBe(
        'Authentication code',
    );
    await settle();
});

test('the name of a button starts with the text on it', () => {
    const container = show(
        <Trash
            {...({
                days: 30,
                pages: {
                    data: [
                        {
                            id: 1,
                            title: 'About',
                            path: '/about',
                            published: false,
                            revision: 2,
                            deletedAt: '2026-12-22T00:00:00Z',
                        },
                    ],
                    links: [],
                    total: 1,
                    search: '',
                },
            } as unknown as Parameters<typeof Trash>[0])}
        />,
    );
    const names = [...container.querySelectorAll('button[aria-label]')].map(
        (button) => [button.ariaLabel, button.textContent],
    );

    expect(names).toEqual([
        ['Restore About', 'Restore'],
        ['Delete for good: About', 'Delete for good'],
    ]);
});

test('a word longer than the screen is broken', () => {
    const blocks = {
        'core/heading': { text: 'x', level: 1 },
        'core/text': { text: 'x' },
        'core/button': { label: 'x', href: '/' },
        'core/image': { src: '/a.png', alt: '', caption: 'x' },
    };

    for (const [type, props] of Object.entries(blocks)) {
        const container = show(
            <RenderBlock
                node={{ type, props, children: [] }}
                components={components}
            />,
        );
        expect(
            container.querySelector('.wrap-break-word'),
            type,
        ).not.toBeNull();
    }
});

test('the focus is visible in forced colours, which remove its shadow', () => {
    expect(readFileSync('resources/css/app.css', 'utf8')).toMatch(
        /@media \(forced-colors: active\) \{\s*:focus-visible \{\s*outline:/,
    );
});
