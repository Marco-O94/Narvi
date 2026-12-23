// @vitest-environment jsdom
import axe from 'axe-core';
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { expect, test, vi } from 'vite-plus/test';
import { components } from '@/blocks/components';
import { RenderBlock } from '@/blocks/render';

vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);

const button = (name: string) =>
    [...document.querySelectorAll<HTMLElement>('[role=dialog] button')].find(
        (button) => (button.ariaLabel ?? button.textContent) === name,
    )!;
const shown = () =>
    document.querySelector<HTMLImageElement>('[role=dialog] img')?.alt;

test('an image opens larger, leads to the others and gives the focus back', async () => {
    const container = document.body.appendChild(document.createElement('div'));

    act(() =>
        createRoot(container).render(
            <RenderBlock
                node={{
                    type: 'core/gallery',
                    props: {
                        images: ['One', 'Two', 'Three'].map((alt) => ({
                            src: '/images/example.svg',
                            alt,
                            caption: `**${alt}** of three`,
                        })),
                        enlarge: true,
                        closeLabel: 'Chiudi',
                    },
                    children: [],
                }}
                components={components}
            />,
        ),
    );

    const opener = container.querySelectorAll('button')[1];
    expect(opener.textContent).toBe('Enlarge the image');
    act(() => opener.focus());
    act(() => opener.click());

    expect(shown()).toBe('Two');
    expect(document.querySelector('[role=dialog] strong')!.textContent).toBe(
        'Two',
    );
    expect(
        document
            .querySelector('[role=dialog]')!
            .contains(document.activeElement),
    ).toBe(true);
    const audit = await axe.run(document.querySelector('[role=dialog]')!, {
        rules: { 'color-contrast': { enabled: false } },
    });
    expect(audit.violations).toEqual([]);

    act(() => button('Next image').click());
    expect(shown()).toBe('Three');
    // The last one: the button stays, with the focus it may have, and does nothing.
    expect(button('Next image').ariaDisabled).toBe('true');
    act(() => button('Next image').click());
    expect(shown()).toBe('Three');

    act(() => {
        document.querySelector('[role=dialog]')!.dispatchEvent(
            new KeyboardEvent('keydown', {
                key: 'ArrowLeft',
                bubbles: true,
            }),
        );
    });
    expect(shown()).toBe('Two');

    act(() => button('Previous image').click());
    expect(shown()).toBe('One');

    act(() => button('Chiudi').click());
    expect(document.querySelector('[role=dialog]')).toBeNull();
    await vi.waitFor(() => expect(document.activeElement).toBe(opener));

    act(() => opener.click());
    expect(shown()).toBe('Two');
});
