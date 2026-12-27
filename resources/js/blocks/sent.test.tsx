// @vitest-environment jsdom
import { execFileSync } from 'node:child_process';
import { mkdtempSync, readdirSync, readFileSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { act } from 'react';
import { createRoot, hydrateRoot } from 'react-dom/client';
import { renderToString } from 'react-dom/server';
import { afterEach, expect, test, vi } from 'vite-plus/test';
import { buildSource } from '@/blocks/build-source';
import { Blocks } from '@/blocks/frame';
import { MovementScope } from '@/blocks/movement';
import { loadBlocks } from '@/blocks/public-components';
import type { BlockNode } from '@/blocks/render';
import { share } from '@/blocks/shared';
import {
    checkSource,
    modules,
    targetComponents,
    uiComponents,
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
        ['file:///none.mjs', /none\.mjs/],
        [
            await serve(source.replace('useState(0)', 'useState(3)')),
            /Three is too many/,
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

test('a fallback has the blocks inside in its place for them, each a block of its own, until the file is there', async () => {
    const row = (file: string | undefined): BlockNode[] => [
        {
            id: 'a',
            type: 'site/counter',
            props: { title: 'Pressed' },
            children: [text('One'), text('Two')],
            fallback: {
                type: 'core/grid',
                props: { columns: 'thirds' },
                children: [
                    text('Zero'),
                    {
                        $bind: 'children',
                        type: '',
                        props: {},
                        children: [],
                        data: null,
                    },
                ],
            },
            file,
        },
    ];
    // The server draws them for whoever has no JavaScript, and so does a preview.
    // Another file than that of the tests above, which is here already.
    const built = await serve(source.replace('237px', '238px'));

    for (const file of [undefined, built]) {
        const container = document.body.appendChild(
            document.createElement('div'),
        );
        container.innerHTML = renderToString(draw(row(file)));
        expect(
            [...container.querySelector('.grid')!.children].map(
                ({ textContent }) => textContent,
            ),
        ).toEqual(['Zero', 'One', 'Two']);

        const failed = vi.fn();
        await act(() =>
            hydrateRoot(container, draw(row(file)), {
                onRecoverableError: failed,
            }),
        );
        await settle();
        expect(failed).not.toHaveBeenCalled();
        expect(container.textContent).toMatch(
            file ? /^Pressed 0movesOneTwo/ : /^ZeroOneTwo/,
        );
    }
});

test('what the page does not have does not build', async () => {
    for (const name of [
        'axios',
        'https://evil.example/x.js',
        './other',
        '@/components/ui/nope',
    ]) {
        await expect(
            buildSource(`import { A } from '${name}'; export default A;`),
        ).rejects.toMatchObject({
            errors: [{ text: `A block cannot import "${name}".` }],
        });
    }
});

test('the build is the reading of the rules: no comment and no other compiler', async () => {
    const built = await buildSource(
        `import { useState } from 'react';\n// <!-- a note\nexport default function A() { /* another */ return <p>{useState(1)[0]}</p>; }`,
    );

    expect(built).not.toMatch(/a note|another/);
    expect(built).toContain(
        'export const imports = ["react/jsx-runtime","react"];',
    );
    await expect(buildSource('export default <p>')).rejects.toMatchObject({
        errors: expect.arrayContaining([
            expect.objectContaining({ location: { line: 1, column: 18 } }),
        ]),
    });
});

test('a name that the built code uses, and an export that it would turn into a member, do not build', async () => {
    for (const source of [
        // "exports.innerHTML = text" would write to what the block passes.
        'export let innerHTML = ""; const set = (exports: object, text: string) => { innerHTML = text; }; export default set;',
        'function require() { return {}; } export default require;',
        'const f = (module: object) => module; export default f;',
        'const A = () => null; export { A }; export default A;',
        'export const a = 1; export default () => null;',
    ]) {
        await expect(buildSource(source)).rejects.toMatchObject({
            errors: expect.arrayContaining([
                expect.objectContaining({
                    text: expect.stringContaining('at runtime'),
                }),
            ]),
        });
    }

    // A type leaves nothing in the code.
    await expect(
        buildSource(
            'export type Props = { a: string }; export default function A({ a }: Props) { return <p>{a}</p>; }',
        ),
    ).resolves.toContain('exports.default');
});

// It starts Node once for each source: slow where the machine is.
test('the rules refuse the same in a page as in Node, where a server may have none', () => {
    const directory = mkdtempSync(`${tmpdir()}/narvi-rules-`);
    const file = `${directory}/index.tsx`;
    writeFileSync(`${directory}/block.json`, read('block.json'));

    for (const [line, rule] of [
        ["fetch('/x');", 'global'],
        ['requestAnimationFrame(() => {});', 'global'],
        ["const a = {}['constructor'];", 'member'],
        [
            'const a = <p dangerouslySetInnerHTML={{ __html: title }} />;',
            'member',
        ],
        ['const a = [title][title];', 'member'],
        ["const a = import('react');", 'syntax'],
        ['const a = <a href={title} />;', 'url'],
        ['const a = <script />;', 'element'],
    ]) {
        const refused = source.replace(
            'const [count,',
            `${line}\n    const [count,`,
        );
        writeFileSync(file, refused);
        const found = checkSource(refused, block);

        expect(typeof document).toBe('object');
        expect(
            found.map(({ rule }) => rule),
            line,
        ).toContain(rule);
        expect(
            JSON.parse(
                execFileSync(
                    'node',
                    ['resources/js/blocks/verify-source.mjs', file],
                    { encoding: 'utf8' },
                ),
            ),
        ).toEqual(found.map((violation) => ({ file, ...violation })));
    }

    expect(
        checkSource(
            "import { Nope } from '@/components/ui/nope'; export default Nope;",
            block,
        )[0].rule,
    ).toBe('import');
}, 60_000);

test('after an error whoever pressed a button of the block goes on from its place', async () => {
    const quiet = vi.spyOn(console, 'error').mockImplementation(() => {});
    const container = document.body.appendChild(document.createElement('div'));
    const file = await serve(source);
    const root = createRoot(container);
    act(() => root.render(draw(page(file))));
    await settle();

    const button = [...container.querySelectorAll('button')].find(
        ({ textContent }) => textContent!.startsWith('Pressed'),
    )!;
    button.focus();

    for (let presses = 0; presses < 3; presses++) {
        act(() => button.click());
    }

    expect(document.activeElement?.textContent).toBe('In its place');
    act(() => root.unmount());
    quiet.mockRestore();
});

test('without a file, as in the panel, there is the fallback or nothing', () => {
    const [, , sent] = page(undefined);

    expect(renderToString(draw([sent]))).toContain('In its place');
    expect(renderToString(draw([{ ...sent, fallback: null }]))).toBe('');
});

test('the page has every module that the source rules let a block import', async () => {
    expect(uiComponents.toSorted()).toEqual(
        readdirSync('resources/js/components/ui')
            .filter((file) => !/\.test\.|^sidebar/.test(file))
            .map((file) => file.replace(/\.tsx?$/, ''))
            .toSorted(),
    );
    const components = uiComponents.map((name) => `@/components/ui/${name}`);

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

test('the classes of a block reach the window that it opens, and not the blocks in it', async () => {
    const file = await serve(`
        import { useState } from 'react';
        import { Dialog, DialogContent, DialogTitle, DialogTrigger } from '@/components/ui/dialog';

        export default function Window({ title, children }) {
            return (
                <Dialog>
                    <DialogTrigger>Open</DialogTrigger>
                    <DialogContent aria-describedby={undefined} className="p-[37px]" overlayClassName="bg-[#0b1528]" closeClassName="size-[51px]">
                        <DialogTitle>{title}</DialogTitle>
                        {children}
                    </DialogContent>
                </Dialog>
            );
        }
    `);
    const container = document.body.appendChild(document.createElement('div'));
    const inner: BlockNode = {
        type: 'core/dialog',
        props: { title: 'Inner', label: 'Inner' },
        children: [],
    };
    await loadBlocks([inner]);
    act(() =>
        createRoot(container).render(
            draw([
                {
                    id: 'w',
                    type: 'site/window',
                    props: { title: 'Tokyo' },
                    children: [inner],
                    fallback: text('Closed'),
                    file,
                },
            ]),
        ),
    );
    await settle();
    act(() => container.querySelector('button')!.click());

    // Its rules hold for what is inside the element around the <style>, and not for that element.
    const window = document.querySelector('[role=dialog]')!;
    const holder = window.parentElement!;
    expect(holder.dataset.sentPortal).toBe('');
    expect(holder.querySelector('style')!.textContent).toContain('37px');
    expect(window.className).toContain('p-[37px]');
    expect(
        holder.querySelector('[data-slot=dialog-overlay]')!.className,
    ).toContain('bg-[#0b1528]');

    act(() =>
        window.querySelector<HTMLElement>('[data-sent-slot] button')!.click(),
    );
    const inside = [...document.querySelectorAll('[role=dialog]')].find(
        (one) => one.querySelector('h2')!.textContent === 'Inner',
    )!;
    expect(inside.parentElement).toBe(document.body);
});
