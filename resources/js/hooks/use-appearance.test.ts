// @vitest-environment jsdom
import { expect, test, vi } from 'vite-plus/test';
import { fixAppearance, initializeTheme } from '@/hooks/use-appearance';

let onChange = () => {};
const device = { dark: true };
vi.stubGlobal('matchMedia', () => ({
    matches: device.dark,
    addEventListener: (_: string, listener: () => void) => {
        onChange = listener;
    },
}));

const { documentElement: html } = document;

test('a page with its own colours keeps them, and the next page is again as the visitor prefers', () => {
    // As the server sends it to a visitor in the dark.
    fixAppearance('light');
    initializeTheme();
    expect(html.classList.contains('dark')).toBe(false);
    expect(html.style.colorScheme).toBe('light');

    onChange();
    expect(html.classList.contains('dark')).toBe(false);

    fixAppearance(undefined);
    expect(html.classList.contains('dark')).toBe(true);

    device.dark = false;
    fixAppearance('dark');
    expect(html.classList.contains('dark')).toBe(true);
});
