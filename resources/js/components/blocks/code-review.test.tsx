// @vitest-environment jsdom
import { act } from 'react';
import type { ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import type { Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, test, vi } from 'vite-plus/test';
import type { PreviewReport } from '@/blocks/preview-runtime';
import {
    ChecksResult,
    CodeExamples,
    CodeSource,
    useCodeChecks,
    Versions,
} from '@/components/blocks/code-review';
import type { Code, Violation } from '@/components/blocks/code-review';

vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);

const { put, page, confirm, checkSource, buildSource, frame } = vi.hoisted(
    () => ({
        put: vi.fn(),
        page: { props: {}, flash: {} } as {
            props: Record<string, unknown>;
            flash: Record<string, unknown>;
        },
        confirm: { disabled: undefined as boolean | undefined },
        checkSource: vi.fn(),
        buildSource: vi.fn(),
        frame: {} as {
            built?: string;
            onReport?: (failures: PreviewReport['failures']) => void;
        },
    }),
);

vi.mock('@inertiajs/react', () => ({
    router: { put, reload: vi.fn() },
    usePage: () => page,
}));
vi.mock('@/components/confirm-dialog', () => ({
    ConfirmDialog: ({
        open,
        disabled,
        children,
    }: {
        open: boolean;
        disabled: boolean;
        children: ReactNode;
    }) => {
        confirm.disabled = disabled;

        return open && children;
    },
}));
vi.mock('@/blocks/source-rules.mjs', () => ({ checkSource }));
vi.mock('@/blocks/build-source', () => ({ buildSource }));
vi.mock('@/hooks/use-mobile', () => ({ useIsMobile: () => false }));
vi.mock('@/components/blocks/code-preview', () => ({
    CodePreview: (props: typeof frame) => {
        Object.assign(frame, props);

        return <p data-frame="" />;
    },
}));
vi.mock('@/routes/admin/blocks', () => ({ unlock: () => '' }));
vi.mock('@/actions/App/Http/Controllers/Admin/BlockController', () => ({
    default: {
        check: { url: ({ hash }: { hash: string }) => `/${hash}` },
        goBack: { form: () => ({}) },
    },
}));

const files = { 'index.tsx': 'code', 'block.json': '{}', 'fixtures.json': '' };
const code: Code = {
    files,
    before: null,
    examples: [
        { name: 'one', tree: { type: 'site/a', props: {}, children: [] } },
        { name: 'two', tree: { type: 'site/a', props: {}, children: [] } },
    ],
    theme: '',
    fallback: null,
    stopped: null,
    versions: [],
};

let root: Root;

function Screen({
    found,
    isApproved = false,
}: {
    found: Violation[] | null;
    isApproved?: boolean;
}) {
    const checks = useCodeChecks({
        type: { namespace: 'site', name: 'a' },
        hash: 'abc',
        found,
        code,
    });

    return (
        <>
            <ChecksResult
                checks={checks}
                found={found}
                isApproved={isApproved}
            />
            <CodeExamples type="site/a" code={code} checks={checks} />
        </>
    );
}

const open = (found: Violation[] | null = null, isApproved = false) =>
    act(async () => {
        root = createRoot(
            document.body.appendChild(document.createElement('div')),
        );
        root.render(<Screen found={found} isApproved={isApproved} />);
        // The checks load their modules when they are needed.
        await vi.dynamicImportSettled();
    });

/** The frame says something, and then nothing for a while. */
const say = (failures: PreviewReport['failures']) => {
    vi.useFakeTimers();
    act(() => frame.onReport!(failures));
    act(() => void vi.advanceTimersByTime(1000));
    vi.useRealTimers();
};

beforeEach(() => {
    checkSource.mockReturnValue([]);
    buildSource.mockResolvedValue('built');
});

afterEach(() => {
    act(() => root.unmount());
    document.body.replaceChildren();
    vi.clearAllMocks();
});

test('a source that the rules refuse is never built, and the server gets why', async () => {
    checkSource.mockReturnValue([
        { path: '2:5', rule: 'global', message: 'No fetch.', found: 'fetch' },
    ]);
    await open();

    expect(buildSource).not.toHaveBeenCalled();
    expect(document.querySelector('[data-frame]')).toBeNull();
    expect(put.mock.lastCall!.slice(0, 2)).toEqual([
        '/abc',
        {
            violations: [
                {
                    file: 'index.tsx',
                    path: '2:5',
                    rule: 'global',
                    message: 'No fetch.',
                },
            ],
        },
    ]);
});

test('it passes only once the frame tried every example', async () => {
    await open();
    expect(frame.built).toBe('built');
    expect(put).not.toHaveBeenCalled();

    say([{ example: 'two', message: 'Boom' }]);
    expect(put.mock.lastCall![1].violations).toMatchObject([
        { file: 'fixtures.json', path: '/1', rule: 'render' },
    ]);

    say([]);
    say([]);
    expect(put).toHaveBeenCalledTimes(2);
    expect(put.mock.lastCall![1]).toEqual({ violations: [] });
});

test('an example that fails right after it is drawn is never told as passed', async () => {
    await open();
    vi.useFakeTimers();
    act(() => frame.onReport!([]));
    act(() => frame.onReport!([{ example: 'one', message: 'Late' }]));
    act(() => void vi.advanceTimersByTime(1000));
    vi.useRealTimers();

    expect(put).toHaveBeenCalledTimes(1);
    expect(put.mock.lastCall![1].violations).toHaveLength(1);
});

test('what the server has already is not sent again', async () => {
    await open([]);
    say([]);

    expect(put).not.toHaveBeenCalled();
});

test('a build that fails is the fault of the block, and an engine that does not load is not', async () => {
    buildSource.mockRejectedValue(
        Object.assign(new Error(), {
            errors: [{ text: 'Unexpected', location: { line: 3, column: 0 } }],
        }),
    );
    await open();
    expect(put.mock.lastCall![1].violations).toMatchObject([
        { path: '3:1', rule: 'build', message: 'Unexpected' },
    ]);

    act(() => root.unmount());
    put.mockClear();
    buildSource.mockRejectedValue(new Error('No network'));
    await open();
    expect(put).not.toHaveBeenCalled();
    expect(document.querySelector('[role=status]')?.textContent).toContain(
        'No network',
    );
});

test('a block without an end is reported, and not waited for', async () => {
    vi.useFakeTimers();
    await open();
    act(() => frame.onReport!(null));
    act(() => void vi.advanceTimersByTime(30_000));
    vi.useRealTimers();

    expect(put.mock.lastCall![1].violations[0].message).toContain(
        'loop without end',
    );
});

const status = () => document.querySelector('[role=status]')!.textContent;
const failure = {
    file: 'fixtures.json',
    path: '/0',
    rule: 'render',
    message: 'The example "one" does not render: Boom',
};

test('a frame that never starts is a problem of the browser, and one that starts late goes on', async () => {
    vi.useFakeTimers();
    await open();
    act(() => void vi.advanceTimersByTime(30_000));
    vi.useRealTimers();

    expect(put).not.toHaveBeenCalled();
    expect(status()).toContain('the preview did not start');

    act(() => frame.onReport!(null));
    say([]);
    expect(put).toHaveBeenCalledOnce();
    expect(status()).toBe('The checks are running…');
});

test('a result that cannot be saved is said, and sent again with the next report', async () => {
    await open();

    for (const answer of ['onNetworkError', 'onHttpException']) {
        say([]);
        // False, so that Inertia shows nothing of its own.
        act(() => expect(put.mock.lastCall![2][answer]()).toBe(false));
        expect(status()).toContain('could not be saved');
    }

    expect(put).toHaveBeenCalledTimes(2);
});

test('an earlier failure is not told as the answer of now', async () => {
    await open([failure]);
    expect(status()).toContain('The checks are running…');
    expect(status()).toContain('the last time');
    expect(status()).not.toContain('cannot be approved');

    say([{ example: 'one', message: 'Boom' }]);
    expect(put).not.toHaveBeenCalled();
    expect(status()).toContain('cannot be approved');
});

test('a block that visitors have and that fails now is not told as one that cannot be approved', async () => {
    await open([failure], true);
    say([{ example: 'one', message: 'Boom' }]);

    expect(status()).toContain('visitors may have it now');
});

test('an old version shows what it changes, and comes back only when the rules of today take it', async () => {
    const versions = [
        { id: 7, isCurrent: false, user: 'Ada', at: '2026-12-27T10:00:00Z' },
    ];
    page.flash.unlocked = 'version 7';
    const draw = () =>
        act(async () => {
            root.render(
                <Versions
                    type={{ namespace: 'site', name: 'a' }}
                    files={files}
                    versions={versions}
                    isLocked={false}
                />,
            );
            await vi.dynamicImportSettled();
        });
    root = createRoot(document.body.appendChild(document.createElement('div')));
    await draw();
    expect(confirm.disabled).toBe(true);

    checkSource.mockReturnValue([
        { path: '2:5', rule: 'global', message: 'No fetch.', found: 'fetch' },
    ]);
    page.props = {
        version: { id: 7, files: { ...files, 'index.tsx': 'old' } },
    };
    await draw();
    expect(checkSource).toHaveBeenCalledWith('old', {});
    expect(document.body.textContent).toContain('- code+ old');
    expect(document.body.textContent).toContain('No fetch.');
    expect(confirm.disabled).toBe(true);

    checkSource.mockReturnValue([]);
    page.props = {
        version: { id: 7, files: { ...files, 'index.tsx': 'older' } },
    };
    await draw();
    expect(confirm.disabled).toBe(false);
});

test('the source shows what changed since the version approved before', () => {
    root = createRoot(document.body.appendChild(document.createElement('div')));
    act(() =>
        root.render(
            <CodeSource
                files={{ ...files, 'index.tsx': 'a\nnew' }}
                before={{ ...files, 'index.tsx': 'a\nold' }}
            />,
        ),
    );
    const [source, manifest] = document.querySelectorAll('[role=group]');
    expect(document.querySelector('h3')!.textContent).toBe(
        'index.tsx 1 line added, 1 line removed',
    );

    expect([...source.children].map((line) => line.textContent)).toEqual([
        '  a',
        '- old',
        '+ new',
    ]);
    expect(manifest.textContent).toBe('{}');
});
