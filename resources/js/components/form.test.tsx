// @vitest-environment jsdom
import type { FormComponentRef } from '@inertiajs/core';
import { act, createRef, useState } from 'react';
import type { ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import type { Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, test, vi } from 'vite-plus/test';
import { FieldRow } from '@/components/field-row';
import { Form } from '@/components/form';
import { Violations } from '@/components/violations';
import { useFreshErrors, useForm } from '@/hooks/use-form';

vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);
vi.mock('@inertiajs/react', async (original) => ({
    ...(await original<object>()),
    usePage: () => ({ flash: {} }),
}));

let root: Root;
let screen: HTMLElement;

const show = (page: ReactNode) => act(() => root.render(page));
const type = (id: string, value: string) => {
    const field = screen.querySelector<HTMLInputElement>(`#${id}`)!;
    Object.getOwnPropertyDescriptor(
        HTMLInputElement.prototype,
        'value',
    )!.set!.call(field, value);
    act(() => {
        field.dispatchEvent(new Event('input', { bubbles: true }));
    });
};
const press = (text: string) =>
    act(() =>
        [...screen.querySelectorAll('button')]
            .find(({ textContent }) => textContent === text)!
            .click(),
    );
const errors = () =>
    [...screen.querySelectorAll('p.text-danger')].map(
        ({ textContent }) => textContent,
    );

beforeEach(() => {
    screen = document.body.appendChild(document.createElement('div'));
    root = createRoot(screen);
});

afterEach(() => {
    act(() => root.unmount());
    screen.remove();
});

const row = (name: string, label: string, error: string | undefined) => (
    <FieldRow id={name} label={label} error={error}>
        {(control) => <input {...control} name={name} />}
    </FieldRow>
);

test('an error of a form goes away when its field changes, and the others stay', () => {
    const form = createRef<FormComponentRef>();

    function Page() {
        const [kind, setKind] = useState('photo');

        return (
            <Form ref={form} action="/">
                {({ errors }) => (
                    <>
                        {row('alt', 'Alternative text', errors.alt)}
                        {row('license_url', 'License', errors.license_url)}
                        {/* A list of the panel, whose choice is in a state. */}
                        <input type="hidden" name="kind" value={kind} />
                        <button type="button" onClick={() => setKind('ai')}>
                            AI
                        </button>
                        {errors.kind && (
                            <p className="text-danger">{errors.kind}</p>
                        )}
                    </>
                )}
            </Form>
        );
    }
    const refuse = () =>
        act(() =>
            form.current!.setError({
                alt: 'Too long.',
                license_url: 'The license url field must be a valid URL.',
                kind: 'Unknown.',
            }),
        );

    show(<Page />);
    type('license_url', 'example.com');
    refuse();
    expect(errors()).toEqual([
        'Too long.',
        'Start with https://, without spaces.',
        'Unknown.',
    ]);

    type('license_url', 'https://example.com');
    expect(errors()).toEqual(['Too long.', 'Unknown.']);

    press('AI');
    expect(errors()).toEqual(['Too long.']);

    // The server refuses the new values with the same words.
    refuse();
    expect(errors()).toHaveLength(3);
});

test('an error stays when the form empties its field, as it does with a wrong password', () => {
    const form = createRef<FormComponentRef>();
    show(
        <Form ref={form} action="/">
            {({ errors }) => row('password', 'Password', errors.password)}
        </Form>,
    );
    type('password', 'wrong');
    act(() => {
        form.current!.setError('password', 'The password is incorrect.');
        form.current!.reset('password');
    });
    expect(screen.querySelector('input')!.value).toBe('');
    expect(errors()).toEqual(['The password is incorrect.']);

    type('password', 'r');
    expect(errors()).toEqual([]);
});

test('that the two passwords are not the same goes away when either changes', () => {
    const form = createRef<FormComponentRef>();
    show(
        <Form ref={form} action="/">
            {({ errors }) => (
                <>
                    {row('name', 'Name', errors.name)}
                    {row('password', 'New password', errors.password)}
                    {row(
                        'password_confirmation',
                        'New password, again',
                        errors.password_confirmation,
                    )}
                </>
            )}
        </Form>,
    );
    type('password', 'one');
    type('password_confirmation', 'on');
    act(() =>
        form.current!.setError(
            'password',
            'The password field confirmation does not match.',
        ),
    );
    type('name', 'Ada');
    expect(errors()).toEqual(['The two are not the same.']);
    type('password_confirmation', 'one');
    expect(errors()).toEqual([]);
});

test('the reasons that are of no field go away with any change', () => {
    const form = createRef<FormComponentRef>();
    show(
        <Form ref={form} action="/">
            {({ errors }) => (
                <>
                    {row('package', 'Package', undefined)}
                    <Violations errors={errors} />
                </>
            )}
        </Form>,
    );
    act(() =>
        form.current!.setError({
            'violations/0': 'one.zip: Unexpected entry.',
            revision: 'The site was changed.',
        }),
    );
    expect(errors()).toEqual([
        'one.zip: Unexpected entry.',
        'The site was changed.',
    ]);
    type('package', 'two.zip');
    // A change does not help against this one.
    expect(errors()).toEqual(['The site was changed.']);
});

test('a form that keeps its values in a state follows the same rule', () => {
    let form: ReturnType<
        typeof useForm<{
            revision: number;
            lines: { price: string }[];
            hours: Record<string, string>;
        }>
    >;

    function Page() {
        form = useForm({
            revision: 1,
            lines: [{ price: '' }, { price: 'x' }],
            hours: { monday: '9' } as Record<string, string>,
        });

        return null;
    }
    show(<Page />);
    act(() =>
        form.setError({
            revision: 'It was changed.',
            'lines.0.price': 'Write a price.',
            'lines.1.price': 'Write a number.',
            // Of a row that only the server knows.
            'hours.2.opens': 'Write a time.',
            other: 'Of no field.',
        } as never),
    );
    const left = () => Object.keys(form.errors);
    expect(left()).toHaveLength(5);

    act(() => form.setData('lines', [{ price: '5' }, { price: 'x' }]));
    expect(left()).toEqual(['revision', 'lines.1.price', 'hours.2.opens']);

    act(() => form.setData('hours', { monday: '10' }));
    expect(left()).toEqual(['revision', 'lines.1.price']);

    act(() => form.setData('lines', [{ price: '5' }]));
    expect(left()).toEqual(['revision']);
});

test('the values can be somewhere else, under paths with a slash', () => {
    const refused = { 'theme/band/light': 'Too close.' };
    let set: (theme: object) => void;

    function Page() {
        const [theme, setTheme] = useState<object>({ band: { light: '#888' } });
        set = setTheme;

        return Object.values(useFreshErrors(refused, { theme }));
    }
    show(<Page />);
    expect(screen.textContent).toBe('Too close.');
    act(() => set({ band: { light: '#888', dark: '#000' } }));
    expect(screen.textContent).toBe('Too close.');
    act(() => set({ band: { light: '#616161' } }));
    expect(screen.textContent).toBe('');
});
