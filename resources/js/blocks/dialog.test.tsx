// @vitest-environment jsdom
import axe from 'axe-core';
import { act } from 'react';
import type { CSSProperties } from 'react';
import { createRoot } from 'react-dom/client';
import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test, vi } from 'vite-plus/test';
import { components } from '@/blocks/components';
import { RenderBlock } from '@/blocks/render';
import { DialogThemeContext } from '@/components/ui/dialog';

vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);

const link = (href: string, newTab: boolean) => ({
    type: 'core/button',
    props: { label: href, href, newTab },
    children: [],
});

const block = (
    <RenderBlock
        node={{
            type: 'core/dialog',
            props: {
                label: 'Delivery',
                title: 'Delivery times',
                closeLabel: 'Chiudi',
            },
            children: [
                {
                    type: 'core/text',
                    props: { text: 'Six weeks.' },
                    children: [],
                },
                link('/terms', true),
                link('/rooms#book', false),
            ],
        }}
        components={components}
    />
);

const opened = () => document.querySelector('[role=dialog]');

test('what a closed window holds is in the page', () => {
    const page = document.createElement('div');
    page.innerHTML = renderToStaticMarkup(block);

    expect(page.querySelector('.hidden')!.textContent).toBe(
        'Delivery timesSix weeks./terms/rooms#book',
    );
});

test('the button opens a window with a name, which holds the focus and gives it back', async () => {
    const page = document.body.appendChild(document.createElement('div'));
    act(() => createRoot(page).render(block));

    const button = page.querySelector('button')!;
    act(() => button.focus());
    act(() => button.click());

    expect(
        document.getElementById(opened()!.getAttribute('aria-labelledby')!)!
            .textContent,
    ).toBe('Delivery times');
    expect(opened()!.textContent).toContain('Six weeks.');
    // Once in the page, or an id inside it would be there twice.
    expect(page.textContent).toBe('Delivery');
    expect(opened()!.contains(document.activeElement)).toBe(true);
    expect(opened()!.querySelector('button')!.textContent).toBe('Chiudi');

    const audit = await axe.run(opened()!, {
        rules: { 'color-contrast': { enabled: false } },
    });
    expect(audit.violations).toEqual([]);

    act(() => {
        document.activeElement!.dispatchEvent(
            new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }),
        );
    });
    expect(opened()).toBeNull();
    await vi.waitFor(() => expect(document.activeElement).toBe(button));
});

test('a link to a part of the page closes the window that covers it, and one to a new tab does not', async () => {
    const page = document.body.appendChild(document.createElement('div'));
    // After React has heard of it: jsdom follows no link.
    window.addEventListener('click', (event) => event.preventDefault());
    act(() => createRoot(page).render(block));
    act(() => page.querySelector('button')!.click());

    act(() => opened()!.querySelector<HTMLElement>('[href="/terms"]')!.click());
    expect(opened()).not.toBeNull();
    act(() =>
        opened()!.querySelector<HTMLElement>('[href="/rooms#book"]')!.click(),
    );
    expect(opened()).toBeNull();
    // The focus there would scroll the page back to the button. It is given back in a later task.
    await new Promise((resolve) => setTimeout(resolve, 20));
    expect(document.activeElement).toBe(document.body);
});

test('in a preview of the panel the window has the theme of the site', () => {
    const page = document.body.appendChild(document.createElement('div'));
    const theme = { '--popover': '#123456' } as CSSProperties;
    act(() =>
        createRoot(page).render(
            <DialogThemeContext value={theme}>{block}</DialogThemeContext>,
        ),
    );
    act(() => page.querySelector('button')!.click());

    expect((opened() as HTMLElement).style.getPropertyValue('--popover')).toBe(
        '#123456',
    );
});

test('a bare window shows only what is in it, and keeps its name', () => {
    document.body.innerHTML = '';
    const page = document.body.appendChild(document.createElement('div'));
    act(() =>
        createRoot(page).render(
            <RenderBlock
                node={{
                    type: 'core/dialog',
                    props: { label: 'Tokyo', title: 'Tokyo', look: 'bare' },
                    children: [],
                }}
                components={components}
            />,
        ),
    );
    act(() => page.querySelector('button')!.click());

    expect([...opened()!.querySelector('h2')!.classList]).toContain('sr-only');
    expect([...opened()!.classList]).toEqual(
        expect.arrayContaining(['p-0', 'border-0', 'rounded-none']),
    );
    expect([...opened()!.classList]).not.toContain('p-6');
});
