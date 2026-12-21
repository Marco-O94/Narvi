import type { BlockComponents } from '@/blocks/render';

/** The primitives in this build, by block type. */
export const components: BlockComponents = Object.fromEntries(
    Object.entries(
        import.meta.glob<BlockComponents[string]>(
            '../../../blocks/*/*/index.tsx',
            { eager: true, import: 'default' },
        ),
    ).map(([file, component]) => [
        file.split('/').slice(-3, -1).join('/'),
        component,
    ]),
);
