// @vitest-environment jsdom
import { run } from 'axe-core';
import { act, useState } from 'react';
import { createRoot } from 'react-dom/client';
import type { Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, test, vi } from 'vite-plus/test';
import { ThemeEditor, useThemePreview } from '@/components/site/theme-editor';
import type { Theme } from '@/components/site/theme-editor';

vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);
vi.stubGlobal('matchMedia', () => ({
    matches: false,
    addEventListener: () => {},
    removeEventListener: () => {},
}));
vi.stubGlobal(
    'ResizeObserver',
    class {
        observe() {}
        unobserve() {}
        disconnect() {}
    },
);

type Answer = {
    onSuccess: (response: object) => void;
    onError: (errors: object) => void;
};

const { asked } = vi.hoisted(() => ({
    asked: [] as { theme: object; answer: Answer }[],
}));

vi.mock('@inertiajs/react', () => {
    let data = (): object => ({});

    return {
        useHttp: () => ({
            transform: (callback: typeof data) => {
                data = callback;
            },
            submit: (_: unknown, answer: Answer) => {
                asked.push({ ...(data() as { theme: object }), answer });

                return Promise.resolve();
            },
            cancel: () => {},
        }),
        usePage: () => ({ props: {} }),
    };
});
vi.mock('@/actions/App/Http/Controllers/Admin/SiteController', () => ({
    default: { previewTheme: () => ({}) },
}));

const saved: Theme = {
    // In the order in which PostgreSQL gives them back.
    primary: { dark: '#93c5fd', light: '#1d4ed8' },
    band: { dark: '#1a2a47', light: '#111f37' },
    neutral: 'cool',
    background: { light: null, dark: null },
    text: { light: null, dark: null },
    font_heading: 'inter',
    font_body: 'inter',
    radius: 'lg',
    density: 'compact',
    texture: 'none',
    texture_image: { light: null, dark: null },
};
const defaults: Theme = {
    ...saved,
    primary: { light: '#fd9401', dark: '#fd9401' },
    band: { light: '#111f37', dark: '#1a2a47' },
    neutral: 'warm',
    radius: 'md',
};
const options = {
    neutral: { warm: 'Warm', cool: 'Cool' },
    font: { inter: 'Inter' },
    radius: { md: 'Rounded', lg: 'Very rounded' },
    density: { compact: 'Compact' },
    texture: { none: 'None' },
};
const tokens = (primary: string) => ({
    tokens: {
        light: { '--primary': primary },
        dark: { '--primary': `${primary}-dark` },
    },
});

let root: Root;
let screen: HTMLElement;
let current: Theme;
let preview: ReturnType<typeof useThemePreview>;

function Editor() {
    const [theme, setTheme] = useState(saved);
    current = theme;
    preview = useThemePreview(theme);

    return (
        <ThemeEditor
            theme={theme}
            options={options}
            defaults={defaults}
            preview={preview}
            onChange={setTheme}
        />
    );
}

const field = (id: string) =>
    screen.querySelector<HTMLInputElement>(`#theme-${id}`)!;
const type = (id: string, value: string) => {
    Object.getOwnPropertyDescriptor(
        HTMLInputElement.prototype,
        'value',
    )!.set!.call(field(id), value);
    act(() => {
        field(id).dispatchEvent(new Event('input', { bubbles: true }));
    });
};
const press = (name: string) =>
    act(() =>
        [...screen.querySelectorAll('button')]
            .find((button) =>
                [button.ariaLabel, button.textContent].includes(name),
            )!
            .click(),
    );
const shown = () =>
    screen
        .querySelector('.text-foreground')!
        .closest<HTMLElement>('[style*="--primary"]')
        ?.style.getPropertyValue('--primary');
const answer = (respond: (answer: Answer) => void) => {
    act(() => {
        vi.advanceTimersByTime(400);
    });
    act(() => respond(asked.at(-1)!.answer));
};

beforeEach(() => {
    vi.useFakeTimers();
    asked.length = 0;
    screen = document.body.appendChild(document.createElement('div'));
    root = createRoot(screen);
    act(() => root.render(<Editor />));
    answer(({ onSuccess }) => onSuccess(tokens('#1d4ed8')));
});

afterEach(() => {
    act(() => root.unmount());
    document.body.replaceChildren();
    vi.useRealTimers();
});

test('the preview follows a change once the server has derived its colours', () => {
    expect(shown()).toBe('#1d4ed8');

    type('primary-light', '#0f766e');
    expect(current.primary).toEqual({ light: '#0f766e', dark: '#93c5fd' });
    expect(shown()).toBe('#1d4ed8');

    answer(({ onSuccess }) => onSuccess(tokens('#0f766e')));
    expect(asked.at(-1)!.theme).toEqual(current);
    expect(shown()).toBe('#0f766e');

    press('Dark');
    expect(shown()).toBe('#0f766e-dark');
});

test('a refused colour is marked at its field, and the last valid theme stays', () => {
    type('band-light', '#dc2626');
    answer(({ onError }) =>
        onError({ 'theme/band/light': 'The nearest shade is #b92020.' }),
    );

    expect(field('band-light').ariaInvalid).toBe('true');
    expect(screen.querySelector('#theme-band-light-error')!.textContent).toBe(
        'The nearest shade is #b92020.',
    );
    expect(field('band-dark').ariaInvalid).toBeNull();
    expect(shown()).toBe('#1d4ed8');
    expect(screen.querySelector('[role="status"]')!.textContent).toContain(
        'last valid theme',
    );

    // The answer was about the colour that is gone.
    type('band-light', '#b92020');
    expect(field('band-light').ariaInvalid).toBeNull();
    expect(screen.querySelector('[role="status"]')!.textContent).toBe('');
    answer(({ onSuccess }) => onSuccess(tokens('#b92020')));
    expect(shown()).toBe('#b92020');
});

test('a button takes the shade that passes, and leaves the keyboard at its colour', () => {
    type('band-light', '#808080');
    answer(({ onError }) =>
        onError({
            'theme/band/light':
                'Text on this colour has a contrast of 3.2:1 and needs 4.5:1. The nearest shade that passes is #616161.',
        }),
    );
    press('Use #616161 for Band colour, light theme');

    expect(current.band).toEqual({ dark: '#1a2a47', light: '#616161' });
    expect(field('band-light').ariaInvalid).toBeNull();
    expect(screen.textContent).not.toContain('Use #');
    expect(document.activeElement?.ariaLabel).toBe(
        'Pick: Band colour, light theme',
    );
});

test('the wheel over the preview moves the page to its end first', () => {
    const page = document.documentElement;
    const scrollBy = vi.fn();
    vi.stubGlobal('scrollBy', scrollBy);
    vi.spyOn(page, 'scrollHeight', 'get').mockReturnValue(1000);
    vi.spyOn(page, 'clientHeight', 'get').mockReturnValue(600);
    const turn = (deltaY: number, isZoom = false) => {
        const event = new WheelEvent('wheel', {
            deltaY,
            ctrlKey: isZoom,
            bubbles: true,
            cancelable: true,
        });
        screen.querySelector('[aria-label=Preview]')!.dispatchEvent(event);

        return event.defaultPrevented;
    };

    expect(turn(50)).toBe(true);
    expect(scrollBy).toHaveBeenCalledExactlyOnceWith(0, 50);
    expect(turn(-50)).toBe(false);
    expect(turn(50, true)).toBe(false);

    page.scrollTop = 400;
    expect(turn(50)).toBe(false);
    expect(scrollBy).toHaveBeenCalledOnce();
    page.scrollTop = 0;
    vi.restoreAllMocks();
});

test('the reasons of a refused save go away with the colour they are about', () => {
    act(() =>
        preview.report({
            name: 'The name field is required.',
            'theme/band/light':
                'The text does not have the expected form. The string should match pattern: ^#[0-9a-fA-F]{6}$',
        }),
    );
    expect(screen.querySelector('#theme-band-light-error')!.textContent).toBe(
        'Write a colour such as #1d4ed8.',
    );
    type('primary-light', '#0f766e');
    expect(field('band-light').ariaInvalid).toBe('true');
    type('band-light', '#111f37');
    // The same colour again, so it is refused still.
    expect(field('band-light').ariaInvalid).toBe('true');
    type('band-light', '#101010');
    expect(field('band-light').ariaInvalid).toBeNull();
});

test('the default comes back in the order of the saved theme, so the same theme is no change', () => {
    press('Back to the default');

    expect(current).toEqual(defaults);
    expect(Object.keys(current)).toEqual(Object.keys(saved));
    expect(Object.keys(current.primary)).toEqual(['dark', 'light']);
    expect(Object.keys(current.band)).toEqual(['dark', 'light']);
});

test('every control has a name', async () => {
    vi.useRealTimers();
    const { violations } = await run(screen, {
        // Not in jsdom, and the blocks of the example have their own check.
        rules: { 'color-contrast': { enabled: false } },
    });

    expect(violations.map(({ id, nodes }) => [id, nodes[0].html])).toEqual([]);
});

test('the colour of the page can be left to the family again', () => {
    act(() => type('background-light', '#fcf1e2'));
    expect(current.background).toEqual({ light: '#fcf1e2', dark: null });

    act(() => type('background-light', ''));
    expect(current.background).toEqual({ light: null, dark: null });
});
