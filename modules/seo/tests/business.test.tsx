// @vitest-environment jsdom
import { act, useState } from 'react';
import { createRoot } from 'react-dom/client';
import type { Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, test, vi } from 'vite-plus/test';
import Business from '@/pages/modules/seo/business';
import type { Facts } from '@/pages/modules/seo/business';

const { sent, answer } = vi.hoisted(() => {
    vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);
    vi.stubGlobal('scrollTo', () => {});
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe() {}
            unobserve() {}
            disconnect() {}
        },
    );

    return {
        sent: vi.fn(),
        answer: { flash: {}, errors: {} as Record<string, string> },
    };
});

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    router: { on: () => () => {} },
    useForm: (initial: Record<string, unknown>) => {
        // eslint-disable-next-line react-hooks/rules-of-hooks
        const [data, setData] = useState(initial);
        // eslint-disable-next-line react-hooks/rules-of-hooks
        const [errors, setErrors] = useState({});
        let transform = (value: Record<string, unknown>) => value;

        return {
            data,
            errors,
            processing: false,
            setData: (name: string, value: unknown) =>
                setData((current) => ({ ...current, [name]: value })),
            transform: (callback: typeof transform) => {
                transform = callback;
            },
            put: (
                address: string,
                {
                    onSuccess,
                    onError,
                }: {
                    onSuccess: (page: object) => void;
                    onError: () => void;
                },
            ) => {
                sent(address, transform(data));
                setErrors(answer.errors);

                if (Object.keys(answer.errors).length > 0) {
                    onError();
                } else {
                    onSuccess({ flash: answer.flash });
                }
            },
        };
    },
}));

const facts = (changed: Partial<Facts> = {}) =>
    ({
        kind: 'local_business',
        name: 'Oak',
        latitude: 41.9,
        hours: [{ days: ['friday'], opens: '09:00', closes: '18:00' }],
        exceptions: [],
        profiles: ['https://social.example/oak'],
        ...changed,
    }) as Facts;

let root: Root;

const show = (value: Facts) =>
    act(() => root.render(<Business facts={value} revision={3} />));

const press = (name: string) =>
    act(() => {
        [...document.querySelectorAll('button')]
            .find((button) => button.textContent?.trim().startsWith(name))
            ?.click();
    });

beforeEach(() => {
    sent.mockClear();
    answer.flash = {};
    answer.errors = {};
    root = createRoot(document.body.appendChild(document.createElement('div')));
});

afterEach(() => {
    act(() => root.unmount());
    document.body.innerHTML = '';
});

test('days are kept in the order of the week, and each save follows the last one', () => {
    answer.flash = { revision: 4 };
    show(facts());
    act(() =>
        document
            .querySelector<HTMLElement>('[aria-label="Days of row 1"] button')
            ?.click(),
    );
    press('Save');
    press('Save');

    expect(sent.mock.calls[0]).toMatchObject([
        '/admin/seo/business',
        {
            revision: 3,
            name: 'Oak',
            latitude: '41.9',
            hours: [{ days: ['monday', 'friday'] }],
            profiles: ['https://social.example/oak'],
        },
    ]);
    expect(sent.mock.calls[1][1].revision).toBe(4);
});

test('the hours that an organization does not show are left as they are', () => {
    show(facts({ kind: 'organization' }));
    expect(document.body.textContent).not.toContain('Opening hours');
    press('Save');

    expect(sent.mock.calls[0][1]).not.toHaveProperty('hours');
    expect(sent.mock.calls[0][1]).not.toHaveProperty('latitude');
});

test('every error of a row is said at its field', () => {
    answer.errors = {
        'hours.1.days': 'Choose the days.',
        'hours.1.opens': 'The opening time is required.',
        'hours.1.closes': 'The closing time is required.',
    };
    show(facts());
    press('Add hours');
    press('Save');

    expect(
        document.querySelector('[aria-label="Row 2"]')?.textContent,
    ).toContain('The opening time is required.');
    expect(
        document.querySelector('[aria-label="Row 1"]')?.textContent,
    ).not.toContain('required');

    const described = [
        ...document.querySelectorAll('[aria-label="Row 2"] [aria-describedby]'),
    ].map((control) => [
        control.getAttribute('aria-invalid'),
        document.getElementById(control.getAttribute('aria-describedby')!)
            ?.textContent,
    ]);
    expect(described).toEqual([
        [null, 'Choose the days.'],
        ['true', 'The opening time is required.'],
        ['true', 'The closing time is required.'],
    ]);
    expect(
        document.querySelectorAll('[aria-label="Row 1"] [aria-invalid]'),
    ).toHaveLength(0);
});

test('the focus goes to the button that adds when the last row goes', () => {
    show(facts());
    press('Remove');

    expect(document.querySelector('[aria-label="Row 1"]')).toBeNull();
    expect(document.activeElement?.textContent).toBe('Add hours');
});
