// @vitest-environment jsdom
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import type { Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, test, vi } from 'vite-plus/test';
import type { PreviewReport } from '@/blocks/preview-runtime';
import {
    ChecksResult,
    CodeExamples,
    CodeSource,
    useCodeChecks,
} from '@/components/blocks/code-review';
import type { Code, Violation } from '@/components/blocks/code-review';

vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);

const { put, checkSource, buildSource, frame } = vi.hoisted(() => ({
    put: vi.fn(),
    checkSource: vi.fn(),
    buildSource: vi.fn(),
    frame: {} as {
        built?: string;
        onReport?: (failures: PreviewReport['failures']) => void;
    },
}));

vi.mock('@inertiajs/react', () => ({ router: { put } }));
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
    default: { check: { url: ({ hash }: { hash: string }) => `/${hash}` } },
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
    isOff: false,
    versions: [],
};

let root: Root;

function Screen({ found }: { found: Violation[] | null }) {
    const checks = useCodeChecks({
        type: { namespace: 'site', name: 'a' },
        hash: 'abc',
        found,
        code,
    });

    return (
        <>
            <ChecksResult checks={checks} found={found} />
            <CodeExamples type="site/a" code={code} checks={checks} />
        </>
    );
}

const open = (found: Violation[] | null = null) =>
    act(async () => {
        root = createRoot(
            document.body.appendChild(document.createElement('div')),
        );
        root.render(<Screen found={found} />);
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
    act(() => void vi.advanceTimersByTime(30_000));
    vi.useRealTimers();

    expect(put.mock.lastCall![1].violations[0].message).toContain(
        'loop without end',
    );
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
    const [source, manifest] = document.querySelectorAll('pre');

    expect([...source.children].map((line) => line.textContent)).toEqual([
        '  a',
        '- old',
        '+ new',
    ]);
    expect(manifest.textContent).toBe('{}');
});
