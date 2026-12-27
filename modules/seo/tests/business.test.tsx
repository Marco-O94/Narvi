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

const contactPage = { title: 'Reach us', path: '/contact' };

const show = (
    value: Facts,
    pages = [contactPage, { title: 'Who we are', path: '/about' }],
) =>
    act(() =>
        root.render(<Business facts={value} revision={3} pages={pages} />),
    );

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

const type = (id: string, value: string) =>
    act(() => {
        const input = document.getElementById(id) as HTMLInputElement;
        Object.getOwnPropertyDescriptor(
            HTMLInputElement.prototype,
            'value',
        )!.set!.call(input, value);
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });

test('days with the same hours are stored together, and each save follows the last one', () => {
    answer.flash = { revision: 4 };
    show(facts());
    type('hours-monday-0-opens', '09:00');
    type('hours-monday-0-closes', '18:00');
    press('Save');
    press('Save');

    expect(sent.mock.calls[0]).toMatchObject([
        '/admin/seo/business',
        {
            revision: 3,
            name: 'Oak',
            latitude: '41.9',
            hours: [
                { days: ['monday', 'friday'], opens: '09:00', closes: '18:00' },
            ],
            profiles: ['https://social.example/oak'],
        },
    ]);
    expect(sent.mock.calls[1][1].revision).toBe(4);
});

test('a day with a break has two rows of hours, and the focus follows it', () => {
    show(facts());
    press('Add a break');
    expect(document.activeElement?.id).toBe('hours-friday-1-opens');
    type('hours-friday-1-opens', '19:00');
    type('hours-friday-1-closes', '22:00');
    press('Save');
    expect(sent.mock.calls[0][1].hours).toEqual([
        { days: ['friday'], opens: '09:00', closes: '18:00' },
        { days: ['friday'], opens: '19:00', closes: '22:00' },
    ]);

    press('Remove the hours after the break of Friday');
    expect(document.getElementById('hours-friday-1-opens')).toBeNull();
    expect(document.activeElement?.id).toBe('hours-friday-0-closes');
});

test('the hours that an organization does not show are left as they are', () => {
    show(facts({ kind: 'organization' }));
    expect(document.body.textContent).not.toContain('Opening hours');
    press('Save');

    const stored = JSON.parse(JSON.stringify(sent.mock.calls[0][1]));
    expect(stored).not.toHaveProperty('hours');
    expect(stored).not.toHaveProperty('latitude');
});

test('the error of a row is said at the hours of each of its days', () => {
    answer.errors = { 'hours.1.closes': 'The closing time is required.' };
    show(
        facts({
            hours: [
                { days: ['monday'], opens: '09:00', closes: '18:00' },
                { days: ['friday', 'saturday'], opens: '10:00', closes: '' },
            ],
        }),
    );
    press('Save');

    const invalid = [...document.querySelectorAll('[aria-invalid]')];
    expect(
        invalid.map((control) => [
            control.id,
            document.getElementById(control.getAttribute('aria-describedby')!)
                ?.textContent,
        ]),
    ).toEqual([
        ['hours-friday-0-closes', 'The closing time is required.'],
        ['hours-saturday-0-closes', 'The closing time is required.'],
    ]);

    // From the notice at the top.
    act(() =>
        document.querySelector<HTMLElement>('[role="alert"] button')!.click(),
    );
    expect(document.activeElement?.id).toBe('hours');
});

test('the focus goes to the button that adds when the last row goes', () => {
    show(
        facts({
            exceptions: [
                { from: '2026-12-25', to: '2026-12-25', opens: '', closes: '' },
            ],
        }),
    );
    press('Remove');

    expect(document.querySelector('[aria-label="Row 1"]')).toBeNull();
    expect(document.activeElement?.textContent).toBe('Add days');
});

const field = (id: string) => document.getElementById(id) as HTMLInputElement;
const options = () => [...document.querySelectorAll('[role=option]')];
const choose = (id: string, text: string) => {
    act(() => field(id).click());
    act(() =>
        (
            options().find(({ textContent }) =>
                textContent?.startsWith(text),
            ) as HTMLElement
        ).click(),
    );
};

test('a page is one of those that visitors can open, and one that is gone stays until it is changed', () => {
    show(
        facts({
            about_page: '/old',
            contact_page: '/contact',
            policies_page: '/draft',
        }),
    );
    expect(field('about_page').value).toBe('/old');
    expect(document.body.textContent).toContain('cannot open this page now');
    expect(field('contact_page').value).toBe('Reach us (/contact)');

    choose('contact_page', 'No page');
    expect(field('contact_page').value).toBe('');
    type('policies_page', '/ab');
    expect(options().map(({ textContent }) => textContent)).toEqual([
        'Who we are/about',
    ]);
    choose('policies_page', 'Who we are');
    press('Save');

    const stored = JSON.parse(JSON.stringify(sent.mock.calls[0][1]));
    expect(stored).not.toHaveProperty('about_page');
    expect(stored).toMatchObject({
        contact_page: '',
        policies_page: '/about',
    });

    choose('about_page', 'No page');
    press('Save');
    expect(sent.mock.calls[1][1].about_page).toBe('');
});

test('a page that was chosen and is gone before the save is sent again, and not left out', () => {
    show(facts({ about_page: '/old' }));
    choose('about_page', 'Who we are');
    answer.errors = { about_page: 'No page has this path.' };
    press('Save');
    show(facts({ about_page: '/old' }), [contactPage]);
    press('Save');
    expect(sent.mock.calls[1][1].about_page).toBe('/about');
});
