import {
    Children,
    Component,
    createRef,
    useContext,
    useEffect,
    useState,
} from 'react';
import type { ComponentType, ReactNode } from 'react';
import { createPortal } from 'react-dom';
import { DialogThemeContext, SentPortalContext } from '@/blocks/sent-portal';
import { InPlaceContext } from '@/blocks/in-place';
import { jsxInPage, PageWidthContext, useInPage } from '@/blocks/page-width';
import { BlockTextContext } from '@/lib/block-text';

type Props = Record<string, unknown> & { children?: ReactNode };

/** The file that buildSource() makes of the code of a block. */
export type Built = {
    /** The modules that it takes from the page. */
    imports: string[];
    style: string;
    default: (
        require: (name: string) => unknown,
        module: { exports: { default?: ComponentType<Props> } },
    ) => void;
};

/** Make the component of a built block, with the modules of this page. This runs its code. */
export async function assemble(
    { imports, style, default: run }: Built,
    isInBuilder = false,
) {
    // Loaded here, so that a page without such a block does not download it.
    const { share } = await import('@/blocks/shared');
    const module: Parameters<typeof run>[1] = { exports: {} };
    const modules = await share(imports);
    run(
        (name) =>
            isInBuilder && name === 'react/jsx-runtime'
                ? jsxInPage(modules(name)!)
                : modules(name),
        module,
    );
    const Block = module.exports.default;

    if (!Block) {
        throw new Error('The block has no default export.');
    }

    return function Sent({ children, ...props }: Props) {
        const [portal, setPortal] = useState<HTMLElement | null>(null);
        const styled = useInPage(style);
        // Where the builder writes in the page.
        const isWritten = useContext(BlockTextContext) !== null;
        const theme = useContext(DialogThemeContext);

        return (
            <div data-sent="">
                <SentPortalContext value={portal ?? undefined}>
                    <InPlaceContext value={isWritten}>
                        <Block {...props}>
                            {/* The style ends here: what a page puts in the block keeps its own. Each apart, for a block that gives each a place. */}
                            {Children.count(children) === 0
                                ? undefined
                                : Children.map(children, (child) => (
                                      <div
                                          data-sent-slot=""
                                          className="contents"
                                      >
                                          <SentPortalContext value={undefined}>
                                              <InPlaceContext value={false}>
                                                  {child}
                                              </InPlaceContext>
                                          </SentPortalContext>
                                      </div>
                                  ))}
                        </Block>
                    </InPlaceContext>
                </SentPortalContext>
                {/* It holds in the element around it alone. After the block, which is then still the first there. */}
                <style>{styled}</style>
                {/* And once more around the windows and the menus that the block opens, which are drawn at the end of the page. */}
                {createPortal(
                    <div
                        ref={setPortal}
                        data-sent-portal=""
                        className="contents"
                        style={theme}
                    >
                        <style>{styled}</style>
                    </div>,
                    document.body,
                )}
            </div>
        );
    };
}

const files = new Map<string, ReturnType<typeof assemble>>();
/** Those that are here: such a block is drawn at once, also when it moves to another place in the builder. */
const ready = new Map<string, ComponentType<Props>>();

/** A page of the panel can lead to a public one without a new document, and the builder gives the code something else. */
const nameOf = (file: string, isInBuilder: boolean) =>
    isInBuilder ? `${file} in the builder` : file;

/** Once for each file. One that failed is asked again by the next page. */
function load(file: string, isInBuilder: boolean) {
    const name = nameOf(file, isInBuilder);

    if (!files.has(name)) {
        files.set(
            name,
            Promise.all([
                // From the address of the page: with the development server this module comes from another one.
                import(
                    /* @vite-ignore */ new URL(file, document.baseURI).href
                ) as Promise<Built>,
                // assemble() needs it: not one after the other.
                import('@/blocks/shared'),
            ]).then(async ([built]) => {
                const Block = await assemble(built, isInBuilder);
                ready.set(name, Block);

                return Block;
            }),
        );
        files.get(name)!.catch(() => files.delete(name));
    }

    return files.get(name)!;
}

/**
 * A block whose code came in at runtime. The page has its fallback on the server, until the file is there, and after an error.
 */
export function SentBlock({
    file,
    props,
    fallback,
    children,
}: {
    /** The address of the built file. */
    file: string;
    props: Record<string, unknown>;
    fallback: ReactNode;
    children?: ReactNode;
}) {
    const isInBuilder = useContext(PageWidthContext) !== null;
    const [Block, setBlock] = useState<ComponentType<Props> | null>(
        () => ready.get(nameOf(file, isInBuilder)) ?? null,
    );

    useEffect(() => {
        let isHere = true;

        load(file, isInBuilder).then(
            (Block) => isHere && setBlock(() => Block),
            // The fallback stays, and the rest of the page.
            (error: unknown) => console.error(error),
        );

        return () => {
            isHere = false;
        };
    }, [file, isInBuilder]);

    return Block ? (
        <SentBoundary given={props} fallback={fallback}>
            <Block {...props}>{children}</Block>
        </SentBoundary>
    ) : (
        fallback
    );
}

/** React logs the error to the console. Other props try again: in the builder an author corrects the value that failed. */
class SentBoundary extends Component<
    { given: Props; fallback: ReactNode; children: ReactNode },
    { given: Props; failed: boolean }
> {
    state = { given: this.props.given, failed: false };

    place = createRef<HTMLDivElement>();

    static getDerivedStateFromProps(
        { given }: { given: Props },
        state: { given: Props },
    ) {
        return given === state.given ? null : { given, failed: false };
    }

    static getDerivedStateFromError() {
        return { failed: true };
    }

    getSnapshotBeforeUpdate() {
        return document.activeElement;
    }

    /** What was pressed went away with the block: whoever uses the keyboard goes on from here, and a screen reader reads what came. */
    componentDidUpdate(
        _: unknown,
        { failed }: { failed: boolean },
        focused: Element | null,
    ) {
        if (this.state.failed && !failed && focused?.isConnected === false) {
            this.place.current?.focus();
        }
    }

    render() {
        return this.state.failed ? (
            <div ref={this.place} tabIndex={-1} className="outline-none">
                {this.props.fallback}
            </div>
        ) : (
            this.props.children
        );
    }
}
