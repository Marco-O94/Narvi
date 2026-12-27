import { compile } from 'tailwindcss';
import base from 'tailwindcss/index.css?raw';
import animate from 'tw-animate-css?raw';
import app from '../../css/app.css?raw';

/**
 * Build the code of a block in the browser, into the file that sent.tsx reads. It never runs the code. What the block imports is not in the
 * file: it gets it from the page. Call it only with a source that checkSource() accepts.
 *
 * @throws with "errors", when the source cannot be read, and when it imports what the page does not have
 */
export async function buildSource(source: string): Promise<string> {
    const [{ emitSource }, { isShared }] = await Promise.all([
        import('@/blocks/source-rules.mjs'),
        import('@/blocks/shared'),
    ]);
    const { code, imports, errors } = emitSource(source);
    const refused = [
        ...errors,
        ...imports
            .filter((name) => !isShared(name))
            .map((name) => ({
                text: `A block cannot import "${name}".`,
                location: null,
            })),
    ];

    if (refused.length > 0) {
        throw Object.assign(new Error('The block does not build.'), {
            errors: refused,
        });
    }

    return [
        `export const imports = ${JSON.stringify(imports)};`,
        `export const style = ${JSON.stringify(await styleOf(source))};`,
        `export default (require, module) => {\nconst exports = module.exports;\n${code}};`,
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
