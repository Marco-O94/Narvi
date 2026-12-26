// @vitest-environment jsdom
import { act } from 'react';
import type { ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import type { Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, test, vi } from 'vite-plus/test';
import Integrations from '@/pages/admin/integrations';
import type { Integration } from '@/pages/admin/integrations';

const { sent, flash } = vi.hoisted(() => {
    vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe() {}
            unobserve() {}
            disconnect() {}
        },
    );
    vi.stubGlobal('matchMedia', () => ({
        matches: false,
        addEventListener: () => {},
        removeEventListener: () => {},
    }));

    return { sent: vi.fn(), flash: {} as Record<string, unknown> };
});

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    usePage: () => ({ flash }),
    Form: ({
        action,
        transform = (data) => data,
        onSuccess,
        children,
    }: {
        action: string;
        transform?: (data: object) => object;
        onSuccess?: () => void;
        children: (state: object) => ReactNode;
    }) => (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                sent(action, transform({}));
                onSuccess?.();
            }}
        >
            {children({ errors: {}, processing: false })}
        </form>
    ),
}));
vi.mock('@/routes/admin/integrations', () => ({ index: () => '' }));
vi.mock('@/actions/App/Http/Controllers/Admin/IntegrationController', () => {
    const to =
        (action: string) =>
        ({ module, name }: { module: string; name: string }) => ({
            action: `${action} ${module}/${name}`,
        });

    return {
        default: {
            update: { form: to('update') },
            destroy: { form: to('destroy') },
            refuse: { form: to('refuse') },
            test: { form: to('test') },
        },
    };
});

const integration = (changed: Partial<Integration> = {}): Integration => ({
    name: 'demo/statistics',
    group: 'Statistics',
    title: 'Demo',
    description: 'Counts the visits.',
    visitor_data: 'Addresses go to Demo.',
    schema: {
        type: 'object',
        required: ['property'],
        properties: { property: { type: 'string', maxLength: 20 } },
    },
    settings: null,
    secrets: [
        {
            name: 'key',
            label: 'Key',
            hint: null,
            required: true,
            saved: false,
            for: null,
        },
    ],
    testable: true,
    messages: null,
    connected_at: null,
    worked_at: null,
    failed_at: null,
    error: null,
    proposal: null,
    proposed_at: null,
    ...changed,
});

let container: HTMLElement;
let root: Root;

beforeEach(() => {
    container = document.createElement('div');
    document.body.append(container);
    root = createRoot(container);
});

afterEach(() => {
    act(() => root.unmount());
    container.remove();
    sent.mockClear();
    delete flash.tested;
});

const show = (...integrations: Integration[]) =>
    act(() => root.render(<Integrations integrations={integrations} />));

/** By its name for screen readers. */
const button = (label: string) =>
    [...document.querySelectorAll<HTMLElement>('button')].find(
        ({ ariaLabel, textContent }) => (ariaLabel ?? textContent) === label,
    )!;
const press = (label: string) => act(() => button(label).click());

test('a group is there only when it has something', () => {
    show();
    expect(container.querySelector('h2')).toBeNull();
    expect(container.textContent).toContain('No integrations');

    show(
        integration(),
        integration({ name: 'demo/ads', group: 'Advertising' }),
    );
    expect(
        [...container.querySelectorAll('thead th:first-child')].map(
            (heading) => heading.textContent,
        ),
    ).toEqual(['Statistics', 'Advertising']);
});

test('what an agent proposes is compared, filled in, and saved by a person', () => {
    show(
        integration({
            settings: { property: 'A-1' },
            proposal: { property: 'A-2' },
            secrets: [
                {
                    name: 'key',
                    label: 'Key',
                    hint: null,
                    required: true,
                    saved: true,
                    for: null,
                },
                {
                    name: 'token',
                    label: 'Token',
                    hint: null,
                    required: true,
                    saved: true,
                    for: 'property',
                },
            ],
        }),
    );
    expect(container.textContent).toContain('PropertyNow: A-1It would be: A-2');
    expect(sent).not.toHaveBeenCalled();

    press('Connect Demo');
    const sheet = document.querySelector('[role="dialog"]')!;
    expect(sheet.querySelector<HTMLInputElement>('input')!.value).toBe('A-2');
    expect(sheet.querySelector('input[type="password"]')).not.toBeNull();
    // The saved token does not go to who the agent proposes.
    expect(
        [...sheet.querySelectorAll('input[type="password"]')].map(
            (input) => (input as HTMLInputElement).required,
        ),
    ).toEqual([false, true]);
    expect(sheet.textContent).toContain('was for another “Property”');
    expect(sheet.textContent).toContain('Filled in by the agentProperty');
    expect(sheet.textContent).toContain('Addresses go to Demo.');
    expect(sheet.textContent).toContain(
        'I agree that this data is sent to Demo',
    );

    sheet.querySelectorAll<HTMLInputElement>(
        'input[type="password"]',
    )[1].value = 'new';
    act(() => sheet.querySelector('form')!.requestSubmit());
    expect(sent).toHaveBeenLastCalledWith('update demo/statistics', {
        settings: { property: 'A-2' },
    });
});

test('the address for the messages of a service is there before it is connected', () => {
    show(
        integration({
            messages: {
                address: 'https://example.com/messages',
                hint: 'Add it at Demo.',
            },
        }),
    );
    press('Connect Demo');
    const sheet = document.querySelector('[role="dialog"]')!;
    expect(
        sheet.querySelector<HTMLInputElement>('input[readonly]')!.value,
    ).toBe('https://example.com/messages');
    expect(sheet.textContent).toContain('Add it at Demo.');
});

test('the focus stays on the service when the button that was pressed goes away', async () => {
    const connected = integration({
        connected_at: '2026-12-24T10:00:00+00:00',
        proposal: { property: 'A-2' },
    });
    show(connected);

    for (const [label, after] of [
        [
            'Refuse the settings proposed for Demo',
            { ...connected, proposal: null },
        ],
        ['Disconnect Demo', integration()],
    ] as const) {
        if (label === 'Disconnect Demo') {
            press('Demo');
        }

        act(() => button(label).focus());
        press(label);
        await act(async () => {
            [...document.querySelectorAll('[role="dialog"]')]
                .at(-1)!
                .querySelector('form')!
                .requestSubmit();
            root.render(<Integrations integrations={[after]} />);
            await new Promise((done) => setTimeout(done, 50));
        });
        expect(document.activeElement).toBe(
            button(after.connected_at ? 'Demo' : 'Connect Demo'),
        );
    }
});

test('the state is that of the last answer', () => {
    const connected = integration({
        connected_at: '2026-12-24T10:00:00+00:00',
        worked_at: '2026-12-24T10:00:00+00:00',
        failed_at: '2026-12-24T11:00:00+00:00',
        error: 'Demo refused the key.',
    });
    flash.tested = {
        name: 'demo/statistics',
        ok: false,
        sent: 'A test event',
        received: 'Demo refused the key.',
    };
    show(connected);
    expect(container.textContent).toContain('Not working');
    expect(container.textContent).toContain('Sent: A test event');

    show({ ...connected, worked_at: '2026-12-24T12:00:00+00:00' });
    expect(container.textContent).not.toContain('Not working');
    expect(container.textContent).toContain('Works');
    press('Demo');
    expect(document.querySelector('[role="dialog"]')?.textContent).toContain(
        'Demo refused the key.',
    );

    act(() =>
        document
            .querySelector<HTMLElement>(
                'button[aria-label="Send a test to Demo"]',
            )!
            .closest('form')!
            .requestSubmit(),
    );
    expect(sent).toHaveBeenLastCalledWith('test demo/statistics', {});
});
