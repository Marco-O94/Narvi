// @vitest-environment jsdom
import { act } from 'react';
import type { ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import { expect, test, vi } from 'vite-plus/test';
import Marketplace from '@/pages/admin/marketplace';
import type { Module } from '@/pages/admin/marketplace';

vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);

const sent = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children }: { href: string; children: ReactNode }) => (
        <a href={href}>{children}</a>
    ),
    Form: ({
        action,
        transform,
        children,
    }: {
        action: string;
        transform: (data: object) => object;
        children: (state: object) => ReactNode;
    }) => (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                sent(action, transform({}));
            }}
        >
            {children({ errors: {}, processing: false })}
        </form>
    ),
}));
vi.mock('@/routes/admin/marketplace', () => ({ index: () => '' }));
vi.mock('@/actions/App/Http/Controllers/Admin/MarketplaceController', () => ({
    default: { update: { form: (name: string) => ({ action: `/${name}` }) } },
}));

const module = (name: string, changed: Partial<Module> = {}): Module => ({
    name,
    title: name,
    icon: null,
    description: '',
    adds: [`The ${name} page`],
    on: false,
    switchable: true,
    usages: [],
    screens: [],
    turning_off: null,
    ...changed,
});

test('a switch asks first, and says what visitors lose', () => {
    const container = document.createElement('div');
    document.body.append(container);
    const root = createRoot(container);
    const show = (on: boolean) =>
        root.render(
            <Marketplace
                modules={[
                    module('contact', {
                        on,
                        // The server lists none for a module that is off.
                        usages: on
                            ? [
                                  'page /contact',
                                  'proposed version of page /about',
                                  'header',
                                  'footer in it',
                                  'site/hero/block.json',
                              ]
                            : [],
                    }),
                    module('demo'),
                    module('acme', { on: true, switchable: false }),
                ]}
            />,
        );
    act(() => show(true));

    const [contact, demo, ...others] =
        container.querySelectorAll<HTMLElement>('[role="switch"]');
    expect(others).toEqual([]);
    expect(contact.ariaChecked ?? contact.getAttribute('aria-checked')).toBe(
        'true',
    );

    act(() => contact.click());
    const dialog = document.querySelector('[role="dialog"]')!;
    expect(dialog.textContent).toContain('Turn off “contact”?');
    expect(dialog.textContent).toContain('Its data stays');
    expect(
        [...dialog.querySelectorAll('li')].map((item) => item.textContent),
    ).toEqual([
        '/contact',
        '/about, the proposed version',
        'Header',
        'Footer in Italian',
        'Block site/hero',
    ]);
    expect(sent).not.toHaveBeenCalled();

    act(() => dialog.querySelector('form')!.requestSubmit());
    expect(sent).toHaveBeenLastCalledWith('/contact', { on: false });

    // The answer arrives while the dialog is still there.
    act(() => show(false));
    expect(dialog.textContent).toContain('Turn off “contact”?');
    expect(dialog.textContent).toContain('/contact');

    act(() =>
        dialog.querySelector<HTMLElement>('button[type="button"]')!.click(),
    );
    act(() => demo.click());
    act(() =>
        document
            .querySelector<HTMLFormElement>('[role="dialog"] form')!
            .requestSubmit(),
    );
    expect(sent).toHaveBeenLastCalledWith('/demo', { on: true });
});

test('the chosen module says what it adds, where it is used, and what is deleted with it', () => {
    const container = document.createElement('div');
    document.body.append(container);
    const root = createRoot(container);
    act(() =>
        root.render(
            <Marketplace
                modules={[
                    module('contact', { on: true }),
                    module('shop', {
                        on: true,
                        usages: Array.from(
                            { length: 8 },
                            (_, i) => `page /${i}`,
                        ),
                        screens: [{ title: 'Orders', href: '/orders' }],
                        turning_off: {
                            deleted: ['The carts'],
                            stays: ['The products'],
                            notes: [],
                        },
                    }),
                ]}
            />,
        ),
    );
    const card = container.querySelector<HTMLElement>(
        '[aria-label="The chosen module"]',
    )!;
    const press = (name: string) =>
        act(() =>
            [...container.querySelectorAll('button')]
                .find(({ textContent }) => textContent === name)!
                .click(),
        );

    expect(card.textContent).toContain('The contact page');
    expect(card.textContent).toContain('No page uses its blocks.');
    expect(container.querySelector('a')?.getAttribute('href')).toBe('/orders');
    expect(
        [...container.querySelectorAll('h2')].map(
            ({ textContent }) => textContent,
        ),
    ).toEqual(['On', 'contact']);

    press('shop');
    expect(card.textContent).toContain('/5and 2 more');
    press('and 2 more');
    expect(card.textContent).toContain('/5/6/7');

    act(() =>
        container.querySelectorAll<HTMLElement>('[role="switch"]')[1].click(),
    );
    const dialog = [...document.querySelectorAll('[role="dialog"]')].at(-1)!;
    expect(
        [...dialog.querySelectorAll('h3')].map((heading) => [
            heading.textContent,
            heading.parentElement!.querySelector('ul')!.textContent,
        ]),
    ).toEqual([
        ['Deleted for good', 'The carts'],
        ['Stays', 'The products'],
    ]);
    expect(dialog.textContent).toContain('/7');
    expect(dialog.textContent).not.toContain('Its data stays');
});
