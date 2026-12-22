import { useHttp } from '@inertiajs/react';
import { Component, useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import PagePreviewController from '@/actions/App/Http/Controllers/Admin/PagePreviewController';
import { components } from '@/blocks/components';
import { RenderBlock } from '@/blocks/render';
import type { BlockNode } from '@/blocks/render';
import { errorsByBlock } from '@/components/blocks/tree';
import type { BlockInstance } from '@/components/blocks/tree';
import { cn } from '@/lib/utils';

/** Have the server check and expand the blocks shortly after each change. */
export function usePreview(blocks: BlockInstance[]) {
    const { submit, transform, cancel } = useHttp<
        Record<string, never>,
        { blocks: BlockNode[] }
    >({});
    const [tree, setTree] = useState<BlockNode[] | null>(null);
    const [failed, setFailed] = useState(false);
    // The errors point to positions, so they are kept with the blocks they are about.
    const [checked, setChecked] = useState({
        blocks,
        errors: {} as Record<string, string>,
    });

    useEffect(() => {
        const timer = setTimeout(() => {
            transform(() => ({ blocks }));
            submit(PagePreviewController(), {
                onSuccess: (response) => {
                    setTree(response.blocks);
                    setChecked({ blocks, errors: {} });
                    setFailed(false);
                },
                onError: (errors) => {
                    setChecked({ blocks, errors });
                    setFailed(false);
                },
                onHttpException: () => setFailed(true),
                onNetworkError: () => setFailed(true),
            }).catch(() => {
                // Handled above, or cancelled by a newer change.
            });
        }, 400);

        return () => {
            clearTimeout(timer);
            cancel();
        };
        // The functions of useHttp change on every render.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [blocks]);

    return {
        tree,
        failed,
        invalid: Object.keys(checked.errors).length > 0,
        pageError: checked.errors.blocks,
        errors: errorsByBlock(checked.blocks, checked.errors),
        report: setChecked,
    };
}

export function Preview({
    title = 'Preview',
    tree,
    failed,
    invalid,
}: { title?: string } & Pick<
    ReturnType<typeof usePreview>,
    'tree' | 'failed' | 'invalid'
>) {
    const status = failed
        ? 'The preview could not be updated. Check your connection and that you are still signed in.'
        : invalid
          ? 'The preview shows the last valid version. Fix the marked blocks to update it.'
          : '';

    return (
        <section aria-label={title} className="min-w-0 space-y-2">
            <div className="flex flex-wrap items-baseline gap-x-3">
                <h2 className="text-base font-medium">{title}</h2>
                <p role="status" className="text-sm text-muted-foreground">
                    {status}
                </p>
            </div>
            <PreviewFrame tree={tree} className="max-h-[calc(100svh-8rem)]" />
        </section>
    );
}

/** Blocks as the public site shows them. */
export function PreviewFrame({
    tree,
    className,
}: {
    tree: BlockNode[] | null;
    className: string;
}) {
    return (
        <div
            // It scrolls, and not every preview holds something that takes the focus.
            tabIndex={0}
            role="group"
            aria-label="Preview"
            className={cn(
                'overflow-auto rounded-lg border bg-background text-foreground outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50',
                className,
            )}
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
            {!tree?.length && (
                <p className="p-6 text-sm text-muted-foreground">
                    Nothing to show yet.
                </p>
            )}
            <PreviewBoundary tree={tree}>
                {tree?.map((node, index) => (
                    // The expanded tree carries no ids.
                    // eslint-disable-next-line react/no-array-index-key
                    <RenderBlock
                        key={index}
                        node={node}
                        components={components}
                    />
                ))}
            </PreviewBoundary>
        </div>
    );
}

type BoundaryState = { tree: BlockNode[] | null; error: string | null };

/** Keeps the page around it, and what is not saved, when a block fails to render. */
class PreviewBoundary extends Component<
    { tree: BlockNode[] | null; children: ReactNode },
    BoundaryState
> {
    state: BoundaryState = { tree: null, error: null };

    static getDerivedStateFromProps(
        { tree }: { tree: BlockNode[] | null },
        state: BoundaryState,
    ) {
        return tree === state.tree ? null : { tree, error: null };
    }

    static getDerivedStateFromError(error: unknown) {
        return { error: error instanceof Error ? error.message : 'Unknown' };
    }

    render() {
        return this.state.error === null ? (
            this.props.children
        ) : (
            <p className="p-6 text-sm text-red-600 dark:text-red-400">
                The preview failed: {this.state.error}
            </p>
        );
    }
}
