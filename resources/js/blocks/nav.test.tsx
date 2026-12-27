// @vitest-environment jsdom
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { afterEach, expect, test, vi } from 'vite-plus/test';
import { components } from '@/blocks/components';
import { RenderBlock } from '@/blocks/render';

vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);
afterEach(() => (document.body.innerHTML = ''));

/** The navigation in the page, and its menu when it has one. */
function show(props: Record<string, unknown>) {
    const page = document.body.appendChild(document.createElement('div'));
    act(() =>
        createRoot(page).render(
            <RenderBlock
                node={{
                    type: 'core/nav',
                    props: {
                        label: 'Main',
                        links: [
                            { label: 'Home', href: '/' },
                            { label: 'Prices', href: '/#prices' },
                        ],
                        ...props,
                    },
                    children: [],
                }}
                components={components}
            />,
        ),
    );

    return { page, menu: page.querySelector('details') };
}

test('without a fold the links are there once', () => {
    const { page, menu } = show({});

    expect(menu).toBeNull();
    expect(page.querySelectorAll('a')).toHaveLength(2);
});

test('a fold shows the links or the button of a menu, by the width of the page', () => {
    const { page, menu } = show({ fold: 'phone' });
    const row = page.querySelector('nav > ul')!;

    expect([...row.classList]).toEqual(
        expect.arrayContaining(['hidden', '@2xl:flex']),
    );
    expect(menu!.classList).toContain('@2xl:hidden');
    // Closed, so nobody meets the links twice. The state of a <summary> is told by the browser.
    expect(menu!.open).toBe(false);
    expect(menu!.querySelector('summary')!.textContent).toBe('Menu');
    expect([...menu!.querySelectorAll('a')].map((a) => a.textContent)).toEqual([
        'Home',
        'Prices',
    ]);
});

test('the menu closes with Escape, which gives the focus back, and when a link is pressed', () => {
    const { menu } = show({ fold: 'phone', menuLabel: 'Sfoglia' });
    const button = menu!.querySelector('summary')!;
    const link = menu!.querySelectorAll('a')[1];

    expect(button.textContent).toBe('Sfoglia');

    menu!.open = true;
    link.focus();
    act(() => {
        link.dispatchEvent(
            new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }),
        );
    });
    expect(menu!.open).toBe(false);
    expect(document.activeElement).toBe(button);

    menu!.open = true;
    act(() => link.click());
    expect(menu!.open).toBe(false);
});

test('a press elsewhere closes the menu, also on what takes no focus', () => {
    const { page, menu } = show({ fold: 'phone', menuLook: 'icon' });
    const press = (element: Element) =>
        act(() => {
            element.dispatchEvent(new Event('pointerdown', { bubbles: true }));
        });

    // The word is there for who does not see the lines.
    expect(menu!.querySelector('summary')!.textContent).toBe('Menu');

    menu!.open = true;
    press(menu!.querySelector('ul')!);
    expect(menu!.open).toBe(true);

    press(page);
    expect(menu!.open).toBe(false);
});
