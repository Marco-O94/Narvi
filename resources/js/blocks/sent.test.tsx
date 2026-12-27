// @vitest-environment jsdom
import { readdirSync, readFileSync } from 'node:fs';
import { act } from 'react';
import { createRoot, hydrateRoot } from 'react-dom/client';
import { renderToString } from 'react-dom/server';
import { afterEach, expect, test, vi } from 'vite-plus/test';
import { buildSource } from '@/blocks/build-source';
import { Blocks } from '@/blocks/frame';
import { MovementScope } from '@/blocks/movement';
import type { BlockNode } from '@/blocks/render';
import { share } from '@/blocks/shared';
import {
    checkSource,
    modules,
    targetComponents,
} from '@/blocks/source-rules.mjs';

vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);
vi.stubGlobal(
    'ResizeObserver',
    class {
        observe() {}
        disconnect() {}
    },
);
vi.stubGlobal(
    'IntersectionObserver',
    class {
        observe() {}
        unobserve() {}
    },
);
// jsdom draws nothing.
HTMLCanvasElement.prototype.getContext = () => null;
vi.mock('@inertiajs/react', () => ({ usePage: () => ({}) }));
// esbuild wants the array that Node encodes a text into, and not that of jsdom.
vi.hoisted(() => {
    globalThis.Uint8Array = Object.getPrototypeOf(Buffer);
});
// In Node esbuild is there from the start, and has no file of its own to read.
vi.mock('esbuild-wasm', async (original) => ({
    ...(await original<typeof import('esbuild-wasm')>()),
    initialize: () => Promise.resolve(),
}));
afterEach(() => (document.body.innerHTML = ''));

const read = (file: string) =>
    readFileSync(`tests/fixtures/sent/site/counter/${file}`, 'utf8');
const source = read('index.tsx');
const block = JSON.parse(read('block.json')) as Parameters<
    typeof checkSource
>[1];

/** An address that gives the built file, as the server would. */
const serve = async (source: string) =>
    `data:text/javascript,${encodeURIComponent(await buildSource(source))}`;

const text = (words: string): BlockNode => ({
    type: 'core/text',
    props: { text: words },
    children: [],
});
const page = (file: string | undefined): BlockNode[] => [
    text('Before'),
    {
        type: 'core/button',
        props: { label: 'Add', action: { do: 'open', target: 'a' } },
        children: [],
    },
    {
        id: 'a',
        type: 'site/counter',
        props: { title: 'Pressed' },
        children: [text('Inside')],
        fallback: text('In its place'),
        file,
    },
];
const draw = (blocks: BlockNode[]) => (
    <MovementScope isStill={false}>
        <Blocks blocks={blocks} />
    </MovementScope>
);
const settle = () => act(() => new Promise((done) => setTimeout(done, 200)));

test('a block that was built apart takes the place of its fallback, and shares React and the engine with the page', async () => {
    expect(checkSource(source, block)).toEqual([]);

    const blocks = page(await serve(source));
    const container = document.body.appendChild(document.createElement('div'));
    container.innerHTML = renderToString(draw(blocks));
    expect(container.textContent).toContain('In its place');
    expect(container.innerHTML).not.toContain('Pressed');

    const failed = vi.fn();
    const root = await act(() =>
        hydrateRoot(container, draw(blocks), { onRecoverableError: failed }),
    );
    await settle();

    const press = (name: string) =>
        act(() =>
            [...container.querySelectorAll('button')]
                .find(({ textContent }) => textContent!.startsWith(name))!
                .click(),
        );
    expect(failed).not.toHaveBeenCalled();
    expect(container.textContent).not.toContain('In its place');
    expect(container.textContent).toContain('Pressed 0movesInside');
    expect(container.querySelector('style')!.textContent).toContain('237px');

    press('Add');
    expect(container.textContent).toContain('Pressed 10');
    act(() => root.unmount());
});

test('the fallback stays when the file is not there, and comes back after an error, and the page goes on', async () => {
    const quiet = vi.spyOn(console, 'error').mockImplementation(() => {});

    for (const [file, message] of [
        ['/none.mjs', /none\.mjs/],
        [
            await serve(source.replace('useState(0)', 'useState(3)')),
            /Three is too many/,
        ],
        [
            await serve("import a from 'axios'; export default a;"),
            /cannot import "axios"/,
        ],
    ] as const) {
        const container = document.body.appendChild(
            document.createElement('div'),
        );
        act(() => createRoot(container).render(draw(page(file))));
        await settle();

        expect(container.textContent).toContain('BeforeAddIn its place');
        expect(quiet.mock.calls.flat().map(String).join()).toMatch(message);
        quiet.mockClear();
    }

    quiet.mockRestore();
});

test('without a file, as in the panel, there is the fallback or nothing', () => {
    const [, , sent] = page(undefined);

    expect(renderToString(draw([sent]))).toContain('In its place');
    expect(renderToString(draw([{ ...sent, fallback: null }]))).toBe('');
});

test('the page has every module that the source rules let a block import', async () => {
    const components = readdirSync('resources/js/components/ui')
        .filter((file) => !/\.test\.|^sidebar/.test(file))
        .map((file) => `@/components/ui/${file.replace(/\.tsx?$/, '')}`);

    for (const [pattern, names] of modules) {
        const found = [
            ...components,
            pattern.source.slice(1, -1).replaceAll('\\', ''),
        ].filter((name) => pattern.test(name));
        expect(found, String(pattern)).not.toEqual([]);

        const take = await share(found);

        for (const name of found) {
            expect(
                Object.keys(take(name)!).filter((one) => names.test(one)),
                name,
            ).not.toEqual([]);
        }
    }

    await expect(share(['constructor'])).rejects.toThrow('cannot import');
});

test('the source rules know the components that run actions by themselves', () => {
    expect(targetComponents).toEqual(
        readdirSync('resources/js/components/ui')
            .filter((file) =>
                /\buseTarget\(/.test(
                    readFileSync(`resources/js/components/ui/${file}`, 'utf8'),
                ),
            )
            .map((file) => file.replace('.tsx', '')),
    );
});
