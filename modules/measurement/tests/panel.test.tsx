// @vitest-environment jsdom
import { act, useState } from 'react';
import type { ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import type { Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, test, vi } from 'vite-plus/test';
import Consent from '@/pages/modules/measurement/consent';
import type { Tool } from '@/pages/modules/measurement/consent';

const { sent } = vi.hoisted(() => {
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

    return { sent: vi.fn() };
});

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    router: { on: () => () => {} },
    usePage: () => ({ props: { auth: { user: { name: 'Marta' } } } }),
    Form: ({
        children,
    }: {
        children: (state: { errors: object; processing: boolean }) => ReactNode;
    }) => <form>{children({ errors: {}, processing: false })}</form>,
    useForm: (initial: Record<string, unknown>) => {
        // eslint-disable-next-line react-hooks/rules-of-hooks
        const [data, setData] = useState(initial);
        let transform = (value: Record<string, unknown>) => value;

        return {
            data,
            errors: {},
            processing: false,
            setData: (name: string, value: unknown) =>
                setData((current) => ({ ...current, [name]: value })),
            transform: (callback: typeof transform) => {
                transform = callback;
            },
            put: (
                address: string,
                { onSuccess }: { onSuccess: (page: object) => void },
            ) => {
                sent(address, transform(data));
                onSuccess({ flash: { version: 5 } });
            },
        };
    },
}));

const tool = (changed: Partial<Tool> = {}): Tool => ({
    name: 'demo/visits',
    title: 'Visits',
    purpose: 'statistics',
    leaves: ['_v_'],
    hosts: ['https://visits.example'],
    signed: null,
    ...changed,
});

let root: Root;

const show = (tools: Tool[], missingBlocks: string[] = []) =>
    act(() =>
        root.render(
            <Consent
                version={4}
                languages={[
                    {
                        language: 'it',
                        words: { title: 'Va bene?' },
                        defaults: { accept: 'Accetta' },
                    },
                ]}
                policyPage="/privacy"
                tools={tools}
                missingBlocks={missingBlocks}
            />,
        ),
    );
const button = (name: string) =>
    [...document.querySelectorAll('button')].find(
        ({ textContent }) => textContent === name,
    );
const press = (name: string) => act(async () => button(name)?.click());

beforeEach(() => {
    sent.mockClear();
    root = createRoot(document.body.appendChild(document.createElement('div')));
});

afterEach(() => {
    act(() => root.unmount());
    document.body.innerHTML = '';
});

test('the words are saved with the version they are based on', async () => {
    show([]);
    expect(
        document.querySelector<HTMLInputElement>('#it-accept')?.placeholder,
    ).toBe('Accetta');

    await press('Save');
    await press('Save');
    expect(sent.mock.calls).toEqual([
        [
            '/admin/measurement/consent',
            {
                version: 4,
                policy_page: '/privacy',
                words: { it: { title: 'Va bene?' } },
            },
        ],
        ['/admin/measurement/consent', expect.objectContaining({ version: 5 })],
    ]);
});

test('a person signs that a tool needs no consent, by name and after a tick', async () => {
    show([tool()]);
    await press('State no consent needed');

    expect(document.body.textContent).toContain('I, Marta, state that Visits');
    expect(button('Sign')?.getAttribute('aria-disabled')).toBe('true');

    await act(async () =>
        document
            .querySelector<HTMLElement>('[role="dialog"] [role="checkbox"]')
            ?.click(),
    );
    expect(button('Sign')?.hasAttribute('aria-disabled')).toBe(false);
});

test('a tool for advertising cannot be exempted, and a statement on old settings does not count', () => {
    show([
        tool({ purpose: 'marketing' }),
        tool({
            name: 'demo/b',
            signed: {
                by: 'Marta',
                at: '2026-05-04T10:00:00+00:00',
                counts: false,
            },
        }),
    ]);

    expect(
        [...document.querySelectorAll('button')].filter(
            ({ textContent }) => textContent === 'State no consent needed',
        ),
    ).toHaveLength(1);
    expect(document.body.textContent).toContain('Its settings have changed');
    expect(document.body.textContent).not.toContain('Nobody is asked');
});

test('the preview shows the words as they are written, and a tool for advertising only as an example', async () => {
    show([]);
    const preview = () =>
        document.querySelector('aside [lang="it"].\\@container');
    expect(preview()).toBeNull();

    await act(async () =>
        document.querySelector<HTMLElement>('#as-if')?.click(),
    );
    expect(preview()?.textContent).toContain('Va bene?');
    expect(preview()?.textContent).toContain('Accetta');

    show([tool({ purpose: 'marketing' })]);
    expect(preview()?.textContent).toContain('Visits');
    expect(document.querySelector('#as-if')).toBeNull();
});

test('it says when the question is nowhere, only while there is something to ask', () => {
    show([tool()], ['measurement/consent', 'measurement/choices']);
    expect(document.body.textContent).toContain('Nobody is asked yet');

    show([], ['measurement/consent', 'measurement/choices']);
    expect(document.body.textContent).not.toContain('Nobody is asked yet');
});
