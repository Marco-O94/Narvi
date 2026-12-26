// @vitest-environment jsdom
import { act } from 'react';
import type { ComponentProps } from 'react';
import { createRoot } from 'react-dom/client';
import type { Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, test, vi } from 'vite-plus/test';
import type { ConfirmDialog } from '@/components/confirm-dialog';
import { History } from '@/components/history';
import type { HistoryList } from '@/components/history';

vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);

const get = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', () => ({ router: { get } }));
vi.mock('@/components/confirm-dialog', () => ({
    ConfirmDialog: ({
        open,
        title,
        description,
        form,
    }: ComponentProps<typeof ConfirmDialog>) =>
        open && (
            <div role="dialog">
                {title} {description} {JSON.stringify(form.options)}
            </div>
        ),
}));

const list: HistoryList = {
    data: [
        {
            revision: 3,
            summary: 'theme changed',
            user: { id: 1, name: 'Ada' },
            token: 'Laptop',
            local: false,
            replaced_at: new Date().toISOString(),
        },
        {
            revision: 2,
            summary: 'name changed',
            user: null,
            token: null,
            local: true,
            replaced_at: new Date().toISOString(),
        },
    ],
    links: ['Previous', '1', '2', 'Next'].map((label) => ({
        url: `/admin/site?history_page=${label}`,
        label,
        active: label === '1',
    })),
    from: 1,
    to: 2,
    total: 22,
    search: '',
    authors: [],
    filters: { from: '', to: '', by: 'local' },
};

let root: Root;
let screen: HTMLElement;

const render = (list: HistoryList | null, keepsAddress = false) =>
    act(() =>
        root.render(
            <History
                list={list}
                revision={4}
                restore={() => ({ url: '/', method: 'post' })}
                keepsAddress={keepsAddress}
            />,
        ),
    );
const day = (id: string, text: string) =>
    act(() => {
        const input = screen.querySelector<HTMLInputElement>(`#${id}`)!;
        Object.getOwnPropertyDescriptor(
            HTMLInputElement.prototype,
            'value',
        )!.set!.call(input, text);
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });
const press = (name: string) =>
    act(() =>
        [...screen.querySelectorAll('button')]
            .find(({ textContent }) => textContent === name)!
            .click(),
    );

beforeEach(() => {
    get.mockClear();
    window.history.replaceState(
        null,
        '',
        '/admin/site/header?language=it&history_page=2&history_by=local',
    );
    screen = document.body.appendChild(document.createElement('div'));
    root = createRoot(screen);
});
afterEach(() => {
    act(() => root.unmount());
    screen.remove();
});

test('each change says who made it', () => {
    render(list);
    const [ada, agent] = [...screen.querySelectorAll('tbody tr')].map(
        ({ textContent }) => textContent,
    );

    expect(ada).toContain('Ada with the token “Laptop”');
    expect(agent).toContain('Local agent');
});

test('a restore says what it leaves as it is, and a refusal stays when its change is not in the answer', () => {
    render(list, true);
    act(() =>
        screen
            .querySelector<HTMLButtonElement>(
                '[aria-label="Restore how it was before: name changed"]',
            )!
            .click(),
    );
    // The builder does not keep the page of the list in its address: a refusal brings the first one.
    render({ ...list, data: list.data.slice(0, 1) }, true);

    const said = screen.querySelector('[role=dialog]')?.textContent;
    expect(said).toContain('Undo “name changed” and the later changes?');
    expect(said).toContain(
        'Modules, who may publish and languages added since stay as they are.',
    );
    // What comes back is another section or another screen, from its start.
    expect(said).toContain('"preserveScroll":"errors"');
});

test('a filter asks for the first page of what it leaves, in the days of who reads it', () => {
    render(list);
    // Half typed.
    day('history-from', '0002-12-01');
    expect(get).not.toHaveBeenCalled();

    day('history-from', '2026-12-01');
    const [url, , options] = get.mock.lastCall!;
    expect(Object.fromEntries((url as URL).searchParams)).toEqual({
        language: 'it',
        history_by: 'local',
        history_from: '2026-12-01',
        history_zone: Intl.DateTimeFormat().resolvedOptions().timeZone,
    });
    // What is not saved around it stays.
    expect(options).toMatchObject({ only: ['history'], preserveState: true });
});

test('a filter keeps the one before it, whose answer has not come', () => {
    render(list);
    day('history-from', '2026-12-01');
    day('history-to', '2026-12-08');
    expect(
        Object.fromEntries(get.mock.lastCall![0].searchParams),
    ).toMatchObject({
        history_by: 'local',
        history_from: '2026-12-01',
        history_to: '2026-12-08',
    });

    // Another page of the list was asked for in its place, and the fields say what that one follows.
    render({ ...list });
    expect(
        ['history-from', 'history-to'].map(
            (id) => screen.querySelector<HTMLInputElement>(`#${id}`)!.value,
        ),
    ).toEqual(['', '']);
});

test('in the builder the pages leave the address alone', () => {
    render(list, true);
    press('2');
    expect(get).toHaveBeenCalledExactlyOnceWith(
        '/admin/site?history_page=2',
        {},
        expect.objectContaining({ preserveUrl: true, preserveState: true }),
    );
});

test('a filter that finds nothing can be cleared, and no history at all has no filters', () => {
    render({ ...list, data: [], links: [], total: 0 });
    expect(screen.textContent).toContain('No change matches');
    press('Clear filters');
    expect((get.mock.lastCall![0] as URL).search).toBe('?language=it');
    // The button goes away with the answer.
    expect(document.activeElement?.id).toBe('history-by');

    render(null);
    expect(screen.textContent).toContain('No changes yet');
    expect(screen.querySelector('input')).toBeNull();
});
