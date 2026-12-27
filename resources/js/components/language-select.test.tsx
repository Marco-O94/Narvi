// @vitest-environment jsdom
import { act, useState } from 'react';
import { createRoot } from 'react-dom/client';
import type { Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, test, vi } from 'vite-plus/test';
import { LanguageSelect } from '@/components/language-select';
import { matching } from '@/components/search-select';

vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);

const sent = vi.fn();
let root: Root;
let screen: HTMLElement;

function Field({ chosen }: { chosen: string }) {
    const [value, setValue] = useState(chosen);

    return (
        <form onSubmit={sent}>
            <LanguageSelect
                id="language"
                required
                aria-invalid={undefined}
                aria-describedby={undefined}
                tags={['it', 'en', 'hy', 'pt-BR', 'italiano']}
                value={value}
                onChange={setValue}
            />
            <button>Save</button>
        </form>
    );
}

const field = () => screen.querySelector<HTMLInputElement>('#language')!;
const names = () =>
    [...screen.querySelectorAll('[role=option]')].map(
        ({ firstChild }) => firstChild?.firstChild?.textContent,
    );
const active = () =>
    document.getElementById(
        field().getAttribute('aria-activedescendant') ?? '-',
    )?.firstChild?.firstChild?.textContent;
const press = (key: string) =>
    act(() => {
        const event = new KeyboardEvent('keydown', {
            key,
            bubbles: true,
            cancelable: true,
        });

        // As a browser does.
        if (field().dispatchEvent(event) && key === 'Enter') {
            field().form!.requestSubmit();
        }
    });
const type = (text: string) =>
    act(() => {
        Object.getOwnPropertyDescriptor(
            HTMLInputElement.prototype,
            'value',
        )!.set!.call(field(), text);
        field().dispatchEvent(new Event('input', { bubbles: true }));
    });
const open = (chosen: string) => {
    screen = document.body.appendChild(document.createElement('div'));
    root = createRoot(screen);
    act(() => root.render(<Field chosen={chosen} />));
};

beforeEach(() => sent.mockClear());
afterEach(() => {
    act(() => root.unmount());
    screen.remove();
});

test('the list has every language by its name, and the keyboard chooses one without sending the form', () => {
    open('it');
    expect(field().value).toBe('Italian (it)');
    expect(names()).toEqual([]);

    press('Enter');
    expect(names()).toEqual([
        'Armenian',
        'Brazilian Portuguese',
        'English',
        'Italian',
        // As it is stored, from before there was a list.
        'italiano',
    ]);
    expect(active()).toBe('Italian');

    press('ArrowUp');
    expect(active()).toBe('English');
    press('Enter');
    expect(field().value).toBe('English (en)');
    expect(names()).toEqual([]);
    expect(sent).not.toHaveBeenCalled();
});

test('what is typed only searches, by name and by tag', () => {
    open('italiano');
    expect(field().value).toBe('italiano');

    type('portuguese br');
    expect(names()).toEqual(['Brazilian Portuguese']);
    expect(screen.querySelector('[role=status]')?.textContent).toBe('1 found');

    type('klingon');
    expect(screen.textContent).toContain('No language has this name');
    press('Enter');
    press('Escape');
    expect(field().value).toBe('italiano');

    type('eng');
    act(
        () =>
            void field().dispatchEvent(
                new Event('focusout', { bubbles: true }),
            ),
    );
    expect(field().value).toBe('italiano');
    expect(sent).not.toHaveBeenCalled();
});

test('the tag comes first, then what starts with the text', () => {
    const languages = [
        { value: 'hy', name: 'Armenian' },
        { value: 'en-GB', name: 'British English' },
        { value: 'en', name: 'English' },
    ];

    expect(matching(languages, ' EN ').map(({ value }) => value)).toEqual([
        'en',
        'en-GB',
        'hy',
    ]);
    expect(matching(languages, '')).toEqual(languages);
});
