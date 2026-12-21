import type { ComponentType, ReactNode } from 'react';

/** A block after composites are expanded on the server: primitives only. */
export type BlockNode = {
    type: string;
    props: Record<string, unknown>;
    children: BlockNode[];
};

/** Primitive components by block type. */
export type BlockComponents = Record<string, ComponentType<never>>;

type AnyBlock = ComponentType<
    Record<string, unknown> & { children?: ReactNode }
>;

export function RenderBlock({
    node,
    components,
}: {
    node: BlockNode;
    components: BlockComponents;
}) {
    const Component = components[node.type] as unknown as AnyBlock | undefined;

    if (!Component) {
        throw new Error(`No component is installed for block "${node.type}".`);
    }

    if (node.children.length === 0) {
        return <Component {...node.props} />;
    }

    return (
        <Component {...node.props}>
            {node.children.map((child, index) => (
                // A stored tree has no stable identity below the instance, and it never reorders.
                // eslint-disable-next-line react/no-array-index-key
                <RenderBlock key={index} node={child} components={components} />
            ))}
        </Component>
    );
}
