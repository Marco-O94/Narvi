import { Component, useEffect, useRef, useState } from 'react';
import type { CSSProperties, ReactNode } from 'react';
import { ActionScope } from '@/blocks/actions';
import { components } from '@/blocks/components';
import { RenderBlock } from '@/blocks/render';
import type { BlockNode } from '@/blocks/render';
import { useSiteTheme } from '@/components/blocks/site-theme';
import { ButtonIconContext } from '@/components/ui/button';
import { DialogThemeContext } from '@/components/ui/dialog';
import { t } from '@/lib/t';
import { cn } from '@/lib/utils';

/** Blocks as the public site shows them on a page of this width, made smaller to fit in the space there is. */
export function BlockStage({
    tree,
    width,
    crop = false,
    padded = false,
    inert,
}: {
    tree: BlockNode[];
    /** In pixels. */
    width: number;
    /** Fills the element around it, which gives the ratio, and leaves out what does not fit. */
    crop?: boolean;
    /** Space around blocks that are not a section. */
    padded?: boolean;
    /** Nothing inside takes the focus or a click. */
    inert?: boolean;
}) {
    const outer = useRef<HTMLDivElement>(null);
    const inner = useRef<HTMLDivElement>(null);
    const theme = useSiteTheme();
    const [size, setSize] = useState({ width: 0, height: 0, content: 0 });

    useEffect(() => {
        const observer = new ResizeObserver(() => {
            const { clientWidth, clientHeight } = outer.current!;
            const content = inner.current!.offsetHeight;

            setSize((size) =>
                size.width === clientWidth &&
                size.height === clientHeight &&
                size.content === content
                    ? size
                    : { width: clientWidth, height: clientHeight, content },
            );
        });
        observer.observe(outer.current!);
        observer.observe(inner.current!);

        return () => observer.disconnect();
    }, []);

    const scale = Math.min(1, size.width / width);

    return (
        <div
            ref={outer}
            inert={inert}
            className={cn(
                'relative w-full overflow-hidden',
                crop
                    ? 'h-full'
                    : // The edge of the page: a section may have the colour of what is around it.
                      'mx-auto shadow-card ring-1 ring-border',
            )}
            style={
                crop
                    ? undefined
                    : { height: size.content * scale, maxWidth: width }
            }
            // Following a link or sending a form would leave the panel and lose what is not saved.
            onClickCapture={(event) => {
                if ((event.target as Element).closest('a')) {
                    event.preventDefault();
                }
            }}
            onSubmitCapture={(event) => {
                event.preventDefault();
                event.stopPropagation();
            }}
        >
            <div
                ref={inner}
                className={cn(
                    'absolute top-0 left-0 origin-top-left font-sans',
                    crop && 'content-center bg-muted',
                    // Its scale is not known before the first measure.
                    size.width === 0 && 'invisible',
                )}
                style={
                    {
                        ...theme,
                        width,
                        minHeight: crop && scale ? size.height / scale : 0,
                        transform: `translateX(${Math.max(0, (size.width - width) / 2)}px) scale(${scale || 1})`,
                    } as CSSProperties
                }
            >
                <div
                    className={cn(
                        '@container text-foreground',
                        // Cropped, it is on a canvas, as the panel shows what is not a whole page.
                        !crop &&
                            'bg-background [background-image:var(--texture)]',
                        padded && 'p-10',
                    )}
                >
                    <StageBoundary tree={tree}>
                        <DialogThemeContext value={theme}>
                            <ButtonIconContext value={null}>
                                <ActionScope>
                                    {tree.map((node, index) => (
                                        // Few blocks of an expanded tree have an id.
                                        // eslint-disable-next-line react/no-array-index-key
                                        <div key={index}>
                                            <RenderBlock
                                                node={node}
                                                components={components}
                                            />
                                        </div>
                                    ))}
                                </ActionScope>
                            </ButtonIconContext>
                        </DialogThemeContext>
                    </StageBoundary>
                </div>
            </div>
        </div>
    );
}

type BoundaryState = { tree: BlockNode[] | null; error: string | null };

/** Keeps the page around it, and what is not saved, when a block fails to render. */
class StageBoundary extends Component<
    { tree: BlockNode[]; children: ReactNode },
    BoundaryState
> {
    state: BoundaryState = { tree: null, error: null };

    static getDerivedStateFromProps(
        { tree }: { tree: BlockNode[] },
        state: BoundaryState,
    ) {
        return tree === state.tree ? null : { tree, error: null };
    }

    static getDerivedStateFromError(error: unknown) {
        return { error: error instanceof Error ? error.message : t('Unknown') };
    }

    render() {
        return this.state.error === null ? (
            this.props.children
        ) : (
            <p className="p-6 text-sm text-danger">
                {t('The preview failed: :error', { error: this.state.error })}
            </p>
        );
    }
}
