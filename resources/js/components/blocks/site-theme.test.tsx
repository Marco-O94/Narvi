// @vitest-environment jsdom
import { act } from 'react';
import type { ReactElement } from 'react';
import { createRoot } from 'react-dom/client';
import type { Root } from 'react-dom/client';
import { afterEach, expect, test, vi } from 'vite-plus/test';
import { BlockStage } from '@/components/blocks/block-stage';
import { SiteThemeProvider } from '@/components/blocks/site-theme';

vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);
vi.stubGlobal('matchMedia', () => ({ matches: false }));
vi.stubGlobal(
    'ResizeObserver',
    class {
        observe() {}
        disconnect() {}
    },
);

const { props, appearance } = vi.hoisted(() => ({
    props: {} as { siteTheme?: object },
    appearance: { resolvedAppearance: 'light' },
}));

vi.mock('@inertiajs/react', () => ({ usePage: () => ({ props }) }));
vi.mock('@/hooks/use-appearance', () => ({ useAppearance: () => appearance }));

let root: Root;

/** The colour that a block in the preview reads, and the one around the preview. */
function primary(element: ReactElement) {
    const container = document.body.appendChild(document.createElement('div'));
    root = createRoot(container);
    act(() => root.render(element));
    const read = (element: Element | null) =>
        element
            ?.closest<HTMLElement>('[style*="--primary:"]')
            ?.style.getPropertyValue('--primary');

    return [read(container.querySelector('.text-foreground')), read(container)];
}

afterEach(() => {
    act(() => root.unmount());
    document.body.replaceChildren();
    appearance.resolvedAppearance = 'light';
});

const stage = (
    <BlockStage
        tree={[
            {
                type: 'core/heading',
                props: { text: 'Oak', level: 1 },
                children: [],
            },
        ]}
        width={1280}
    />
);

test('a preview has the theme of the site in the appearance of the panel, which keeps its own look', () => {
    props.siteTheme = {
        light: { '--primary': '#111111' },
        dark: { '--primary': '#eeeeee' },
    };
    expect(primary(stage)).toEqual(['#111111', undefined]);

    act(() => root.unmount());
    appearance.resolvedAppearance = 'dark';
    expect(primary(stage)[0]).toBe('#eeeeee');
});

test('an unsaved theme takes the place of the saved one', () => {
    props.siteTheme = { light: { '--primary': '#111111' }, dark: {} };

    expect(
        primary(
            <SiteThemeProvider
                value={{ '--primary': '#1d4ed8' } as React.CSSProperties}
            >
                {stage}
            </SiteThemeProvider>,
        )[0],
    ).toBe('#1d4ed8');
});

test('a screen without a theme shows the default one', () => {
    delete props.siteTheme;

    expect(primary(stage)[0]).toBeUndefined();
});
