// @vitest-environment jsdom
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { afterEach, expect, test, vi } from 'vite-plus/test';
import { components } from '@/blocks/components';
import { RenderBlock } from '@/blocks/render';

vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);

const text = (value: string) => ({
    type: 'core/text',
    props: { text: value },
    children: [],
});

function draw(labels: string[], texts: string[]) {
    const container = document.body.appendChild(document.createElement('div'));

    act(() =>
        createRoot(container).render(
            <RenderBlock
                node={{
                    type: 'core/tabs',
                    props: { label: 'Seasons', labels },
                    children: texts.map(text),
                }}
                components={components}
            />,
        ),
    );
}

const selected = () =>
    document.querySelector('[role=tab][aria-selected=true]')!.textContent;
const visible = () =>
    [...document.querySelectorAll('[role=tabpanel]:not([hidden])')].map(
        (panel) => panel.textContent,
    );
const press = (key: string) =>
    act(() => {
        document.activeElement!.dispatchEvent(
            new KeyboardEvent('keydown', { key, bubbles: true }),
        );
    });

afterEach(() => (document.body.innerHTML = ''));

test('the keys move the focus and open the tab', () => {
    draw(['A', 'B', 'C'], ['first', 'second', 'third']);
    expect([selected(), visible()]).toEqual(['A', ['first']]);

    act(() => document.querySelector<HTMLElement>('[role=tab]')!.focus());

    for (const [key, label, panel] of [
        ['ArrowRight', 'B', 'second'],
        ['End', 'C', 'third'],
        ['ArrowRight', 'A', 'first'],
        ['ArrowLeft', 'C', 'third'],
        ['Home', 'A', 'first'],
    ]) {
        press(key);
        expect([
            selected(),
            document.activeElement!.textContent,
            visible(),
        ]).toEqual([label, label, [panel]]);
    }

    // One stop for the Tab key.
    expect(document.querySelectorAll('[role=tab][tabindex="0"]')).toHaveLength(
        1,
    );
});

test('a click opens a tab, which names its panel', () => {
    draw(['A', 'B'], ['first', 'second']);
    act(() => document.querySelectorAll<HTMLElement>('[role=tab]')[1].click());

    const panel = document.querySelector('[role=tabpanel]:not([hidden])')!;
    expect(panel.textContent).toBe('second');
    expect(
        document.getElementById(panel.getAttribute('aria-labelledby')!)!
            .textContent,
    ).toBe('B');
});

test('no child is lost when there are more than the labels', () => {
    draw(['A', 'B'], ['first', 'second', 'third']);
    act(() => document.querySelectorAll<HTMLElement>('[role=tab]')[1].click());

    expect(visible()).toEqual(['secondthird']);
});
