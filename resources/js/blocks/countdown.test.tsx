// @vitest-environment jsdom
import { act } from 'react';
import { createRoot, hydrateRoot } from 'react-dom/client';
import { renderToString } from 'react-dom/server';
import { afterEach, beforeEach, expect, test, vi } from 'vite-plus/test';
import { components } from '@/blocks/components';
import { RenderBlock } from '@/blocks/render';

vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);

const block = (props: object = {}) => (
    <RenderBlock
        node={{
            type: 'core/countdown',
            props: {
                date: '2027-01-02T00:00:00+01:00',
                endedText: 'It has started.',
                ...props,
            },
            children: [],
        }}
        components={components}
    />
);

const figures = (container: Element) =>
    [...container.querySelectorAll('.tabular-nums')].map(
        (figure) => figure.textContent,
    );

beforeEach(() => vi.useFakeTimers({ now: new Date('2026-12-31T21:58:59Z') }));
afterEach(() => {
    vi.useRealTimers();
    vi.restoreAllMocks();
});

test.each([
    ['days', ['2']],
    ['days-hours-minutes', ['1', '1', '2']],
    ['with-seconds', ['1', '1', '1', '1']],
])('it counts the %s that are left', (units, expected) => {
    const container = document.createElement('div');
    const root = createRoot(container);
    act(() => root.render(block({ units })));

    expect(figures(container)).toEqual(expected);
    act(() => root.unmount());
});

test('the sentence takes its place at the date, and the clock stops with the block', () => {
    vi.setSystemTime(new Date('2027-01-01T22:59:58Z'));
    const container = document.createElement('div');
    const root = createRoot(container);
    act(() => root.render(block({ units: 'with-seconds' })));
    expect(figures(container)).toEqual(['0', '0', '0', '2']);

    act(() => {
        vi.advanceTimersByTime(1000);
    });
    expect(figures(container)).toEqual(['0', '0', '0', '1']);

    act(() => {
        vi.advanceTimersByTime(1000);
    });
    expect(container.textContent).toBe('It has started.');

    act(() => root.unmount());
    expect(vi.getTimerCount()).toBe(0);
});

test('the server and the browser write the same, whatever the time', () => {
    const log = vi.spyOn(console, 'error').mockImplementation(() => {});
    const container = document.createElement('div');
    container.innerHTML = renderToString(block({ title: 'New Year' }));
    expect(container.querySelector('time')!.dateTime).toBe(
        '2027-01-02T00:00:00+01:00',
    );
    expect(figures(container)).toEqual(['–', '–', '–']);

    vi.setSystemTime(new Date('2028-01-01T00:00:00Z'));
    act(() => {
        hydrateRoot(container, block({ title: 'New Year' }));
    });

    expect(container.textContent).toBe('It has started.');
    expect(log).not.toHaveBeenCalled();
});
