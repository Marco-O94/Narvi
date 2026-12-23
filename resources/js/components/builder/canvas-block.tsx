import {
    Component,
    createContext,
    Fragment,
    memo,
    useCallback,
    useContext,
} from 'react';
import type { ComponentType, FragmentInstance, ReactNode } from 'react';
import { components } from '@/blocks/components';
import type { Props } from '@/components/blocks/schema';
import { typeOf } from '@/components/blocks/tree';
import type { BlockInstance, BlockType } from '@/components/blocks/tree';
import type { Elements } from '@/components/builder/elements';
import { drawable, expand } from '@/components/builder/expand';
import type { Part } from '@/components/builder/expand';
import type { Writing } from '@/components/builder/writing';

/** What every block of the canvas needs. It stays the same object, or each letter would draw the whole page. */
export type CanvasTools = {
    catalogue: BlockType[];
    elements: Elements;
    writing: Writing;
    /** Store what is written. Undefined takes an optional text out of the props. */
    write: (id: string, path: string, text: string, session: number) => void;
    /** The text is finished. "next" asks for another item of the list it is in. */
    finish: (next: boolean) => void;
    /** The text as it is stored. */
    read: (id: string, path: string) => string;
};

export const CanvasContext = createContext<CanvasTools | null>(null);

/** Where the props of a part of a composite come from. Null in a block of the page, whose props are its own. */
export const OriginsContext = createContext<Record<string, string> | null>(
    null,
);

type AnyBlock = ComponentType<Props & { children?: ReactNode }>;

/** One block of the page, with no element around it: a grid gives its direct children their place. */
export const CanvasBlock = memo(function CanvasBlock({
    block,
}: {
    block: BlockInstance;
}) {
    const { catalogue, elements } = useContext(CanvasContext)!;
    const { id, type } = block;
    const mark = useCallback(
        (fragment: FragmentInstance | null) => {
            if (!fragment) {
                return;
            }

            // Not an observer of the browser: React calls it with each element that the block gets or loses.
            const marker = elements.mark(id, type) as unknown as ResizeObserver;
            fragment.observeUsing(marker);

            return () => fragment.unobserveUsing(marker);
        },
        [elements, id, type],
    );

    return (
        <Fragment ref={mark}>
            <BlockBoundary
                block={block}
                title={typeOf(catalogue, type)?.title ?? type}
            >
                <Drawn block={block} />
            </BlockBoundary>
        </Fragment>
    );
});

function Drawn({ block }: { block: BlockInstance }) {
    const { catalogue } = useContext(CanvasContext)!;
    const type = typeOf(catalogue, block.type);

    if (type?.tree) {
        const part = expand(
            {
                type: block.type,
                props: drawable(type.props, block.props) as Props,
            },
            catalogue,
        );

        return part ? (
            <DrawnPart part={part} />
        ) : (
            <Missing>A part of {type.title} is not installed.</Missing>
        );
    }

    const Block = Object.hasOwn(components, block.type)
        ? (components[block.type] as unknown as AnyBlock)
        : undefined;

    if (!type || !Block) {
        return (
            <Missing>
                {block.type} is not installed. Visitors do not see it.
            </Missing>
        );
    }

    return (
        <OriginsContext value={null}>
            <Block {...(drawable(type.props, block.props) as Props)}>
                {block.children.length > 0
                    ? block.children.map((child) => (
                          <CanvasBlock key={child.id} block={child} />
                      ))
                    : type.children.length > 0 && <Empty />}
            </Block>
        </OriginsContext>
    );
}

/** A primitive inside a composite. The author selects the composite, and never this. */
function DrawnPart({ part }: { part: Part }) {
    const { catalogue } = useContext(CanvasContext)!;
    const schema = typeOf(catalogue, part.type)?.props;
    const Block = components[part.type] as unknown as AnyBlock | undefined;

    if (!Block || !schema) {
        return <Missing>{part.type} is not installed.</Missing>;
    }

    const props = drawable(schema, part.props) as Props;

    return (
        <OriginsContext value={part.origins}>
            {part.children.length === 0 ? (
                <Block {...props} />
            ) : (
                <Block {...props}>
                    {part.children.map((child, index) => (
                        // The parts of a composite never reorder.
                        // eslint-disable-next-line react/no-array-index-key
                        <DrawnPart key={index} part={child} />
                    ))}
                </Block>
            )}
        </OriginsContext>
    );
}

/** Gives an empty container a size, to be seen and to be dropped into. */
const Empty = () => (
    <div
        data-empty-block=""
        className="col-span-full grid min-h-20 w-full cursor-pointer place-items-center rounded-md border border-dashed border-current/40 p-4 text-sm text-current/80"
    >
        Add a block
    </div>
);

const Missing = ({ children }: { children: ReactNode }) => (
    <p className="rounded-md border border-dashed border-danger bg-danger-soft p-4 text-sm text-danger">
        {children}
    </p>
);

/** Keeps the page, and what is not saved, when a block fails to render. The next change of the block tries again. */
class BlockBoundary extends Component<
    { block: BlockInstance; title: string; children: ReactNode },
    { block: BlockInstance | null; failed: boolean }
> {
    state = { block: null, failed: false };

    static getDerivedStateFromProps(
        { block }: { block: BlockInstance },
        state: { block: BlockInstance | null },
    ) {
        return block === state.block ? null : { block, failed: false };
    }

    static getDerivedStateFromError() {
        return { failed: true };
    }

    render() {
        return this.state.failed ? (
            <Missing>
                {this.props.title} cannot be shown with these values.
            </Missing>
        ) : (
            this.props.children
        );
    }
}
