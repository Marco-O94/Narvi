import { Plus } from 'lucide-react';
import {
    Component,
    createContext,
    Fragment,
    memo,
    useCallback,
    useContext,
} from 'react';
import type { ComponentType, FragmentInstance, ReactNode } from 'react';
import { BlockId } from '@/blocks/actions';
import { components } from '@/blocks/components';
import { MarkupBlock } from '@/blocks/markup';
import type { Props } from '@/components/blocks/schema';
import { typeOf } from '@/components/blocks/tree';
import type { BlockInstance, BlockType } from '@/components/blocks/tree';
import { placeOf } from '@/components/builder/document';
import type { Elements } from '@/components/builder/elements';
import { drawable, expand } from '@/components/builder/expand';
import type { Part } from '@/components/builder/expand';
import { LiveData } from '@/components/builder/live-data';
import type { Writing } from '@/components/builder/writing';
import { t } from '@/lib/t';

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

/** The type of the block that draws a text. */
export const TypeContext = createContext('');

type AnyBlock = ComponentType<Props & { children?: ReactNode }>;

/** Undefined when the build has no component for it. A markup block needs none: all that it draws is in the catalogue. */
const componentOf = (type: BlockType | undefined): AnyBlock | undefined => {
    if (type?.drawing) {
        const { drawing } = type;

        if (!markups.has(drawing)) {
            markups.set(drawing, ({ children, ...props }) => (
                <MarkupBlock drawing={drawing} props={props}>
                    {children}
                </MarkupBlock>
            ));
        }

        return markups.get(drawing);
    }

    return type && Object.hasOwn(components, type.type)
        ? (components[type.type] as unknown as AnyBlock)
        : undefined;
};

/** The same component at each letter, or React would draw the block from the start. */
const markups = new WeakMap<object, AnyBlock>();

/** One block of the page, with no element around it: a grid gives its direct children their place. */
export const CanvasBlock = memo(function CanvasBlock({
    block,
    place,
}: {
    block: BlockInstance;
    /** From placeOf(). */
    place?: string;
    /** Read by the markup block around it. */
    slot?: string;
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
                <BlockId id={id}>
                    <Drawn block={block} place={place} />
                </BlockId>
            </BlockBoundary>
        </Fragment>
    );
});

function Drawn({
    block,
    place,
}: {
    block: BlockInstance;
    place: string | undefined;
}) {
    const { catalogue } = useContext(CanvasContext)!;
    const type = typeOf(catalogue, block.type);

    // A block with code is not drawn here, and its fallback holds none of the blocks in it: they stand below, to be written.
    const below = type?.fallback !== undefined && block.children.length > 0 && (
        <Below>
            {block.children.map((child, index) => (
                <CanvasBlock
                    key={child.id}
                    block={child}
                    place={placeOf(block.children, index, catalogue, {
                        type: block.type,
                        place,
                    })}
                />
            ))}
        </Below>
    );

    if (type?.tree ?? type?.fallback) {
        const part = expand(
            {
                type: block.type,
                props: drawable(type.props, block.props) as Props,
            },
            catalogue,
        );
        // The same tree, with the props as they are stored.
        const stored = expand(block, catalogue);

        return part && stored ? (
            <>
                <DrawnPart part={part} stored={stored} />
                {below}
            </>
        ) : (
            <Missing>
                {t(
                    'A part of :title is not installed, its module is off, or an administrator has to approve it first. Visitors do not see that part.',
                    { title: type.title },
                )}
            </Missing>
        );
    }

    const Block = componentOf(type);

    if (type?.fallback === null) {
        return (
            <>
                <StandIn {...type} />
                {below}
            </>
        );
    }

    if (!type || !Block) {
        return (
            <Missing>
                {t(
                    ':type is not installed, its module is off, or an administrator has to approve it first. Visitors do not see it.',
                    { type: block.type },
                )}
            </Missing>
        );
    }

    return (
        <OriginsContext value={null}>
            <TypeContext value={block.type}>
                <Answered
                    type={type}
                    stored={block.props}
                    props={drawable(type.props, block.props) as Props}
                >
                    {(props) => (
                        <Block {...props}>
                            {block.children.length > 0
                                ? block.children.map((child, index) => (
                                      <CanvasBlock
                                          key={child.id}
                                          block={child}
                                          slot={child.slot}
                                          place={placeOf(
                                              block.children,
                                              index,
                                              catalogue,
                                              { type: block.type, place },
                                          )}
                                      />
                                  ))
                                : place && <Empty place={place} />}
                        </Block>
                    )}
                </Answered>
            </TypeContext>
        </OriginsContext>
    );
}

/** The props of a block, with what its source answers when it has one: to what is stored, as on the public page. */
const Answered = ({
    type,
    stored,
    props,
    children,
}: {
    type: BlockType;
    stored: Props;
    props: Props;
    children: (props: Props) => ReactNode;
}) =>
    type.data ? (
        <LiveData type={type.type} title={type.title} props={stored}>
            {(data) => children({ ...props, data })}
        </LiveData>
    ) : (
        children(props)
    );

/** A block inside a composite. The author selects the composite, and never this. */
function DrawnPart({
    part,
    stored,
}: {
    part: Part;
    stored: Part;
    /** Read by the markup block around it. */
    slot?: string;
}) {
    const { catalogue } = useContext(CanvasContext)!;
    const type = typeOf(catalogue, part.type);
    const Block = componentOf(type);

    if (type?.fallback === null) {
        return <StandIn {...type} />;
    }

    if (!Block || !type) {
        return (
            <Missing>
                {t(':type is not installed.', { type: part.type })}
            </Missing>
        );
    }

    return (
        <BlockId id={part.id}>
            <OriginsContext value={part.origins}>
                <TypeContext value={part.type}>
                    <Answered
                        type={type}
                        stored={stored.props}
                        props={drawable(type.props, part.props) as Props}
                    >
                        {(props) =>
                            part.children.length === 0 ? (
                                <Block {...props} />
                            ) : (
                                <Block {...props}>
                                    {part.children.map((child, index) => (
                                        <DrawnPart
                                            // The parts of a composite never reorder.
                                            // eslint-disable-next-line react/no-array-index-key
                                            key={index}
                                            part={child}
                                            slot={child.slot}
                                            stored={stored.children[index]}
                                        />
                                    ))}
                                </Block>
                            )
                        }
                    </Answered>
                </TypeContext>
            </OriginsContext>
        </BlockId>
    );
}

/** Gives an empty container a size, to be seen and to be dropped into. */
const Empty = ({ place }: { place: string }) => (
    <button
        type="button"
        data-empty-block=""
        aria-label={t('Add a block in :place', { place })}
        className="flex min-h-20 w-full flex-1 cursor-pointer items-center justify-center gap-2 rounded-[8px] border-[1.5px] border-dashed border-current/45 font-sans text-base/6 text-current opacity-75 outline-none hover:bg-current/6 hover:opacity-100 focus-visible:opacity-100 focus-visible:ring-[3px] focus-visible:ring-ring/50"
    >
        <Plus aria-hidden="true" className="size-4" />
        {t('Add a block')}
    </button>
);

const Missing = ({ children }: { children: ReactNode }) => (
    <p className="rounded-md border border-dashed border-danger bg-danger-soft p-4 text-sm text-danger">
        {children}
    </p>
);

/** Beside each other where they fit, as in most blocks that turn or sort what they hold. */
const Below = ({ children }: { children: ReactNode }) => (
    <div className="mt-4 grid grid-cols-[repeat(auto-fit,minmax(min(100%,14rem),1fr))] gap-4">
        {children}
    </div>
);

/** In the place of a block whose code came in at runtime: it never runs here. */
const StandIn = ({ title, held }: Pick<BlockType, 'title' | 'held'>) => (
    <p className="rounded-md border border-dashed border-current/45 p-4 font-sans text-sm text-current">
        {t(
            held
                ? ':title is a block with code that visitors do not get now: an administrator has to approve it, or to turn on “Run blocks with code”. It has no fallback, so they see nothing here.'
                : ':title is a block with code. It runs only on the public pages.',
            { title },
        )}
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
                {t(':title cannot be shown with these values.', {
                    title: this.props.title,
                })}
            </Missing>
        ) : (
            this.props.children
        );
    }
}
