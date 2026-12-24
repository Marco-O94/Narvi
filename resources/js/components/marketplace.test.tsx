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
    description: '',
    adds: [`The ${name} page`],
    on: false,
    switchable: true,
    usages: [],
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
    expect(dialog.textContent).toContain('Page /contact');
    expect(dialog.textContent).toContain('The proposed version of page /about');
    expect(dialog.textContent).toContain('The header of the site');
    expect(dialog.textContent).toContain('Block site/hero');
    expect(sent).not.toHaveBeenCalled();

    act(() => dialog.querySelector('form')!.requestSubmit());
    expect(sent).toHaveBeenLastCalledWith('/contact', { on: false });

    // The answer arrives while the dialog is still there.
    act(() => show(false));
    expect(dialog.textContent).toContain('Turn off “contact”?');
    expect(dialog.textContent).toContain('Page /contact');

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
