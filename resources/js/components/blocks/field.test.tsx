// @vitest-environment jsdom
import { act, useState } from 'react';
import { createRoot } from 'react-dom/client';
import { expect, test, vi } from 'vite-plus/test';
import { ObjectFields } from '@/components/blocks/field';
import { isBlank } from '@/components/blocks/schema';
import type { Props, PropSchema } from '@/components/blocks/schema';

vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);

const media = [
    { id: 1, src: '/storage/media/chair.jpg', name: 'a.jpg', alt: 'A chair' },
    { id: 2, src: '/storage/media/table.jpg', name: 'b.jpg', alt: null },
];

vi.mock('@inertiajs/react', () => ({
    useHttp: () => ({ submit: () => Promise.resolve({ linked: true, media }) }),
}));

function edit(properties: Record<string, PropSchema>, initial: Props = {}) {
    const container = document.createElement('div');
    let current = initial;

    function Editor() {
        const [value, setValue] = useState(initial);
        current = value;

        return (
            <ObjectFields
                schema={{ type: 'object', properties }}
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

const image: Record<string, PropSchema> = {
    src: { type: 'string', format: 'image' },
    alt: { type: 'string' },
};

/** Open the picker and choose the image with this alternative text or name. */
async function pick(editor: ReturnType<typeof edit>, name: string) {
    editor.click('Choose Src from the library');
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

test('the address of an image can be typed', () => {
    const editor = edit(image, { src: '/images/a.jpg' });
    expect(editor.container.querySelector('input')!.value).toBe(
        '/images/a.jpg',
    );
});
