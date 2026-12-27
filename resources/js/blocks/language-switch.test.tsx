// @vitest-environment jsdom
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { renderToStaticMarkup } from 'react-dom/server';
import { afterEach, expect, test, vi } from 'vite-plus/test';
import { components } from '@/blocks/components';
import { RenderBlock } from '@/blocks/render';

vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);

const block = (look?: 'names' | 'codes' | 'menu', href = '/en/about') => (
    <RenderBlock
        node={{
            type: 'core/language-switch',
            props: look ? { look } : {},
            children: [],
            data: {
                label: 'Languages',
                labelLanguage: 'en',
                languages: [
                    {
                        language: 'pt-BR',
                        name: 'Português (Brasil)',
                        href: '/sobre',
                        current: true,
                    },
                    {
                        language: 'en',
                        name: 'English',
                        href,
                        current: false,
                    },
                ],
            },
        }}
        components={components}
    />
);
const draw = (...args: Parameters<typeof block>) =>
    renderToStaticMarkup(block(...args)).replace(/ class="[^"]*"/g, '');

afterEach(() => (document.body.innerHTML = ''));

test('each language is a link that says its language, and one is the current', () => {
    const html = draw();

    expect(html).toContain('<nav aria-label="Languages" lang="en">');
    expect(html).toContain(
        '<a href="/sobre" lang="pt-BR" hrefLang="pt-BR" aria-current="true"><span>Português (Brasil)</span></a>',
    );
    expect(html).toContain(
        '<a href="/en/about" lang="en" hrefLang="en"><span>English</span></a>',
    );
    expect(html).not.toContain('<details');
});

test('a code keeps the name of the language for a screen reader', () => {
    expect(draw('codes')).toContain(
        '<span>PT-BR<span> Português (Brasil)</span></span>',
    );
});

test('the menu opens without JavaScript and shows the current language while it is closed', () => {
    const html = draw('menu');

    expect(html).toMatch(
        /<details[^>]*><summary>.*<span>Languages: <\/span><span lang="pt-BR">Português \(Brasil\)<\/span>.*<\/summary><ul role="list">/,
    );
    expect(html.match(/<a /g)).toHaveLength(2);
});

test('the menu closes with Escape and when the focus leaves it, so that it covers no link', () => {
    document.body.innerHTML = '<div></div><a href="/next">Next</a>';
    act(() => createRoot(document.querySelector('div')!).render(block('menu')));
    const menu = document.querySelector('details')!;
    const [first, last, next] = document.querySelectorAll('a');
    const focus = (element: HTMLElement) => act(() => element.focus());

    menu.open = true;
    focus(first);
    focus(last);
    expect(menu.open).toBe(true);
    // The focus goes nowhere, as before a click on a link in Safari.
    act(() => last.blur());
    expect(menu.open).toBe(true);
    focus(last);
    focus(next);
    expect(menu.open).toBe(false);

    menu.open = true;
    focus(last);
    act(() => {
        last.dispatchEvent(
            new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }),
        );
    });
    expect(menu.open).toBe(false);
    expect(document.activeElement).toBe(menu.querySelector('summary'));
});

test('an address that a browser would run is not a link', () => {
    expect(draw('names', 'javascript:alert(1)')).not.toContain('javascript');
});
