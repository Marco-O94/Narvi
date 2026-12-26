// @vitest-environment jsdom
import { act, useState } from 'react';
import type { ComponentProps } from 'react';
import { createRoot } from 'react-dom/client';
import type { Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, test, vi } from 'vite-plus/test';
import { SearchField } from '@/components/search-field';

vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);

const platform = (name: string) =>
    vi.spyOn(navigator, 'platform', 'get').mockReturnValue(name);

let root: Root;
let screen: HTMLElement;
let searched: string[];
let change: (value: string) => void;

function Screen(props: Partial<ComponentProps<typeof SearchField>>) {
    const [value, setValue] = useState('');
    change = setValue;

    return (
        <>
            <SearchField
                label="Search the blocks"
                value={value}
                onSearch={(text) => {
                    searched.push(text);
                    setValue(text);
                }}
                {...props}
            />
            <input id="other" />
        </>
    );
}

const show = (props: Partial<ComponentProps<typeof SearchField>> = {}) =>
    act(() => root.render(<Screen {...props} />));
const field = () => screen.querySelector<HTMLInputElement>('[type=search]')!;
const type = (text: string) => {
    Object.getOwnPropertyDescriptor(
        HTMLInputElement.prototype,
        'value',
    )!.set!.call(field(), text);
    act(() => {
        field().dispatchEvent(new Event('input', { bubbles: true }));
    });
};
const press = (target: Element, key: string, held: KeyboardEventInit = {}) => {
    const event = new KeyboardEvent('keydown', {
        key,
        bubbles: true,
        cancelable: true,
        ...held,
    });
    act(() => {
        target.dispatchEvent(event);
    });

    return event;
};

beforeEach(() => {
    searched = [];
    platform('Win32');
    screen = document.body.appendChild(document.createElement('div'));
    root = createRoot(screen);
});

afterEach(() => {
    act(() => root.unmount());
    document.body.replaceChildren();
    vi.restoreAllMocks();
});

test('it searches while somebody types, and says how many it found', () => {
    show({ results: 2 });
    const status = () => screen.querySelector('[role=status]')!.textContent;
    expect(status()).toBe('');

    type('h');
    type('he');
    expect(searched).toEqual(['h', 'he']);
    expect(status()).toBe('2 results');
});

test('a list of the server is searched when Enter is pressed, and not at each letter', () => {
    const sent = vi.fn();
    act(() =>
        root.render(
            // It can be among the fields of a form that is not its own.
            <form onSubmit={sent}>
                <Screen onEnter />
            </form>,
        ),
    );

    type('home');
    expect(searched).toEqual([]);
    expect(press(field(), 'Enter').defaultPrevented).toBe(true);
    expect(searched).toEqual(['home']);
    expect(sent).not.toHaveBeenCalled();
});

test('its button clears the search, and gives the focus back', () => {
    show({ onEnter: true });
    expect(screen.querySelector('button')).toBeNull();

    type('home');
    press(field(), 'Enter');
    act(() => screen.querySelector('button')!.click());
    expect(field().value).toBe('');
    expect(searched).toEqual(['home', '']);
    expect(document.activeElement).toBe(field());
});

test('a search that changes elsewhere, such as by Back, is in the field', () => {
    show({ onEnter: true });
    type('unfinished');
    act(() => change('home'));
    expect(field().value).toBe('home');
});

test('the shortcut is shown as the keyboard writes it, and goes to the field', () => {
    show({ shortcut: true });
    const other = screen.querySelector<HTMLInputElement>('#other')!;
    expect(screen.querySelector('kbd')!.textContent).toBe('Ctrl K');
    expect(field().getAttribute('aria-keyshortcuts')).toBe('Control+K');

    other.focus();
    press(other, 'k');
    expect(document.activeElement).toBe(other);
    expect(press(other, 'k', { ctrlKey: true }).defaultPrevented).toBe(true);
    expect(document.activeElement).toBe(field());

    // It gives its place to the button that clears.
    type('home');
    expect(screen.querySelector('kbd')).toBeNull();
});

test('on a Mac the shortcut is of the command key, and Ctrl K stays that of the system', () => {
    platform('MacIntel');
    show({ shortcut: true });
    const other = screen.querySelector<HTMLInputElement>('#other')!;
    expect(screen.querySelector('kbd')!.textContent).toBe('⌘K');

    other.focus();
    expect(press(other, 'k', { ctrlKey: true }).defaultPrevented).toBe(false);
    expect(document.activeElement).toBe(other);
    press(other, 'k', { metaKey: true });
    expect(document.activeElement).toBe(field());
});

test('the shortcut is of the dialog that is open, and not of the screen under it', () => {
    show({ shortcut: true });
    const dialog = document.body.appendChild(document.createElement('div'));
    dialog.setAttribute('role', 'dialog');
    const inside = dialog.appendChild(document.createElement('button'));
    inside.focus();
    expect(press(inside, 'k', { ctrlKey: true }).defaultPrevented).toBe(false);
    expect(document.activeElement).toBe(inside);
});

test('without a shortcut nothing is shown and no key is taken', () => {
    show();
    expect(screen.querySelector('kbd')).toBeNull();
    expect(press(document.body, 'k', { ctrlKey: true }).defaultPrevented).toBe(
        false,
    );
});

test('while a search of the server is typed and not sent, the Enter key is shown', () => {
    show({ onEnter: true, shortcut: true });
    const keys = () => screen.querySelector('kbd')?.textContent;
    expect(keys()).toBe('Ctrl K');

    type('home');
    expect(keys()).toBe('↵');

    press(field(), 'Enter');
    expect(keys()).toBeUndefined();
});

test('a search that runs at each letter never shows the Enter key', () => {
    show();
    type('home');
    expect(screen.querySelector('kbd')).toBeNull();
});
