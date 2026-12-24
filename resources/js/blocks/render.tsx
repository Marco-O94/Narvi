import type { ComponentType, ReactNode } from 'react';

/** A block after composites are expanded on the server: primitives only. */
export type BlockNode = {
    type: string;
    props: Record<string, unknown>;
    children: BlockNode[];
    /** What the source of the block answered. Null when it did not, or the site does not have the block: it is left out. */
    data?: Record<string, unknown> | null;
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
    // Before the component: the block may be one that the site does not have, such as one of a module that is off.
    if (node.data === null) {
        return null;
    }

    const Component = components[node.type] as unknown as AnyBlock | undefined;

    if (!Component) {
        throw new Error(`No component is installed for block "${node.type}".`);
    }

    const props = node.data ? { ...node.props, data: node.data } : node.props;

    if (node.children.length === 0) {
        return <Component {...props} />;
    }

    return (
        <Component {...props}>
            {node.children.map((child, index) => (
                // A stored tree has no stable identity below the instance, and it never reorders.
                // eslint-disable-next-line react/no-array-index-key
                <RenderBlock key={index} node={child} components={components} />
            ))}
        </Component>
    );
}
