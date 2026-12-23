// @vitest-environment jsdom
import { act } from 'react';
import type { ComponentProps, ReactElement, ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import type { Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, test, vi } from 'vite-plus/test';
import { UpdateProgress } from '@/components/update-progress';
import Updates from '@/pages/admin/updates';

type Props = ComponentProps<typeof Updates>;

const { sent, reload } = vi.hoisted(() => {
    vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe() {}
            unobserve() {}
            disconnect() {}
        },
    );

    return { sent: vi.fn(), reload: vi.fn() };
});

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Deferred: ({
        children,
        fallback,
    }: {
        children: ReactNode;
        fallback: ReactNode;
    }) => children || fallback,
    Form: ({
        children,
        transform = (data) => data,
    }: {
        children: (state: object) => ReactNode;
        transform?: (data: object) => object;
    }) => (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                sent(transform({}));
            }}
        >
            {children({ errors: {}, processing: false })}
        </form>
    ),
    router: { reload },
}));

const release = (version: string) => ({
    version,
    date: '2027-01-20',
    security: false,
    notes: {
        Added: ['A <b>thing</b>.'],
        'Upgrade notes': ['Read this.'],
        Security: ['A hole.'],
    },
});

const props: Props = {
    installed: '0.1.0',
    fromArchive: true,
    mode: 'on',
    root: '/srv/narvi',
    releases: [release('0.2.0')],
    choices: ['0.2.0'],
    checkedAt: '2027-01-21T00:00:00Z',
    checkError: null,
    isStale: false,
    hasScheduler: true,
    open: null,
    steps: ['preflight', 'download', 'verify'],
    outcome: null,
    runs: [],
    automatic: 'off',
    wasInterrupted: false,
    sendsMail: true,
    preflight: { stops: { '0.2.0': [] }, withoutCopy: {}, changes: null },
};

const roots: Root[] = [];

function show(element: ReactElement) {
    const root = createRoot(
        document.body.appendChild(document.createElement('div')),
    );
    roots.push(root);
    act(() => root.render(element));
}

const buttons = (name: string) =>
    [...document.querySelectorAll('button')].filter(
        ({ textContent }) => textContent === name,
    );
const press = (element: HTMLElement) => act(() => element.click());
const dialog = () => document.querySelector<HTMLElement>('[role="dialog"]');
const answer = (body: unknown, status = 200) =>
    Promise.resolve(new Response(JSON.stringify(body), { status }));

beforeEach(() => {
    vi.useFakeTimers();
});

afterEach(() => {
    act(() => roots.splice(0).forEach((root) => root.unmount()));
    document.body.replaceChildren();
    vi.clearAllMocks();
    vi.useRealTimers();
});

test('the dialog sends the version alone when nothing needs consent', () => {
    show(<Updates {...props} />);
    press(buttons('Update to 0.2.0')[0]);

    expect(dialog()!.textContent).toContain('maintenance page');
    expect(dialog()!.querySelector('[role="checkbox"]')).toBeNull();
    press(buttons('Update')[0]);
    expect(sent).toHaveBeenCalledExactlyOnceWith({ version: '0.2.0' });
});

test('the dialog waits for each consent, and names the files that would be lost', () => {
    show(
        <Updates
            {...props}
            preflight={{
                stops: { '0.2.0': [] },
                withoutCopy: { '0.2.0': 'pg_dump was not found.' },
                changes: {
                    total: 1,
                    consent: 'hash',
                    files: [{ path: 'app/Code.php', kind: 'changed' }],
                },
            }}
        />,
    );
    press(buttons('Update to 0.2.0')[0]);
    expect(dialog()!.textContent).toContain('app/Code.php');
    expect(dialog()!.textContent).toContain('pg_dump was not found.');

    const boxes = [
        ...dialog()!.querySelectorAll<HTMLElement>('[role="checkbox"]'),
    ];
    expect(boxes).toHaveLength(2);
    press(buttons('Update')[0]);
    press(boxes[0]);
    press(buttons('Update')[0]);
    expect(sent).not.toHaveBeenCalled();

    press(boxes[1]);
    press(buttons('Update')[0]);
    expect(sent).toHaveBeenCalledExactlyOnceWith({
        version: '0.2.0',
        changes: 'hash',
        without_copy: true,
    });
});

test('what stops the update is told with its fix, and the button opens nothing', () => {
    show(
        <Updates
            {...props}
            preflight={{
                stops: {
                    '0.2.0': [
                        {
                            name: 'space',
                            message: 'Too full.',
                            fix: 'Free it.',
                        },
                    ],
                },
                withoutCopy: {},
                changes: null,
            }}
        />,
    );

    expect(document.body.textContent).toContain('Too full.');
    expect(document.body.textContent).toContain('Free it.');
    press(buttons('Update to 0.2.0')[0]);
    expect(dialog()).toBeNull();
});

test('without a scheduler or before the checks end there is no way to click', () => {
    show(<Updates {...props} hasScheduler={false} />);
    expect(document.querySelector('textarea')!.value).toContain(
        'cd /srv/narvi && /usr/bin/php artisan schedule:run',
    );
    show(<Updates {...props} preflight={undefined} />);

    buttons('Update to 0.2.0').forEach(press);
    expect(buttons('Update to 0.2.0')).toHaveLength(2);
    expect(dialog()).toBeNull();
});

test('without a scheduler the screen says so also when no release is known', () => {
    show(
        <Updates {...props} releases={[]} choices={[]} hasScheduler={false} />,
    );

    expect(document.body.textContent).toContain('The scheduler does not run');
    expect(document.querySelector('textarea')!.value).toContain('schedule:run');
});

test('it says that nothing stops the update only when nothing does', () => {
    const text = 'Nothing stops the update.';
    const stuck = { state: 'stuck', version: '0.2.0', progress: null } as const;

    show(<Updates {...props} hasScheduler={false} />);
    show(<Updates {...props} open={stuck} />);
    expect(document.body.textContent).not.toContain(text);

    show(<Updates {...props} />);
    expect(document.body.textContent).toContain(text);
});

test('the progress takes the focus of the button it replaces, and the place of the last result', () => {
    const outcome = {
        id: 'one',
        state: 'done',
        from: '0.0.9',
        to: '0.1.0',
        message: '',
        warnings: [],
    } as const;
    const open = {
        state: 'waiting',
        version: '0.2.0',
        progress: 'update-a.json',
    } as const;
    vi.stubGlobal('fetch', () => answer({}, 404));

    show(<Updates {...props} outcome={{ ...outcome, warnings: [] }} />);
    expect(document.body.textContent).toContain('Narvi 0.1.0 is installed');
    act(() =>
        roots[0].render(
            <Updates
                {...props}
                outcome={{ ...outcome, warnings: [] }}
                open={open}
            />,
        ),
    );
    expect(document.body.textContent).not.toContain('is installed');
    expect(document.activeElement!.textContent).toContain(
        'Updating to Narvi 0.2.0',
    );
    act(() => roots.pop()!.unmount());

    // Not when the page opens on it.
    show(<Updates {...props} open={open} />);
    expect(document.activeElement).toBe(document.body);
});

test('a choice that the password took the place of is told', () => {
    show(<Updates {...props} wasInterrupted />);

    expect(document.body.textContent).toContain(
        'Nothing was started or saved yet',
    );
});

test('the notes are text, security first, then the upgrade notes', () => {
    show(<Updates {...props} />);

    expect(
        [...document.querySelectorAll('h4')].map(
            ({ textContent }) => textContent,
        ),
    ).toEqual(['Security', 'Upgrade notes', 'Added']);
    expect(document.body.textContent).toContain('A <b>thing</b>.');
});

test('a site on notify gets the command and no button, and one that is off only its version', () => {
    show(<Updates {...props} mode="notify" choices={[]} />);
    expect(document.body.textContent).toContain('Run this in /srv/narvi');
    expect(
        document.querySelector<HTMLInputElement>('input, textarea')!.value,
    ).toBe('php artisan narvi:update');
    expect(buttons('Update to 0.2.0')).toHaveLength(0);
    expect(document.querySelector('[type="radio"]')).toBeNull();
    act(() => roots.pop()!.unmount());

    show(<Updates {...props} mode="off" releases={[]} choices={[]} />);
    expect(document.body.textContent).toContain('0.1.0');
    expect(document.querySelector('button')).toBeNull();
});

test('a site deployed with git gets the whole list and no part of it to copy', () => {
    show(<Updates {...props} mode="notify" fromArchive={false} choices={[]} />);

    expect(document.querySelector('textarea')).toBeNull();
    expect(
        document.querySelector<HTMLAnchorElement>('a[href*="updates.md"]')!
            .hash,
    ).toBe('#a-site-deployed-with-git');
});

test('the progress is read from a file through the maintenance, and the end loads the screen again', async () => {
    const onEnd = vi.fn();
    let file = () => answer({}, 404);
    let page = () => answer('', 503);
    const fetched = vi.fn((url: string) =>
        url === '/update-a.json' ? file() : page(),
    );
    vi.stubGlobal('fetch', fetched);

    show(
        <UpdateProgress
            version="0.2.0"
            file="update-a.json"
            steps={props.steps}
            onEnd={onEnd}
        />,
    );
    const status = () => document.querySelector('[role="status"]')!.textContent;
    const wait = (seconds: number) =>
        act(() => vi.advanceTimersByTimeAsync(seconds * 1000));

    await wait(1);
    expect(status()).toContain('within a minute');
    expect(document.querySelector('[role="progressbar"]')).toBeNull();

    // The scheduler may have dropped the request.
    await wait(30);
    expect(reload).toHaveBeenCalledOnce();

    file = () => answer({ step: 2, steps: 11, state: 'running' });
    await wait(2);
    expect(status()).toBe('Step 2 of 11: Downloading.');
    expect(document.querySelector('[role="progressbar"]')!.ariaValueNow).toBe(
        '2',
    );

    file = () => Promise.reject(new TypeError('No network.'));
    await wait(2);
    expect(status()).toBe('Step 2 of 11: Downloading.');

    file = () => answer({ step: 7, steps: 11, state: 'failed' });
    await wait(2);
    expect(status()).toContain('still in maintenance mode');
    expect(onEnd).not.toHaveBeenCalled();

    page = () => answer('');
    await wait(2);
    expect(onEnd).toHaveBeenCalledOnce();
    fetched.mockClear();
    await wait(10);
    expect(fetched).not.toHaveBeenCalled();
});
