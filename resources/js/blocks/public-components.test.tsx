import { expect, test } from 'vite-plus/test';
import type { BlockNode } from '@/blocks/render';
import { loadBlocks, publicComponents } from '@/blocks/public-components';

const node = (type: string, children: BlockNode[] = []): BlockNode => ({
    type,
    props: {},
    children,
});

test('the public site reads only the components that its page needs', async () => {
    expect(publicComponents['core/text']).toBeDefined();
    expect(publicComponents['core/icon']).toBeUndefined();

    await loadBlocks(
        [node('core/section', [node('core/tabs', [node('core/icon')])])],
        undefined,
        [node('core/map'), node('site/missing'), node('constructor')],
    );

    expect(publicComponents['core/tabs']).toBeDefined();
    expect(publicComponents['core/icon']).toBeDefined();
    expect(publicComponents['core/map']).toBeDefined();
    expect(publicComponents['core/gallery']).toBeUndefined();
    expect(Object.hasOwn(publicComponents, 'constructor')).toBe(false);
});
