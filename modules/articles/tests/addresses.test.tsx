// @vitest-environment jsdom
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import type { Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, test, vi } from 'vite-plus/test';
import Addresses from '@/pages/modules/articles/addresses';

const { sent, refusal } = vi.hoisted(() => {
    vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);
    vi.stubGlobal('matchMedia', () => ({
        matches: false,
        addEventListener() {},
        removeEventListener() {},
    }));

    return {
        sent: vi.fn(),
        refusal: { errors: {} as Record<string, string> },
    };
});

vi.mock('@inertiajs/react', async () => {
    const { useState } = await import('react');

    return {
        Head: () => null,
        router: { on: () => () => {} },
        useForm: (initial: object) => {
            const [data, setData] = useState(initial);

            return {
                data,
                errors: refusal.errors,
                isDirty: false,
                processing: false,
                setData: (name: string, value: unknown) =>
                    setData((data) => ({ ...data, [name]: value })),
                put: (address: string) => sent(address, data),
            };
        },
    };
});

let root: Root;
const italian = {
    language: 'it',
    start: '',
    base: 'articles',
    word: 'category',
};
const portuguese = {
    language: 'pt-BR',
    start: '/pt-br',
    base: 'artigos',
    word: 'tema',
};
const show = (languages = [italian, portuguese]) =>
    act(async () =>
        root.render(<Addresses revision={3} languages={languages} />),
    );
const paths = () =>
    [...document.querySelectorAll('dd')].map((path) => path.textContent);

beforeEach(() => {
    root = createRoot(document.body.appendChild(document.createElement('div')));
});

afterEach(async () => {
    await act(async () => root.unmount());
    document.body.innerHTML = '';
    refusal.errors = {};
    vi.clearAllMocks();
});

test('it shows what the addresses will be, and sends the words of every language', async () => {
    await show();
    const base = document.querySelector<HTMLInputElement>('#it-base')!;
    await act(async () => {
        Object.getOwnPropertyDescriptor(
            HTMLInputElement.prototype,
            'value',
        )!.set!.call(base, 'articoli');
        base.dispatchEvent(new Event('input', { bubbles: true }));
    });

    expect(paths()).toEqual([
        '/articoli/spring-roses',
        '/articoli/category/garden-tips',
        '/articoli/feed.xml',
        '/pt-br/artigos/spring-roses',
        '/pt-br/artigos/tema/garden-tips',
        '/pt-br/artigos/feed.xml',
    ]);
    expect(document.body.textContent).toContain(
        'The articles you already have stay where they are',
    );

    await act(async () =>
        document
            .querySelector('form')!
            .dispatchEvent(
                new Event('submit', { bubbles: true, cancelable: true }),
            ),
    );
    expect(sent).toHaveBeenCalledWith('/admin/articles/addresses', {
        revision: 3,
        languages: {
            it: { base: 'articoli', word: 'category' },
            'pt-BR': { base: 'artigos', word: 'tema' },
        },
    });
});

test('a refusal is under the field of its language', async () => {
    refusal.errors = { 'languages.pt-BR.base': 'Choose another word.' };
    await show();

    expect(document.querySelector('#pt-BR-base-error')?.textContent).toBe(
        'Choose another word.',
    );
    expect(document.querySelector('#it-base-error')?.textContent).toBeFalsy();
});

test('a language that the site gets or loses meanwhile does not break the screen', async () => {
    await show([italian]);
    await show([italian, portuguese]);
    expect(paths()).toContain('/pt-br/artigos/feed.xml');
    await show([portuguese]);
    expect(paths()).toHaveLength(3);

    refusal.errors = { languages: 'The languages of the site changed.' };
    await show([portuguese]);
    const alert = document.querySelector('[role="alert"]');
    expect(alert?.textContent).toContain('The languages of the site changed.');
    expect(alert?.querySelector('button')?.textContent).toBe('Reload');
});
