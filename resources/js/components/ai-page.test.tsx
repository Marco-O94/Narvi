// @vitest-environment jsdom
import { act } from 'react';
import type { ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import { afterEach, beforeEach, expect, test, vi } from 'vite-plus/test';
import Ai from '@/pages/admin/ai';

vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ children }: { children: ReactNode }) => (
        <a href="/settings/tokens">{children}</a>
    ),
}));
vi.mock('@/routes/admin', () => ({ ai: () => '/admin/ai' }));
vi.mock('@/routes/tokens', () => ({ index: () => '/settings/tokens' }));

const claude = 'claude mcp add --transport http narvi https://site.test/mcp';
let page: HTMLElement;

beforeEach(() => {
    page = document.body.appendChild(document.createElement('div'));
    act(() =>
        createRoot(page).render(
            <Ai
                groups={[
                    {
                        title: 'Pages',
                        tools: [
                            {
                                name: 'save_page',
                                description: 'Create a page',
                                scope: 'write',
                                writes: true,
                                dryRun: true,
                                installs: true,
                            },
                        ],
                    },
                    {
                        title: 'Other',
                        tools: [
                            {
                                name: 'shop_total',
                                description: 'Add up the orders',
                                scope: 'admin',
                                writes: false,
                                dryRun: false,
                                installs: false,
                            },
                            {
                                name: 'shop_refund',
                                description: 'Refund an order',
                                scope: 'write',
                                writes: true,
                                dryRun: false,
                                installs: false,
                            },
                        ],
                    },
                ]}
                revisionsKept={50}
                placeholder="YOUR_TOKEN"
                connect={{
                    local: { server: 'server', claude: 'local', config: {} },
                    http: {
                        endpoint: 'https://site.test/mcp',
                        claude,
                        config: {},
                    },
                }}
            />,
        ),
    );
});

afterEach(() => {
    vi.useRealTimers();
    page.remove();
    vi.unstubAllGlobals();
    vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);
});

const button = (label: string) =>
    page.querySelector<HTMLButtonElement>(`[aria-label="Copy: ${label}"]`)!;

test('a group opens to its tools, and each shows its scope and what it does to the site', () => {
    const row = (name: string) =>
        [...page.querySelectorAll('ul li')].find(
            (item) => item.querySelector('code')?.textContent === name,
        )?.textContent;

    expect(page.querySelectorAll('h1')).toHaveLength(1);
    expect(row('save_page')).toBeUndefined();
    act(() =>
        page
            .querySelectorAll<HTMLButtonElement>('h3 > button')
            .forEach((group) => group.click()),
    );

    expect(row('save_page')).toContain('Needs admin');
    expect(row('save_page')).toContain('Scope: write');
    expect(row('save_page')).not.toContain('Only reads');
    expect(row('save_page')).not.toContain('Has no dry run');
    expect(row('shop_total')).toContain('Only reads');
    expect(row('shop_total')).not.toContain('Needs admin');
    expect(row('shop_total')).toContain('Scope: admin');
    expect(row('shop_refund')).toContain('Has no dry run');
});

test('a copy button copies its text and says so for a moment', async () => {
    vi.useFakeTimers();
    const writeText = vi.fn(() => Promise.resolve());
    vi.stubGlobal('navigator', { clipboard: { writeText } });

    await act(async () =>
        button('For Claude Code: run this in a terminal').click(),
    );

    expect(writeText).toHaveBeenCalledExactlyOnceWith(claude);
    expect(
        [...page.querySelectorAll('[role=status]')]
            .map(({ textContent }) => textContent)
            .filter(Boolean),
    ).toEqual(['Copied']);

    act(() => {
        vi.advanceTimersByTime(2000);
    });
    expect(page.textContent).not.toContain('Copied');
});

test('without a clipboard the text is selected, ready to copy by hand', async () => {
    vi.spyOn(console, 'warn').mockImplementation(() => {});
    vi.stubGlobal('navigator', {});

    await act(async () => button('A new page (write)').click());

    const field = document.activeElement as HTMLTextAreaElement;
    expect(field.value).toContain('pricing page');
    expect(field.selectionEnd).toBe(field.value.length);
});
