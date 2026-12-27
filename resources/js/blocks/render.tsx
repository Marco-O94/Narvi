import type { ComponentType, ReactNode } from 'react';
import { BlockId } from '@/blocks/actions';
import { filled } from '@/blocks/inside';
import type { Place } from '@/blocks/inside';
import { MarkupBlock } from '@/blocks/markup';
import type { Drawing } from '@/blocks/markup';
import { SentBlock } from '@/blocks/sent';

/** A block after composites are expanded on the server: a primitive or a markup block. */
export type BlockNode = Place & {
    /** Only of a block that an action can have as its target. */
    id?: string;
    type: string;
    props: Record<string, unknown>;
    children: BlockNode[];
    /** The place of the block around it that it goes in, by its name: only a markup block has more than one. */
    slot?: string;
    /** What the source of the block answered. Null when it did not, or the site does not have the block: it is left out. */
    data?: Record<string, unknown> | null;
    /** Of a markup block, which has no component in the build. */
    drawing?: Drawing;
    /** Of a block whose code came in at runtime, which has no component in the build: what stands in for it, or null for nothing. */
    fallback?: BlockNode | null;
    /** The address of the file that runs it. Only a public page and the builder have it. */
    file?: string;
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
    /** Read by the markup block around it. */
    slot?: string;
}) {
    // Before the component: the block may be one that the site does not have, such as one of a module that is off.
    if (node.data === null) {
        return null;
    }

    const children = node.children.map((child, index) => (
        <RenderBlock
            // A stored tree has no stable identity below the instance, and it never reorders.
            // eslint-disable-next-line react/no-array-index-key
            key={index}
            node={child}
            slot={child.slot}
            components={components}
        />
    ));

    if (node.drawing) {
        return (
            <MarkupBlock drawing={node.drawing} props={node.props}>
                {children}
            </MarkupBlock>
        );
    }

    const Component = components[node.type] as unknown as AnyBlock | undefined;
    const props = node.data ? { ...node.props, data: node.data } : node.props;

    if (!Component && node.fallback !== undefined) {
        const fallback = node.fallback && (
            <RenderBlock
                node={filled(node.fallback, node.children)}
                components={components}
            />
        );

        return node.file ? (
            <BlockId id={node.id}>
                <SentBlock file={node.file} props={props} fallback={fallback}>
                    {children}
                </SentBlock>
            </BlockId>
        ) : (
            fallback
        );
    }

    if (!Component) {
        throw new Error(`No component is installed for block "${node.type}".`);
    }

    return (
        <BlockId id={node.id}>
            {node.children.length === 0 ? (
                <Component {...props} />
            ) : (
                <Component {...props}>{children}</Component>
            )}
        </BlockId>
    );
}
