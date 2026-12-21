// @vitest-environment jsdom
// Run by `php artisan narvi:verify`, which prepares NARVI_VERIFY_DIR. Not a test to run by hand.
import { readFileSync, writeFileSync } from 'node:fs';
import axe from 'axe-core';
import { renderToStaticMarkup } from 'react-dom/server';
import { test } from 'vite-plus/test';
import { RenderBlock } from '@/blocks/render';
import type { BlockComponents, BlockNode } from '@/blocks/render';

type Case = { file: string; path: string; tree: BlockNode };
type Work = {
    components: { type: string; module: string; file: string }[];
    cases: Case[];
};
type Result = {
    file: string;
    path: string;
    rule: string;
    message: string;
    found?: string;
};

const directory = process.env.NARVI_VERIFY_DIR;

// Rules about a whole page, which a single block cannot satisfy. Colour contrast needs a real
// browser: jsdom does not lay out or paint.
const pageRules = [
    'bypass',
    'color-contrast',
    'document-title',
    'html-has-lang',
    'landmark-one-main',
    'page-has-heading-one',
    'region',
];

// Rules about the parent of an element. A block made to sit inside another block (a list item)
// has no parent when its own fixture is rendered, so its outermost element is not judged by them.
const parentRules = ['aria-required-parent', 'dlitem', 'listitem'];

const message = (error: unknown) =>
    error instanceof Error ? error.message : String(error);

const types = (node: BlockNode): string[] => [
    node.type,
    ...node.children.flatMap(types),
];

test.skipIf(!directory)(
    'every fixture renders and is accessible',
    { timeout: 170_000 },
    async () => {
        const work = JSON.parse(
            readFileSync(`${directory}/cases.json`, 'utf8'),
        ) as Work;
        const results: Result[] = [];
        const components: BlockComponents = {};
        const broken = new Set<string>();

        // One at a time, so a component that fails to load is the only one that goes unrendered.
        for (const { type, module, file } of work.components) {
            try {
                const loaded = (await import(/* @vite-ignore */ module)) as {
                    default?: BlockComponents[string];
                };

                if (!loaded.default) {
                    throw new Error('index.tsx has no default export.');
                }

                components[type] = loaded.default;
            } catch (error) {
                broken.add(type);
                results.push({
                    file,
                    path: '',
                    rule: 'render',
                    message: `The component does not load: ${message(error)}`,
                });
            }
        }

        for (const { file, path, tree } of work.cases) {
            if (types(tree).some((type) => broken.has(type))) {
                continue;
            }

            try {
                document.body.innerHTML = renderToStaticMarkup(
                    <RenderBlock node={tree} components={components} />,
                );
            } catch (error) {
                results.push({
                    file,
                    path,
                    rule: 'render',
                    message: `The fixture does not render: ${message(error)}`,
                });

                continue;
            }

            const audit = await axe.run(document.body, {
                elementRef: true,
                rules: Object.fromEntries(
                    pageRules.map((rule) => [rule, { enabled: false }]),
                ),
            });

            for (const violation of audit.violations) {
                const node = violation.nodes.find(
                    ({ element }) =>
                        !parentRules.includes(violation.id) ||
                        element?.parentElement !== document.body,
                );

                if (node) {
                    results.push({
                        file,
                        path,
                        rule: 'a11y',
                        message: `${violation.help} (${violation.id}). ${violation.helpUrl}`,
                        found: node.html,
                    });
                }
            }
        }

        writeFileSync(`${directory}/results.json`, JSON.stringify(results));
    },
);
