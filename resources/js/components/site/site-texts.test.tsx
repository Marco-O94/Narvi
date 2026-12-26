// @vitest-environment jsdom
import { act, useState } from 'react';
import type { ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import type { Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, test, vi } from 'vite-plus/test';
import SiteTexts from '@/pages/admin/site-texts';

vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);

const sent = vi.fn();
const answer = vi.hoisted(() => ({ errors: {} as Record<string, string> }));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ children }: { children: ReactNode }) => <a>{children}</a>,
    router: { on: () => () => {} },
    useHttp: () => ({ submit: () => Promise.resolve() }),
    useForm: (initial: Record<string, unknown>) => {
        // eslint-disable-next-line react-hooks/rules-of-hooks
        const [data, setData] = useState(initial);
        // eslint-disable-next-line react-hooks/rules-of-hooks
        const [errors, setErrors] = useState({});

        return {
            data,
            errors,
            isDirty: false,
            processing: false,
            setData: (name: string, value: unknown) =>
                setData((current) => ({ ...current, [name]: value })),
            submit: (to: string) => {
                sent(to, data);
                setErrors(answer.errors);
            },
        };
    },
}));
vi.mock('@/routes/admin/site', () => ({ edit: () => '/admin/site' }));
vi.mock('@/routes/admin/pages', () => ({ trash: () => '/trash' }));
vi.mock('@/actions/App/Http/Controllers/Admin/SiteController', () => ({
    default: {
        updateTexts: ({ query }: { query: { language: string } }) =>
            `/admin/site/texts?language=${query.language}`,
        revision: { url: () => '/admin/site/revision' },
    },
}));

let root: Root;
let screen: HTMLElement;

const show = (texts: Parameters<typeof SiteTexts>[0]['texts']) =>
    act(() =>
        root.render(
            <SiteTexts language="en" main="it" texts={texts} revision={3} />,
        ),
    );
const field = (label: string) =>
    [...screen.querySelectorAll('label')].find(
        ({ textContent }) => textContent === label,
    )!.control as HTMLInputElement;
const type = (label: string, text: string) => {
    Object.getOwnPropertyDescriptor(
        HTMLInputElement.prototype,
        'value',
    )!.set!.call(field(label), text);
    act(() => {
        field(label).dispatchEvent(new Event('input', { bubbles: true }));
    });
};
const save = () =>
    act(() => {
        screen
            .querySelector('form')!
            .dispatchEvent(
                new Event('submit', { bubbles: true, cancelable: true }),
            );
    });

beforeEach(() => {
    answer.errors = {};
    sent.mockClear();
    screen = document.body.appendChild(document.createElement('div'));
    root = createRoot(screen);
});

afterEach(() => {
    act(() => root.unmount());
    screen.remove();
});

test('each text has a field in its language, and a save sends them by the text of the site', () => {
    show([
        { part: 'header', text: 'Casa', translation: 'Home', inline: false },
        { part: 'header', text: 'E/o', translation: null, inline: false },
        {
            part: 'footer',
            text: 'Scrivi a [noi](/contatti)',
            translation: null,
            inline: true,
        },
    ]);

    expect(
        [...screen.querySelectorAll('h2')].map(
            ({ textContent }) => textContent,
        ),
    ).toEqual(['Header', 'Footer']);
    expect(field('Casa').value).toBe('Home');
    expect(field('Casa').lang).toBe('en');
    expect(screen.querySelector('label span')!.getAttribute('lang')).toBe('it');
    // What a person must keep is said where there is something to keep.
    expect(screen.textContent!.match(/Keep the marks/g)).toHaveLength(1);

    type('Casa', '');
    type('E/o', 'And/or');
    answer.errors = { 'texts/en/E~1o': 'Too long.' };
    save();
    expect(sent).toHaveBeenCalledExactlyOnceWith(
        '/admin/site/texts?language=en',
        {
            revision: 3,
            texts: {
                en: {
                    Casa: '',
                    'E/o': 'And/or',
                    'Scrivi a [noi](/contatti)': '',
                },
            },
        },
    );

    const described = field('E/o').getAttribute('aria-describedby')!;
    expect(field('E/o').getAttribute('aria-invalid')).toBe('true');
    expect(screen.querySelector(`#${described}`)!.textContent).toBe(
        'Too long.',
    );
    type('E/o', 'Or');
    expect(field('E/o').getAttribute('aria-invalid')).toBeNull();
});

test('a refused text stays marked while another one changes', () => {
    const texts = ['Scrivi a noi. Rispondiamo in 24/48 ore.', 'Casa'];
    show(
        texts.map((text) => ({
            part: 'footer',
            text,
            translation: 'No',
            inline: false,
        })),
    );
    answer.errors = {
        'texts/en/Scrivi a noi. Rispondiamo in 24~148 ore.': 'Too long.',
        'texts/en/Casa': 'Too long.',
    };
    save();
    const marked = () =>
        texts.filter((text) => field(text).ariaInvalid === 'true');
    expect(marked()).toEqual(texts);

    type('Casa', 'Home');
    expect(marked()).toEqual([texts[0]]);
    type(texts[0], 'Write to us.');
    expect(marked()).toEqual([]);
});

test('a language that shows nothing of the site has nothing to save', () => {
    show([]);
    expect(screen.textContent).toContain('Nothing to translate');
    expect(screen.querySelector('button')).toBeNull();
});
