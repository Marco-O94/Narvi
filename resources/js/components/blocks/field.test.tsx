// @vitest-environment jsdom
import { act, useState } from 'react';
import { createRoot } from 'react-dom/client';
import { expect, test, vi } from 'vite-plus/test';
import { ObjectFields } from '@/components/blocks/field';
import { isBlank } from '@/components/blocks/schema';
import type { Props, PropSchema } from '@/components/blocks/schema';

vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);

function edit(properties: Record<string, PropSchema>) {
    const container = document.createElement('div');
    let current: Props = {};

    function Editor() {
        const [value, setValue] = useState<Props>({});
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
