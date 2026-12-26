// @vitest-environment jsdom
import { act } from 'react';
import type { ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import { beforeEach, expect, test, vi } from 'vite-plus/test';
import Users from '@/pages/settings/users';

vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);

const get = vi.hoisted(() => vi.fn());
const address = vi.hoisted(() => ({ url: '/settings/users' }));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ children }: { children: ReactNode }) => <a>{children}</a>,
    Form: ({ children }: { children: (slot: object) => ReactNode }) =>
        children({ processing: false, errors: {} }),
    router: { on: () => () => {}, get },
    usePage: () => address,
}));

const list = <Row,>(data: Row[]) => ({
    data,
    links: [],
    from: 1,
    to: data.length,
    total: data.length,
    search: '',
});
const account = (id: number, changed: object = {}) => ({
    id,
    name: `Person ${id}`,
    email: `${id}@example.com`,
    isAdmin: false,
    approved: false,
    needsApproval: true,
    verified: true,
    ...changed,
});
const token = (id: number, changed: object = {}) => ({
    id,
    name: `Token ${id}`,
    owner: 'Ada (a@b.c)',
    scope: 'read',
    lastUsedAt: null,
    expiresAt: '2026-11-30',
    expired: false,
    ...changed,
});

const show = () => {
    const container = document.createElement('div');
    act(() =>
        createRoot(container).render(
            <Users
                registrationOpen
                users={list([account(1), account(2, { verified: false })])}
                tokens={list([token(1), token(2, { expired: true })])}
            />,
        ),
    );

    return container;
};
const rows = (container: Element) =>
    [...container.querySelectorAll('section li')]
        .slice(2)
        .map(({ textContent }) => textContent);

beforeEach(() => {
    get.mockClear();
    address.url = '/settings/users';
});

test('an account that nobody can approve yet says why, once', () => {
    const container = show();
    expect(rows(container)).toEqual([
        'Person 1Pending1@example.comApprove',
        'Person 2Email not confirmed2@example.com',
    ]);
    expect(container.querySelector('[role=switch]')?.ariaChecked).toBe('true');
});

test('the tokens have an address of their own, and say until when they work', () => {
    const tab = [...show().querySelectorAll('nav button')].at(-1)!;
    act(() => (tab as HTMLElement).click());
    expect(get.mock.lastCall?.[1]).toEqual({ view: 'tokens' });

    address.url = '/settings/users?view=tokens';
    const container = show();
    expect(container.querySelector('[role=switch]')).toBeNull();
    expect(rows(container)).toEqual([
        'Token 1Ada (a@b.c)read, never used, works until Nov 30, 2026Revoke',
        'Token 2ExpiredAda (a@b.c)read, never used, expired on Nov 30, 2026Revoke',
    ]);
});
