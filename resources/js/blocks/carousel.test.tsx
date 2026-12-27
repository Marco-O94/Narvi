// @vitest-environment jsdom
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { expect, test, vi } from 'vite-plus/test';
import { components } from '@/blocks/components';
import { RenderBlock } from '@/blocks/render';

vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);

let measure = () => {};
vi.stubGlobal(
    'ResizeObserver',
    class {
        constructor(callback: () => void) {
            measure = callback;
        }
        observe() {}
        disconnect() {}
    },
);

test('the buttons and the arrows move by what is visible, and stop at the ends', () => {
    const container = document.body.appendChild(document.createElement('div'));

    act(() =>
        createRoot(container).render(
            <RenderBlock
                node={{
                    type: 'core/carousel',
                    props: { label: 'Works', previousLabel: 'Indietro' },
                    children: ['a', 'b', 'c'].map((text) => ({
                        type: 'core/text',
                        props: { text },
                        children: [],
                    })),
                }}
                components={components}
            />,
        ),
    );

    // jsdom has no layout: three slides, each as wide as the track.
    const track = container.querySelector<HTMLElement>('[tabindex="0"]')!;
    const size = { clientWidth: 300, scrollWidth: 900 };
    Object.entries(size).forEach(([name, value]) =>
        Object.defineProperty(track, name, { value, configurable: true }),
    );
    track.scrollBy = (({ left }: ScrollToOptions) => {
        track.scrollLeft += left!;
        track.dispatchEvent(new Event('scroll'));
    }) as typeof track.scrollBy;
    act(() => measure());

    const [previous, next] = container.querySelectorAll('button');
    const state = () => [
        track.scrollLeft,
        previous.ariaDisabled,
        next.ariaDisabled,
    ];
    expect(previous.ariaLabel).toBe('Indietro');
    expect(state()).toEqual([0, 'true', null]);

    act(() => next.click());
    expect(state()).toEqual([300, null, null]);

    act(() => {
        track.dispatchEvent(
            new KeyboardEvent('keydown', { key: 'ArrowRight', bubbles: true }),
        );
    });
    expect(state()).toEqual([600, null, 'true']);

    act(() => next.click());
    act(() => previous.click());
    expect(state()).toEqual([300, null, null]);

    // Every slide is in the page, also those that are not visible.
    expect(
        [...container.querySelectorAll('[aria-roledescription=slide]')].map(
            (slide) => [slide.ariaLabel, slide.textContent],
        ),
    ).toEqual([
        ['1 / 3', 'a'],
        ['2 / 3', 'b'],
        ['3 / 3', 'c'],
    ]);

    Object.defineProperty(track, 'scrollWidth', { value: 300 });
    track.scrollLeft = 0;
    act(() => measure());
    expect(previous.parentElement!.className).toContain('hidden');
});

test('one that goes round moves by a slide, also when all of them are visible', () => {
    const container = document.body.appendChild(document.createElement('div'));
    // jsdom has neither.
    HTMLElement.prototype.scrollTo = function (this: HTMLElement, to: unknown) {
        this.scrollLeft = (to as ScrollToOptions).left!;
    } as typeof HTMLElement.prototype.scrollTo;
    act(() =>
        createRoot(container).render(
            <RenderBlock
                node={{
                    type: 'core/carousel',
                    props: { label: 'Cities', show: 'three', loop: true },
                    children: ['Tokyo', 'Kyoto', 'Nara'].map((text) => ({
                        type: 'core/text',
                        props: { text },
                        children: [],
                    })),
                }}
                components={components}
            />,
        ),
    );
    const track = container.querySelector<HTMLElement>('[tabindex="0"]')!;
    Object.defineProperties(track, {
        clientWidth: { value: 900, configurable: true },
        scrollWidth: { value: 900, configurable: true },
    });
    const place = () =>
        [...track.children].forEach((slide, index) =>
            Object.defineProperty(slide, 'offsetLeft', {
                value: index * 300,
                configurable: true,
            }),
        );
    const slides = () => {
        place();

        return [...track.children].map((slide) => slide.textContent);
    };
    const [previous, next] = container.querySelectorAll('button');
    expect(slides()).toEqual(['Tokyo', 'Kyoto', 'Nara']);
    expect([previous.ariaDisabled, next.ariaDisabled]).toEqual([null, null]);

    act(() => next.click());
    expect(slides()).toEqual(['Kyoto', 'Nara', 'Tokyo']);
    // The number is that of the slide, and not of its place.
    expect(track.firstElementChild!.ariaLabel).toBe('2 / 3');

    act(() => previous.click());
    slides();
    act(() => previous.click());
    expect(slides()).toEqual(['Nara', 'Tokyo', 'Kyoto']);

    // On a phone one is visible: after a swipe there is a slide on both sides.
    Object.defineProperty(track, 'scrollWidth', { value: 2700 });
    track.scrollLeft = 600;
    act(() => {
        track.dispatchEvent(new Event('scrollend'));
    });
    expect(slides()).toEqual(['Tokyo', 'Kyoto', 'Nara']);
});
