// @vitest-environment jsdom
import { readFileSync } from 'node:fs';
import { act } from 'react';
import type { ReactElement, ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import type { Root } from 'react-dom/client';
import { afterEach, expect, test, vi } from 'vite-plus/test';
import { components } from '@/blocks/components';
import { RenderBlock } from '@/blocks/render';
import { AppSidebar } from '@/components/app-sidebar';
import InputError from '@/components/input-error';
import PasskeyItem from '@/components/passkey-item';
import TwoFactorSetupModal from '@/components/two-factor-setup-modal';
import { Button } from '@/components/ui/button';
import { SidebarProvider, SidebarTrigger } from '@/components/ui/sidebar';
import { TooltipProvider } from '@/components/ui/tooltip';
import Trash from '@/pages/admin/pages/trash';
import TwoFactorChallenge from '@/pages/auth/two-factor-challenge';

const { listeners, form } = vi.hoisted(() => {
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

    return {
        listeners: {} as Record<string, () => void>,
        form: { processing: false, onError: () => {} },
    };
});

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ children }: { children: ReactNode }) => (
        <a href="/admin/media">{children}</a>
    ),
    Form: ({
        children,
        onError = () => {},
    }: {
        children: ReactNode | ((slot: object) => ReactNode);
        onError?: () => void;
    }) => {
        form.onError = onError;

        return typeof children === 'function'
            ? children({
                  processing: form.processing,
                  errors: {},
                  clearErrors: () => {},
              })
            : children;
    },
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
            moduleNavigation: [
                {
                    title: 'Products',
                    href: '/admin/shop/products',
                    group: 'Shop',
                    icon: 'shopping-bag',
                    waiting: 1,
                },
                {
                    title: 'Sales channels',
                    href: '/admin/shop/channels',
                    group: 'Shop',
                    icon: 'shopping-bag',
                    waiting: 2,
                },
            ],
            waiting: { pages: 1, blocks: 0, integrations: 0, users: 0 },
            hasIntegrations: true,
        },
    }),
}));

const roots: Root[] = [];

function show(element: ReactElement) {
    const container = document.body.appendChild(document.createElement('div'));
    const root = createRoot(container);
    roots.push(root);
    act(() => root.render(element));

    return container;
}

// input-otp has a timer, which would run on after jsdom is gone.
afterEach(() => {
    act(() => roots.splice(0).forEach((root) => root.unmount()));
    document.body.replaceChildren();
});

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

test('the menu groups the screens of a module, and says in words what waits there', () => {
    show(
        <TooltipProvider>
            <SidebarProvider>
                <SidebarTrigger />
                <AppSidebar />
            </SidebarProvider>
        </TooltipProvider>,
    );
    press('[data-sidebar="trigger"]');
    const named = (name: string) =>
        [...document.querySelectorAll<HTMLElement>('nav button, nav a')].find(
            ({ textContent }) => textContent?.startsWith(name),
        );

    expect(named('Pages')!.textContent).toBe('Pages1 to look at');
    expect(named('Shop')!.textContent).toBe('Shop3 to look at');
    expect(named('Shop')!.ariaExpanded).toBe('false');
    expect(named('Products')).toBeUndefined();

    act(() => named('Shop')!.click());
    expect(named('Shop')!.ariaExpanded).toBe('true');
    expect(named('Sales channels')!.textContent).toBe(
        'Sales channels2 to look at',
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
    expect(dialog.querySelector('[role="img"]')!.ariaLabel).toBe(
        'QR code of the setup key',
    );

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

const type = (input: HTMLInputElement, value: string) =>
    act(() => {
        Object.getOwnPropertyDescriptor(
            HTMLInputElement.prototype,
            'value',
        )!.set!.call(input, value);
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });

test('after a wrong code the field is empty and has the focus, so the right one can be typed', async () => {
    const setup = (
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
        />
    );
    // Off while it sends, the field would lose the focus.
    form.processing = true;

    for (const element of [<TwoFactorChallenge />, setup]) {
        show(element);

        if (element === setup) {
            act(() =>
                [...document.querySelectorAll('button')]
                    .find(({ textContent }) => textContent === 'Continue')!
                    .click(),
            );
        }

        const field = document.querySelector<HTMLInputElement>(
            '[aria-label="Authentication code"]',
        )!;
        expect(field.disabled).toBe(false);
        type(field, '111111');
        expect(field.value).toBe('111111');

        act(() => field.blur());
        act(() => form.onError());
        expect(field.value).toBe('');
        expect(document.activeElement).toBe(field);

        await settle();
        act(() => roots.pop()!.unmount());
    }

    form.processing = false;
});

test('the button that removes a passkey says which one', () => {
    const container = show(
        <PasskeyItem
            passkey={{
                id: 1,
                name: 'Laptop',
                authenticator: null,
                created_at_diff: 'today',
                last_used_at_diff: null,
            }}
        />,
    );

    expect(container.querySelector('button')!.textContent).toBe(
        'Remove Laptop',
    );
});

test('an error that no field names as its description is read out', () => {
    const container = show(
        <>
            <InputError message="Alone" />
            <InputError id="title-error" message="Of a field" />
            <InputError />
        </>,
    );

    expect(
        [...container.querySelectorAll('[role="alert"]')].map(
            ({ textContent }) => textContent,
        ),
    ).toEqual(['Alone']);
});

test('a button that is off keeps the focus and does nothing', () => {
    const sent = vi.fn((event: { preventDefault: () => void }) =>
        event.preventDefault(),
    );
    const pressed = vi.fn();
    const button = (disabled: boolean) => (
        <form onSubmit={sent}>
            <Button disabled={disabled} onClick={pressed}>
                Publish
            </Button>
        </form>
    );
    const container = show(button(true));
    const element = container.querySelector('button')!;

    expect(element.disabled).toBe(false);
    expect(element.ariaDisabled).toBe('true');
    act(() => element.click());
    expect(sent).not.toHaveBeenCalled();
    expect(pressed).not.toHaveBeenCalled();

    act(() => roots[0].render(button(false)));
    act(() => element.click());
    expect(sent).toHaveBeenCalledOnce();
    expect(pressed).toHaveBeenCalledOnce();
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
