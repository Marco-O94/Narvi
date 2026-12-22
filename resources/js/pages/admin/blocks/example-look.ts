import type { BlockNode } from '@/blocks/render';
import { blockLook } from '@/components/blocks/block-groups';

/** How to draw an example. A block that the panel does not know gets some space around it, unless it is a section. */
export function exampleLook(type: string, tree: BlockNode | null) {
    const look = blockLook(type);

    return look.group === 'Modules and this site' &&
        tree?.type !== 'core/section'
        ? { ...look, width: 760, padded: true }
        : look;
}
