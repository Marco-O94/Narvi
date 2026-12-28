import { expect, test } from 'vite-plus/test';
import type { BlockInstance, BlockType } from '@/components/blocks/tree';
import { inSections, isSection } from '@/components/builder/sections';
import cases from '../../../../tests/fixtures/sections.json';

const type = (
    name: string,
    tree?: string,
    kind: BlockType['kind'] = tree ? 'composite' : 'primitive',
): BlockType => ({
    type: name,
    version: 1,
    kind,
    title: name,
    description: '',
    props: { type: 'object' },
    children: ['*'],
    tree: tree ? { type: tree, props: {}, children: [] } : null,
});

const catalogue = [
    ...[
        'core/section',
        'core/page-content',
        'core/text',
        'core/heading',
        'core/box',
        'core/button',
        'core/stack',
        'core/image',
        'core/grid',
    ].map((name) => type(name)),
    type('core/hero', 'core/section'),
    type('test/nested-section', 'core/hero'),
    type('test/nested-text', 'core/text'),
    type('test/drawing', undefined, 'markup'),
    type('site/petals'),
    type('test/nested-drawing', 'test/drawing'),
];

test('the builder wraps the blocks of a page as the server does', () => {
    for (const { name, blocks, stored, blank } of cases) {
        const given = blocks as BlockInstance[];
        const result = inSections(given, catalogue, 'page', blank);

        expect(result, name).toEqual(stored);
        expect(inSections(result, catalogue, 'page', blank), name).toBe(result);
    }
});

test('a composite is a section when it starts with one, and the place of the content stands between them', () => {
    expect(isSection('test/nested-section', catalogue)).toBe(true);
    expect(isSection('core/page-content', catalogue)).toBe(true);
    expect(isSection('test/nested-text', catalogue)).toBe(false);
    expect(isSection('test/unknown', catalogue)).toBe(false);
});

test('nothing is wrapped where core/section is not installed', () => {
    const blocks = [
        { id: 'a', type: 'core/text', version: 1, props: {}, children: [] },
    ];

    expect(inSections(blocks, [type('core/text')])).toBe(blocks);
});
