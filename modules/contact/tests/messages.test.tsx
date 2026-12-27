// @vitest-environment jsdom
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { expect, test, vi } from 'vite-plus/test';
import Messages from '@/pages/modules/contact/messages';

const { put } = vi.hoisted(() => {
    vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);

    return { put: vi.fn() };
});

vi.mock('@inertiajs/react', () => ({
    Form: () => null,
    Head: () => null,
    Link: () => null,
    router: { on: () => () => {}, put },
    usePage: () => ({ props: {}, url: '/admin/contact/messages' }),
}));

const message = (id: number, read: boolean) => ({
    id,
    name: `Sender ${id}`,
    email: 'ada@example.com',
    message: 'Are you open?',
    read,
    receivedAt: '2026-12-24T10:00:00Z',
    keepUrl: null,
    readUrl: `/admin/contact/messages/${id}/read`,
    deleteUrl: `/admin/contact/messages/${id}`,
});

const list = (...data: ReturnType<typeof message>[]) => (
    <Messages
        messages={{
            data,
            total: data.length,
            from: 1,
            to: data.length,
            links: [],
            search: '',
        }}
        isSpam={false}
        spamDays={30}
    />
);

const press = (name: string) =>
    act(async () =>
        [...document.querySelectorAll('button')]
            .find(({ textContent }) => textContent === name)!
            .click(),
    );

const sheet = () => document.querySelector('[role=dialog]');

test('a message is marked as read when it is opened, and not when it is closed', async () => {
    const page = document.body.appendChild(document.createElement('div'));
    const root = createRoot(page);
    await act(async () =>
        root.render(list(message(1, false), message(2, true))),
    );

    expect(put).not.toHaveBeenCalled();
    await press('Sender 2');
    expect(put).not.toHaveBeenCalled();
    await press('Close');

    await press('Sender 1');
    expect(sheet()?.textContent).toContain('Are you open?');
    await press('Close');
    await vi.waitFor(() =>
        expect(document.activeElement?.textContent).toBe('Sender 1'),
    );
    expect(put).toHaveBeenCalledExactlyOnceWith(
        '/admin/contact/messages/1/read',
        {},
        expect.objectContaining({ preserveState: true }),
    );

    await act(async () => root.unmount());
});

test('an open message stays open when a new one moves it to the next page', async () => {
    const page = document.body.appendChild(document.createElement('main'));
    page.tabIndex = -1;
    const root = createRoot(page);
    await act(async () =>
        root.render(list(message(2, true), message(1, false))),
    );

    await press('Sender 1');
    await act(async () =>
        root.render(list(message(3, false), message(2, true))),
    );
    // The row fades out first.
    await act(() => new Promise((done) => setTimeout(done, 500)));
    expect(page.textContent).not.toContain('Sender 1');
    expect(sheet()?.textContent).toContain('Sender 1');

    await press('Close');
    expect(sheet()).toBeNull();
    await vi.waitFor(() => expect(document.activeElement).toBe(page));

    await act(async () => root.unmount());
});
