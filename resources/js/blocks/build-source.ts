import { build, initialize } from 'esbuild-wasm';
import engine from 'esbuild-wasm/esbuild.wasm?url';
import { compile } from 'tailwindcss';
import base from 'tailwindcss/index.css?raw';
import animate from 'tw-animate-css?raw';
import app from '../../css/app.css?raw';

/** esbuild starts once for a page. */
let started: Promise<void> | undefined;

/**
 * Build the code of a block in the browser, into the file that sent.tsx reads. It never runs the code. What the block imports is not in the
 * file: it gets it from the page. Call it only with a source that checkSource() accepts.
 *
 * @throws with "errors", when esbuild cannot read the source, and when it imports what the page does not have
 */
export async function buildSource(source: string): Promise<string> {
    await (started ??= initialize({ wasmURL: engine }));

    const { outputFiles, metafile } = await build({
        stdin: { contents: source, loader: 'tsx', sourcefile: 'index.tsx' },
        bundle: true,
        external: ['*'],
        format: 'cjs',
        target: 'es2022',
        jsx: 'automatic',
        charset: 'utf8',
        legalComments: 'none',
        logLevel: 'silent',
        tsconfigRaw: {},
        metafile: true,
        write: false,
    });
    const imports = new Set(
        Object.values(metafile.outputs).flatMap(({ imports }) =>
            imports.map(({ path }) => path),
        ),
    );
    const { isShared } = await import('@/blocks/shared');
    const unknown = [...imports].filter((name) => !isShared(name));

    if (unknown.length > 0) {
        throw Object.assign(new Error('The block does not build.'), {
            errors: unknown.map((name) => ({
                text: `A block cannot import "${name}".`,
                location: null,
            })),
        });
    }

    return [
        `export const imports = ${JSON.stringify([...imports])};`,
        `export const style = ${JSON.stringify(await styleOf(source))};`,
        `export default (require, module) => {\n${outputFiles[0].text}};`,
        '',
    ].join('\n');
}

const sheets: Record<string, string> = {
    app,
    tailwindcss: base,
    'tw-animate-css': animate,
};

/**
 * The classes of Tailwind that the block uses. The build of the site has only those that it found in the repository. They hold inside the block
 * alone: there they win over the same ones of the site, whose order is another.
 */
async function styleOf(source: string) {
    const tailwind = await compile(
        '@reference "app"; @layer utilities { @scope to ([data-sent-slot]) { @tailwind utilities; } }',
        {
            base: '/',
            loadStylesheet: async (id) => ({
                path: id,
                base: '/',
                content: sheets[id],
            }),
        },
    );

    // Whatever stands between spaces and quotes. Tailwind leaves out what is no class.
    return tailwind.build(source.split(/[\s"'`]+/));
}
