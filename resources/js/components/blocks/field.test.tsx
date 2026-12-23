// @vitest-environment jsdom
import { act, useState } from 'react';
import { createRoot } from 'react-dom/client';
import { expect, test, vi } from 'vite-plus/test';
import { ObjectFields } from '@/components/blocks/field';
import { isBlank } from '@/components/blocks/schema';
import type { Props, PropSchema } from '@/components/blocks/schema';

vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);

const images = [
    { id: 1, src: '/storage/media/chair.jpg', name: 'a.jpg', alt: 'A chair' },
    { id: 2, src: '/storage/media/table.jpg', name: 'b.jpg', alt: null },
];

const submit = vi.fn(({ url }: { url: string }) => {
    const search = new URLSearchParams(url.split('?')[1]).get('search') ?? '';
    const link = (label: string, to: string | null) => ({
        label,
        url: to,
        active: false,
    });

    if (url.startsWith('/admin/pages/links')) {
        return Promise.resolve({
            data: [{ title: 'About us', path: '/about', published: false }],
            links: [],
            search,
        });
    }

    return Promise.resolve({
        linked: true,
        media: {
            data: images.filter(({ name }) => name.includes(search)),
            links: [
                link('Previous', null),
                link('1', '/library?page=1'),
                link('2', '/library?page=2'),
                link('Next', '/library?page=2'),
            ],
            from: 1,
            to: 2,
            total: 4,
            search,
        },
    });
});

vi.mock('@inertiajs/react', () => ({
    useHttp: () => ({ submit, processing: false }),
}));

function edit(
    properties: Record<string, PropSchema>,
    initial: Props = {},
    required: string[] = [],
) {
    const container = document.createElement('div');
    let current = initial;

    function Editor() {
        const [value, setValue] = useState(initial);
        current = value;

        return (
            <ObjectFields
                schema={{ type: 'object', properties, required }}
                value={value}
                path=""
                errors={{}}
                onChange={setValue}
            />
        );
    }

    act(() => createRoot(container).render(<Editor />));

    return {
        container,
        value: () => current,
        click: (name: string) =>
            act(() =>
                [...container.querySelectorAll('button')]
                    .find(
                        (button) =>
                            (button.ariaLabel ?? button.textContent) === name,
                    )!
                    .click(),
            ),
    };
}

test('a value is blank only when leaving it out means the same', () => {
    expect(isBlank({ type: 'string' }, '')).toBe(true);
    expect(isBlank({ type: 'boolean' }, false)).toBe(true);
    expect(isBlank({ type: 'array' }, [])).toBe(true);

    expect(isBlank({ type: 'string', enum: ['', 'a'] }, '')).toBe(false);
    expect(isBlank({ type: 'boolean', enum: [true, false] }, false)).toBe(
        false,
    );
    expect(isBlank({ type: 'array', default: ['one'] }, [])).toBe(false);
});

test('an optional object is added, also with its defaults, and removed', () => {
    const editor = edit({
        cta: {
            type: 'object',
            required: ['label', 'tone'],
            properties: {
                label: { type: 'string' },
                tone: { type: 'string', enum: ['info'], default: 'info' },
            },
        },
    });

    expect(editor.container.querySelector('input, textarea')).toBeNull();

    editor.click('Add Cta');
    expect(editor.value()).toEqual({ cta: { label: '', tone: 'info' } });

    editor.click('Remove Cta');
    expect(editor.value()).toEqual({});
});

test('one of a few numbers is a row of buttons, and pressing the chosen one keeps it', () => {
    const editor = edit(
        { level: { type: 'integer', enum: [1, 2, 3] } },
        { level: 2 },
        ['level'],
    );
    const group = editor.container.querySelector('[role=radiogroup]')!;
    expect(group.getAttribute('aria-label')).toBe('Level');
    expect(group.querySelector('[aria-checked=true]')?.textContent).toBe('2');

    editor.click('3');
    expect(editor.value()).toEqual({ level: 3 });
    editor.click('3');
    expect(editor.value()).toEqual({ level: 3 });
});

test('a list shows its default and can be emptied', () => {
    const editor = edit({
        tags: {
            type: 'array',
            items: { type: 'string', maxLength: 20 },
            default: ['one', 'two'],
        },
    });

    expect(
        [...editor.container.querySelectorAll('input')].map(
            ({ value }) => value,
        ),
    ).toEqual(['one', 'two']);

    editor.click('Remove Tags 1');
    expect(editor.value()).toEqual({ tags: ['two'] });

    editor.click('Remove Tags 1');
    expect(editor.value()).toEqual({ tags: [] });
});

test('an item with fields shows its text and is closed, and a new one is open', () => {
    const editor = edit(
        {
            links: {
                type: 'array',
                items: {
                    type: 'object',
                    required: ['label'],
                    properties: { label: { type: 'string', maxLength: 20 } },
                },
            },
        },
        { links: [{ label: 'About' }] },
    );
    expect(editor.container.querySelector('input')).toBeNull();

    editor.click('About');
    expect(editor.container.querySelector('input')!.value).toBe('About');

    editor.click('About');
    editor.click(' Add item');
    expect(editor.container.querySelectorAll('input')).toHaveLength(1);
    expect(editor.container.querySelector('input')!.value).toBe('');
});

test('the names of HTML are said in plain words, and an address has one line', () => {
    const editor = edit({
        buttonHref: { type: 'string', pattern: '^/[a-z]*$' },
        text: { type: 'string', pattern: '\\S' },
    });

    expect(editor.container.textContent).toContain('Button link');
    expect(editor.container.querySelectorAll('input')).toHaveLength(1);
    expect(editor.container.querySelectorAll('textarea')).toHaveLength(1);
});

test('removing the last item of a list moves the focus to the button that adds one', () => {
    const editor = edit(
        { tags: { type: 'array', items: { type: 'string' }, maxItems: 1 } },
        { tags: ['one'] },
    );
    document.body.append(editor.container);

    editor.click('Remove Tags 1');
    expect(document.activeElement?.textContent).toBe(' Add item');
    editor.container.remove();
});

test('an item moves up and down, and the focus goes with it', () => {
    const editor = edit(
        {
            links: {
                type: 'array',
                items: {
                    type: 'object',
                    properties: { label: { type: 'string', maxLength: 20 } },
                },
            },
        },
        { links: [{ label: 'a' }, { label: 'b' }, { label: 'c' }] },
    );
    document.body.append(editor.container);
    const labels = () =>
        (editor.value().links as Props[]).map(({ label }) => label).join('');

    editor.click('a');
    editor.click('Move Links 1 down');
    expect(labels()).toBe('bac');
    expect(document.activeElement?.ariaLabel).toBe('Move Links 2 down');
    // The one that was open stays open.
    expect(editor.container.querySelector('input')!.value).toBe('a');

    editor.click('Move Links 2 down');
    editor.click('Move Links 3 down');
    expect(labels()).toBe('bca');
    editor.click('Move Links 3 up');
    expect(labels()).toBe('bac');
    editor.container.remove();
});

const image: Record<string, PropSchema> = {
    src: { type: 'string', format: 'image' },
    alt: { type: 'string' },
};

/** Open the picker and choose the image with this alternative text or name. */
async function pick(editor: ReturnType<typeof edit>, name: string) {
    editor.click('Choose Image from the library');
    // The library answers in a later task.
    await act(() => new Promise((resolve) => setTimeout(resolve)));
    act(() =>
        document
            .querySelector<HTMLImageElement>(`img[alt="${name}"]`)!
            .closest('button')!
            .click(),
    );
}

test('an image from the library brings its alternative text when there is none', async () => {
    const empty = edit(image, { src: '', alt: '' });
    await pick(empty, 'A chair');
    expect(empty.value()).toEqual({
        src: '/storage/media/chair.jpg',
        alt: 'A chair',
    });

    // Replacing the image keeps what the author has now.
    await pick(empty, 'b.jpg');
    expect(empty.value()).toEqual({
        src: '/storage/media/table.jpg',
        alt: 'A chair',
    });
});

test('an image without a sibling for its alternative text sets only itself', async () => {
    const editor = edit({ src: image.src });
    await pick(editor, 'A chair');
    expect(editor.value()).toEqual({ src: '/storage/media/chair.jpg' });
});

test('the picker searches and opens the other pages of the library', async () => {
    const editor = edit({ src: image.src });
    editor.click('Choose Image from the library');
    const settle = () =>
        act(() => new Promise((resolve) => setTimeout(resolve)));
    await settle();

    const input = document.querySelector<HTMLInputElement>(
        'input[type="search"]',
    )!;
    act(() => {
        // React listens to the setter of the element.
        Object.getOwnPropertyDescriptor(
            HTMLInputElement.prototype,
            'value',
        )!.set!.call(input, 'b.jpg');
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });
    act(() => {
        input.dispatchEvent(
            new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }),
        );
    });
    await settle();

    expect(submit.mock.lastCall![0].url).toBe(
        '/admin/media/library?search=b.jpg',
    );
    expect(document.querySelector('img[alt="A chair"]')).toBeNull();
    expect(document.querySelector('img[alt="b.jpg"]')).not.toBeNull();

    act(() =>
        document
            .querySelector<HTMLButtonElement>('button[aria-label="Next page"]')!
            .click(),
    );
    await settle();
    expect(submit.mock.lastCall![0].url).toBe('/library?page=2');
});

test('the address of an image can be typed', () => {
    const editor = edit(image, { src: '/images/a.jpg' });
    expect(editor.container.querySelector('input')!.value).toBe(
        '/images/a.jpg',
    );
});

test('a value that an unfinished draft holds in the wrong form can be replaced', () => {
    const editor = edit(
        {
            tags: { type: 'array', items: { type: 'string', maxLength: 20 } },
            links: {
                type: 'array',
                items: {
                    type: 'object',
                    properties: { label: { type: 'string', maxLength: 20 } },
                },
            },
            cta: { type: 'object', properties: { label: { type: 'string' } } },
        },
        { tags: 'one', links: ['two'], cta: [] },
    );

    editor.click('Add Cta');
    expect(editor.value()).toEqual({ tags: 'one', links: ['two'], cta: {} });
});

test('a text with bold, italic and links has more than one line', () => {
    const { container } = edit({ text: { type: 'string', format: 'inline' } });

    expect(container.querySelector('textarea')).not.toBeNull();
});

test('a link is typed, or is a page of the site', async () => {
    const editor = edit({ buttonHref: { type: 'string' } }, {});
    editor.click('Button link: choose a page of this site');
    await act(() => new Promise((resolve) => setTimeout(resolve)));
    act(() =>
        [...document.querySelectorAll('button')]
            .find(({ textContent }) => textContent.includes('/about, draft'))!
            .click(),
    );
    expect(editor.value()).toEqual({ buttonHref: '/about' });
});
