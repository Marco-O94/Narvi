import { Children, Component, useEffect, useState } from 'react';
import type { ComponentType, ReactNode } from 'react';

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
export async function assemble({ imports, style, default: run }: Built) {
    // Loaded here, so that a page without such a block does not download it.
    const { share } = await import('@/blocks/shared');
    const module: Parameters<typeof run>[1] = { exports: {} };
    run(await share(imports), module);
    const Block = module.exports.default;

    if (!Block) {
        throw new Error('The block has no default export.');
    }

    return function Sent({ children, ...props }: Props) {
        return (
            <div>
                <Block {...props}>
                    {/* The style ends here: what a page puts in the block keeps its own. Each apart, for a block that gives each a place. */}
                    {Children.count(children) === 0
                        ? undefined
                        : Children.map(children, (child) => (
                              <div data-sent-slot="" className="contents">
                                  {child}
                              </div>
                          ))}
                </Block>
                {/* It holds in the element around it alone. After the block, which is then still the first there. */}
                <style>{style}</style>
            </div>
        );
    };
}

const files = new Map<string, ReturnType<typeof assemble>>();

/** Once for each file. One that failed is asked again by the next page. */
function load(file: string) {
    if (!files.has(file)) {
        files.set(
            file,
            (import(/* @vite-ignore */ file) as Promise<Built>).then(assemble),
        );
        files.get(file)!.catch(() => files.delete(file));
    }

    return files.get(file)!;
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
    const [Block, setBlock] = useState<ComponentType<Props> | null>(null);

    useEffect(() => {
        let isHere = true;

        load(file).then(
            (Block) => isHere && setBlock(() => Block),
            // The fallback stays, and the rest of the page.
            (error: unknown) => console.error(error),
        );

        return () => {
            isHere = false;
        };
    }, [file]);

    return Block ? (
        <SentBoundary fallback={fallback}>
            <Block {...props}>{children}</Block>
        </SentBoundary>
    ) : (
        fallback
    );
}

/** React logs the error to the console. */
class SentBoundary extends Component<
    { fallback: ReactNode; children: ReactNode },
    { failed: boolean }
> {
    state = { failed: false };

    static getDerivedStateFromError() {
        return { failed: true };
    }

    render() {
        return this.state.failed ? this.props.fallback : this.props.children;
    }
}
