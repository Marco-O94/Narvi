import { Plus } from 'lucide-react';
import {
    cloneElement,
    Component,
    createContext,
    Fragment,
    memo,
    useCallback,
    useContext,
} from 'react';
import type {
    ComponentType,
    FragmentInstance,
    ReactElement,
    ReactNode,
} from 'react';
import { BlockId } from '@/blocks/actions';
import { components } from '@/blocks/components';
import { hasPlace } from '@/blocks/inside';
import { MarkupBlock } from '@/blocks/markup';
import { SentBlock } from '@/blocks/sent';
import type { Props } from '@/components/blocks/schema';
import { typeOf } from '@/components/blocks/tree';
import type { BlockInstance, BlockType } from '@/components/blocks/tree';
import { placeOf } from '@/components/builder/document';
import type { Elements } from '@/components/builder/elements';
import { drawable, instead } from '@/components/builder/expand';
import type { Part } from '@/components/builder/expand';
import { LiveData } from '@/components/builder/live-data';
import { CONTENT } from '@/components/builder/sections';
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

    const children = block.children.map((child, index) => (
        <CanvasBlock
            key={child.id}
            block={child}
            slot={child.slot}
            place={placeOf(block.children, index, catalogue, {
                type: block.type,
                place,
            })}
        />
    ));
    const props = (type && drawable(type.props, block.props)) as Props;
    const inside =
        children.length > 0
            ? children
            : place
              ? [<Empty key="empty" place={place} />]
              : [];
    const held = inside.length > 0 ? inside : undefined;
    const standsIn = type && (
        <Instead
            type={type}
            node={{ type: block.type, props }}
            stored={block}
            inside={inside}
        >
            {type.fallback !== undefined && children.length > 0 && (
                <Below>{children}</Below>
            )}
        </Instead>
    );

    if (type?.tree || (type?.fallback !== undefined && !type.file)) {
        return standsIn;
    }

    if (type?.type === CONTENT) {
        return <AnyPage />;
    }

    const Block = componentOf(type);

    if (!type || (!Block && !type.file)) {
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
                <Answered type={type} stored={block.props} props={props}>
                    {(props) =>
                        type.file ? (
                            // As on the public page: the code gets the props of the block and the blocks in it, and nothing of the builder.
                            <SentBlock
                                file={type.file}
                                props={props}
                                fallback={standsIn}
                            >
                                {held}
                            </SentBlock>
                        ) : (
                            Block && <Block {...props}>{held}</Block>
                        )
                    }
                </Answered>
            </TypeContext>
        </OriginsContext>
    );
}

/** What stands in the place of a block: the tree of a composite, or the fallback of one whose code does not run now. */
function Instead({
    type,
    node,
    stored,
    inside = [],
    children,
}: {
    type: BlockType;
    /** With the props that can be drawn. */
    node: Pick<Part, 'id' | 'type' | 'props'> & Partial<Part>;
    /** With the props as they are stored. */
    stored: Pick<Part, 'id' | 'type' | 'props'>;
    /** What goes in the place that a fallback has for the blocks inside. */
    inside?: ReactElement<{ slot?: string }>[];
    /** The same blocks, to be selected and written, where it has no such place. */
    children?: ReactNode;
}) {
    const { catalogue } = useContext(CanvasContext)!;

    if (type.fallback === null) {
        return (
            <>
                <StandIn {...type} />
                {children}
            </>
        );
    }

    const part = instead(node, catalogue);
    const storedPart = instead(stored, catalogue);

    return part && storedPart ? (
        <>
            <DrawnPart part={part} stored={storedPart} inside={inside} />
            {!hasPlace(part) && children}
        </>
    ) : (
        <>
            <Missing>
                {t(
                    'A part of :title is not installed, its module is off, or an administrator has to approve it first. Visitors do not see that part.',
                    { title: type.title },
                )}
            </Missing>
            {children}
        </>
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
    inside,
}: {
    part: Part;
    stored: Part;
    /** As in Instead. */
    inside?: ReactElement<{ slot?: string }>[];
    /** Read by the markup block around it. */
    slot?: string;
}) {
    const { catalogue } = useContext(CanvasContext)!;
    const type = typeOf(catalogue, part.type);
    const Block = componentOf(type);

    if (type?.fallback === null && !type.file) {
        return <StandIn {...type} />;
    }

    if (!type || (!Block && !type.file)) {
        return (
            <Missing>
                {t(':type is not installed.', { type: part.type })}
            </Missing>
        );
    }

    const drawn = part.children.flatMap((child, index) =>
        child.$bind
            ? (inside ?? []).map((block) =>
                  // Not the key of a part beside it.
                  cloneElement(block, {
                      key: `inside ${block.key}`,
                      slot: child.slot,
                  }),
              )
            : [
                  <DrawnPart
                      // The parts of a composite never reorder.
                      // eslint-disable-next-line react/no-array-index-key
                      key={index}
                      part={child}
                      slot={child.slot}
                      stored={stored.children[index]}
                      inside={inside}
                  />,
              ],
    );
    const children = drawn.length === 0 ? undefined : drawn;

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
                            type.file ? (
                                <SentBlock
                                    file={type.file}
                                    props={props}
                                    fallback={
                                        <Instead
                                            type={type}
                                            node={part}
                                            stored={stored}
                                            inside={drawn}
                                        />
                                    }
                                >
                                    {children}
                                </SentBlock>
                            ) : (
                                Block && <Block {...props}>{children}</Block>
                            )
                        }
                    </Answered>
                </TypeContext>
            </OriginsContext>
        </BlockId>
    );
}

/** Where the content of a page goes, while what is around every page is changed. */
export const AnyPage = () => (
    <div className="grid h-full min-h-80 place-items-center border-t border-dashed px-5 text-center text-sm/6 text-muted-foreground">
        {t('The content of each page goes here.')}
    </div>
);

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

/** In the place of a block whose code came in at runtime and does not run now. */
const StandIn = ({ title, held }: Pick<BlockType, 'title' | 'held'>) => (
    <p className="rounded-md border border-dashed border-current/45 p-4 font-sans text-sm text-current">
        {t(
            held
                ? ':title is a block with code that visitors do not get now: an administrator has to approve it, or to turn on “Run blocks with code”. It has no fallback, so they see nothing here.'
                : ':title is a block with code that does not run here: its file did not load, or it fails with these values. It has no fallback, so visitors see nothing in its place.',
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
