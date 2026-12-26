// @vitest-environment jsdom
import axe from 'axe-core';
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test, vi } from 'vite-plus/test';
import { components } from '@/blocks/components';
import { RenderBlock } from '@/blocks/render';

vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);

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
        'Delivery timesSix weeks.',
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
