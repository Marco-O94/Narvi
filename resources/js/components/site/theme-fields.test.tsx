// @vitest-environment jsdom
import { act, useState } from 'react';
import { createRoot } from 'react-dom/client';
import { expect, test, vi } from 'vite-plus/test';
import { PageThemeFields } from '@/components/site/theme-fields';
import type { PageTheme } from '@/components/site/theme-fields';

vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);
vi.mock('@/components/blocks/image-input', () => ({
    ImageInput: () => <input />,
}));

test('all that a page has of its own is shown, and can be taken away one by one', () => {
    let theme: PageTheme | null = null;

    function Fields() {
        const [value, setValue] = useState<PageTheme | null>({
            background: { light: '#fcf1e2', dark: null },
            font_heading: 'source-serif-4',
            // As the database gives it back.
            primary: { dark: '#e0604f', light: '#b12a19' },
        });
        theme = value;

        return (
            <PageThemeFields
                value={value}
                tokens={undefined}
                errors={{}}
                onChange={setValue}
            />
        );
    }

    const container = document.body.appendChild(document.createElement('div'));
    act(() => createRoot(container).render(<Fields />));
    const press = (name: string) => {
        const button = [...container.querySelectorAll('button')].find(
            (button) => (button.ariaLabel ?? button.textContent) === name,
        )!;
        button.focus();
        act(() => button.click());
    };
    const items = () =>
        [...container.querySelectorAll('li')].map(
            ({ firstElementChild }) => firstElementChild!.textContent,
        );
    expect(items()).toEqual([
        'Main colour#b12a19 / #e0604f',
        'Font of titlesSource serif 4',
    ]);

    press('Take away: Font of titles');
    expect(items()).toEqual(['Main colour#b12a19 / #e0604f']);
    expect(document.activeElement!.id).toBe('theme-background-light');

    press('Use the theme of the site');
    expect(theme).toBeNull();
    expect(document.activeElement!.id).toBe('theme-background-light');
});
