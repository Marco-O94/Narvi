import { publicComponents, typeOf } from '@/blocks/public-components';
import type { BlockComponents } from '@/blocks/render';

/** The primitives in this build, by block type: for the panel, which can show any of them at any time. */
export const components: BlockComponents = Object.assign(
    // The same object, so that the header and the footer of the site are whole in the panel too.
    publicComponents,
    Object.fromEntries(
        Object.entries(
            import.meta.glob<BlockComponents[string]>(
                '../../../blocks/*/*/index.tsx',
                { eager: true, import: 'default' },
            ),
        ).map(([file, component]) => [typeOf(file), component]),
    ),
);
