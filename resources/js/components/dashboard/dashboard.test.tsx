// @vitest-environment jsdom
import { readFileSync } from 'node:fs';
import { act } from 'react';
import type { ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import type { Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, test, vi } from 'vite-plus/test';
import type { Section } from '@/components/dashboard/layout';
import { TooltipProvider } from '@/components/ui/tooltip';
import { speak } from '@/lib/t';
import Dashboard from '@/pages/dashboard';

vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);
vi.stubGlobal('scrollBy', () => {});
// Asked for by an open tooltip, and missing in jsdom.
vi.stubGlobal(
    'ResizeObserver',
    class {
        observe() {}
        unobserve() {}
        disconnect() {}
    },
);

const sent = vi.hoisted(() => vi.fn());
/** What a click sends without a form, and what follows. */
const visited = vi.hoisted(() =>
    vi.fn((_: object, { onSuccess }: { onSuccess: () => void }) => onSuccess()),
);
/** Why the server refuses the next save. */
const refusal = vi.hoisted(() => ({ errors: {} as Record<string, string> }));

vi.mock('@inertiajs/react', async () => {
    const { useState } = await import('react');

    return {
        Head: () => null,
        Link: ({ href, children }: { href: unknown; children: ReactNode }) => (
            <a href={String(href)}>{children}</a>
        ),
        router: { on: () => () => {}, visit: visited },
        useForm: (initial: () => Record<string, unknown>) => {
            const [data, setAll] = useState(initial);
            const [errors, setErrors] = useState({});
            let shape = (values: object) => values;

            return {
                data,
                errors,
                processing: false,
                setData: (name: string, value: unknown) =>
                    setAll((all) => ({ ...all, [name]: value })),
                transform: (next: typeof shape) => {
                    shape = next;
                },
                submit: (
                    { url, method }: { url: string; method: string },
                    { onSuccess }: { onSuccess: () => void },
                ) => {
                    sent(method, url, shape(data));

                    if (Object.keys(refusal.errors).length > 0) {
                        setErrors(refusal.errors);
                    } else {
                        onSuccess();
                    }
                },
            };
        },
    };
});

const component = (name: string, title: string) => ({
    name,
    title,
    description: `What ${title} shows.`,
    icon: null,
});
const start: Section[] = [
    {
        columns: [
            ['core/needs-attention', 'core/server-rendering', 'core/setup'],
        ],
    },
    { columns: [['core/recent-pages'], ['core/at-a-glance']], wide: true },
];

let root: Root;
let screen: HTMLElement;

const show = (changed: object = {}) =>
    act(() =>
        root.render(
            <TooltipProvider>
                <Dashboard
                    sections={start}
                    lists={{}}
                    customise={{
                        components: [
                            component(
                                'core/needs-attention',
                                'Needs attention',
                            ),
                            component(
                                'core/server-rendering',
                                'Server-side rendering',
                            ),
                            component('core/setup', 'Set up your site'),
                            component('core/recent-pages', 'Recent pages'),
                            component('core/at-a-glance', 'At a glance'),
                            component('demo/orders', 'Latest orders'),
                        ],
                        default: start,
                        maxSections: 3,
                        revision: 7,
                    }}
                    counts={{
                        published: 1,
                        drafts: 0,
                        proposals: 0,
                        shippedBlocks: 2,
                        installedBlocks: 0,
                        media: 3,
                    }}
                    moduleSummaries={[]}
                    recentPages={[]}
                    proposals={[]}
                    administration={null}
                    {...changed}
                />
            </TooltipProvider>,
        ),
    );

const button = (name: string) =>
    [...document.querySelectorAll<HTMLElement>('button')].find(
        (found) => (found.ariaLabel ?? found.textContent?.trim()) === name,
    )!;
const press = (name: string) => act(() => button(name).click());
/** What leaves fades out first. */
const settle = () =>
    act(() => new Promise((resolve) => setTimeout(resolve, 300)));
const columns = () =>
    [...document.querySelectorAll('[data-section] [data-column]')].map(
        (column) =>
            [...column.querySelectorAll<HTMLElement>('[data-card]')].map(
                (card) => card.dataset.card,
            ),
    );
const said = () => document.querySelector('[aria-live]')?.textContent;

beforeEach(() => {
    sent.mockClear();
    visited.mockClear();
    refusal.errors = {};
    screen = document.body.appendChild(document.createElement('main'));
    screen.tabIndex = -1;
    root = createRoot(screen);
});

afterEach(() => {
    act(() => root.unmount());
    document.body.replaceChildren();
});

test('the names of the core are those of the server', () => {
    const php = readFileSync('app/Dashboard.php', 'utf8');
    const tsx = readFileSync(
        'resources/js/components/dashboard/components.tsx',
        'utf8',
    );
    const names = (text: string, form: RegExp) =>
        [...text.matchAll(form)].map(([, name]) => name).sort();

    expect(names(tsx, /^ {4}'(core\/[a-z-]+)': \{/gm)).toEqual(
        names(php, /^ {8}'(core\/[a-z-]+)' => \[/gm),
    );
});

test('the dashboard shows the components in their columns, and nothing for one that this person may not see', () => {
    show({
        sections: [
            {
                columns: [
                    ['demo/orders', 'demo/secret', 'core/setup'],
                    ['core/at-a-glance'],
                ],
            },
        ],
        lists: {
            'demo/orders': {
                title: 'Latest orders',
                icon: null,
                href: '/admin/demo/orders',
                rows: [
                    {
                        title: '#12, Ada',
                        detail: '€129.00, paid',
                        href: '/admin/demo/orders/12',
                        at: null,
                    },
                ],
            },
        },
        customise: null,
    });

    expect(
        [...screen.querySelectorAll('h2')].map((title) => title.textContent),
    ).toEqual(['Latest orders', 'At a glance']);
    expect(
        screen.querySelector('a[href="/admin/demo/orders/12"]')?.textContent,
    ).toBe('#12, Ada');
    expect(screen.querySelector('a[href="/admin/demo/orders"]')).not.toBeNull();
    // Only administrators change it.
    expect(button('Customise')).toBeUndefined();
});

const administration = {
    pendingAccounts: 0,
    waitingBlocks: 0,
    failingBlocks: 0,
    setup: {
        homePage: true,
        header: false,
        registrationClosed: true,
        storageLink: true,
    },
    moduleSetup: [
        { label: 'Add a product', href: '/admin/shop/products', done: true },
    ],
    rendering: { fix: 'Turn it on.' },
    update: null,
};

test('each counter says what it counts and leads there, also when two things have the same screen or the same title', () => {
    const complaints = vi.spyOn(console, 'error').mockImplementation(() => {});
    const bookings = { icon: 'calendar-days', href: '/admin/booking/bookings' };
    show({
        counts: {
            published: 5,
            drafts: 1,
            proposals: 2,
            shippedBlocks: 2,
            installedBlocks: 0,
            media: 1,
        },
        moduleSummaries: [
            { ...bookings, title: 'Requests', total: 2, detail: 'to answer' },
            { ...bookings, title: 'To give back', total: 0, detail: 'paid' },
            { ...bookings, title: 'Messages', total: 3, detail: 'unread' },
            { ...bookings, title: 'Reviews', total: 4, detail: 'unread' },
        ],
        // A page and its translation.
        proposals: [
            { id: 4, title: 'Home' },
            { id: 5, title: 'Home' },
        ],
    });

    // React says there when two children have the same key.
    expect(complaints).not.toHaveBeenCalled();
    complaints.mockRestore();
    expect(
        [4, 5].map(
            (id) =>
                screen.querySelector(`a[href="/admin/pages/${id}/proposal"]`)
                    ?.textContent,
        ),
    ).toEqual(Array(2).fill('“Home” has a proposed version'));
    expect(
        [
            ...screen.querySelector('h2.sr-only')!.parentElement!.children[1]
                .children,
        ].map((counter) => {
            const link = counter.querySelector('a')!;

            return [
                link.getAttribute('href'),
                link.textContent,
                // Its own icon, and the arrow of a link.
                link.querySelectorAll('svg').length,
            ];
        }),
    ).toEqual([
        ['/admin/pages', 'Pages 6 5 published, 1 draft', 2],
        [
            '/admin/pages?view=check',
            'AI changes to check 2 proposed versions',
            2,
        ],
        ['/admin/blocks', 'Blocks 2 2 shipped, 0 installed', 2],
        ['/admin/media', 'Media 1 image', 2],
        ['/admin/booking/bookings', 'Requests 2 to answer', 2],
        ['/admin/booking/bookings', 'To give back 0 paid', 2],
        ['/admin/booking/bookings', 'Messages 3 unread', 2],
        ['/admin/booking/bookings', 'Reviews 4 unread', 2],
    ]);
});

test('an administrator closes the checklist and the warning, and the keyboard goes to what brings them back', () => {
    show({ administration });
    expect(
        screen.querySelector('a[href="/admin/site/header"]')?.textContent,
    ).toBe('Give the site a header');

    press('Close Set up your site');
    expect(document.activeElement?.textContent).toContain('Customise');
    press('Close the warning about pages without text');
    expect(visited.mock.calls.map(([to]) => to)).toEqual([
        { url: '/admin/dashboard/core/setup', method: 'delete' },
        { url: '/admin/dashboard/core/server-rendering', method: 'delete' },
    ]);
    // Without it Inertia draws the page anew, and the button that got the focus is gone.
    expect(visited).toHaveBeenCalledWith(
        expect.anything(),
        expect.objectContaining({ preserveState: true }),
    );
});

test('a markup block that waits is among what needs attention', () => {
    show({
        administration: {
            ...administration,
            waitingBlocks: 2,
            failingBlocks: 1,
        },
    });

    expect(screen.textContent).toContain('2 blocks are waiting for approval');
    expect(screen.textContent).toContain(
        '1 approved block does not pass its checks any more',
    );
});

test('the checklist and the warning go away by themselves when all is done', () => {
    show({
        administration: {
            ...administration,
            setup: { ...administration.setup, header: true },
            rendering: null,
        },
    });

    expect(button('Close Set up your site')).toBeUndefined();
    expect(screen.querySelector('[role="alert"]')).toBeNull();
});

test('the keyboard alone moves, adds and removes components, and the layout is saved for everybody', async () => {
    show();
    press('Customise');
    expect(document.activeElement).toBe(screen);

    // Past the last column of a section it goes to the next one, and the button stays in use.
    act(() => button('Move Set up your site down').focus());
    press('Move Set up your site down');
    await settle();
    expect(columns()).toEqual([
        ['core/needs-attention', 'core/server-rendering'],
        ['core/setup', 'core/recent-pages'],
        ['core/at-a-glance'],
    ]);
    expect(document.activeElement?.ariaLabel).toBe(
        'Move Set up your site down',
    );
    expect(said()).toBe(
        'Set up your site: section 2, column 1 of 2, place 1 of 2.',
    );
    expect(
        button('Move Needs attention up').getAttribute('aria-disabled'),
    ).toBe('true');

    press('Add a section');
    expect(button('Add a section').getAttribute('aria-disabled')).toBe('true');
    const last = [...document.querySelectorAll('[data-section]')].at(-1)!;
    act(() =>
        last.querySelector<HTMLElement>('[aria-label="3 columns"]')!.click(),
    );
    press('Add Latest orders');
    press('Remove At a glance');
    press('Move section 3 up');
    await settle();
    expect(columns()).toEqual([
        ['core/needs-attention', 'core/server-rendering'],
        ['demo/orders'],
        [],
        [],
        ['core/setup', 'core/recent-pages'],
        [],
    ]);
    expect(document.activeElement?.ariaLabel).toBe('Move section 2 up');
    expect(button('Add At a glance')).toBeDefined();

    press('Save');
    expect(sent).toHaveBeenCalledExactlyOnceWith('put', '/admin/dashboard', {
        revision: 7,
        sections: [
            {
                columns: [['core/needs-attention', 'core/server-rendering']],
                wide: false,
            },
            { columns: [['demo/orders'], [], []], wide: false },
            {
                columns: [['core/setup', 'core/recent-pages'], []],
                wide: true,
            },
        ],
    });
    expect(document.activeElement?.textContent).toContain('Customise');
});

test('a component is dragged to another column and off the dashboard, and Escape leaves it where it was', async () => {
    show();
    press('Customise');
    let under: Element | null = null;
    document.elementFromPoint = () => under;
    const card = (name: string) =>
        document.querySelector<HTMLElement>(`[data-card="${name}"]`)!;
    const drag = async (name: string, over: Element, key?: string) => {
        under = over;
        const grip = card(name).querySelector('[title="Drag to move"]')!;
        act(
            () =>
                void grip.dispatchEvent(
                    new MouseEvent('pointerdown', { bubbles: true, button: 0 }),
                ),
        );
        await act(() => new Promise((resolve) => setTimeout(resolve, 50)));
        expect(document.querySelectorAll('[data-aim]')).toHaveLength(1);
        act(
            () =>
                void window.dispatchEvent(
                    key
                        ? new KeyboardEvent('keydown', { key })
                        : new MouseEvent('pointerup'),
                ),
        );
        await settle();
        expect(document.querySelector('[data-aim], [data-dragged]')).toBeNull();
    };
    const column = (at: number) =>
        document.querySelectorAll('[data-section] [data-column]')[at];

    await drag('demo/orders', column(2));
    expect(columns()[2]).toEqual(['core/at-a-glance', 'demo/orders']);

    await drag('demo/orders', column(0), 'Escape');
    expect(columns()[2]).toEqual(['core/at-a-glance', 'demo/orders']);

    await drag('core/setup', document.querySelector('[data-column="rest"]')!);
    expect(columns()[0]).toEqual([
        'core/needs-attention',
        'core/server-rendering',
    ]);
    expect(button('Add Set up your site')).toBeDefined();
});

test('the default comes back, a refused save says why, and Cancel changes nothing', async () => {
    show({ sections: [{ columns: [['demo/orders']] }] });
    press('Customise');
    expect(button('Remove section 1').getAttribute('aria-disabled')).toBe(
        'true',
    );
    press('Reset to the default');
    await settle();
    expect(columns()).toEqual(start.flatMap((section) => section.columns));

    refusal.errors = { revision: 'This site was changed after you opened it.' };
    press('Save');
    expect(screen.querySelector('[role="alert"]')?.textContent).toContain(
        'This site was changed after you opened it.',
    );
    expect(button('Reload')).toBeDefined();

    press('Cancel');
    press('Customise');
    expect(columns()).toEqual([['demo/orders']]);
});

test('in Italian unread messages still ask for attention, whichever language the module counts them in', async () => {
    await speak('it');

    for (const detail of ['unread', 'da leggere']) {
        show({
            moduleSummaries: [
                { title: 'Demo', icon: null, href: '/demo', total: 2, detail },
            ],
        });
        expect(
            document.querySelector('[aria-labelledby=needs-attention]')
                ?.textContent,
        ).toBe('Richiede attenzioneDemo: 2 da leggere');
    }

    await speak();
});
