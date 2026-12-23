import { useHttp } from '@inertiajs/react';
import { Monitor, Smartphone, Tablet } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import PagePreviewController from '@/actions/App/Http/Controllers/Admin/PagePreviewController';
import type { BlockNode } from '@/blocks/render';
import { BlockStage } from '@/components/blocks/block-stage';
import { errorsByBlock } from '@/components/blocks/tree';
import type { BlockInstance } from '@/components/blocks/tree';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { useIsMobile } from '@/hooks/use-mobile';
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

    const [refusals, setRefusals] = useState(0);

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
        /** Show the errors of a refused save. */
        report: (refused: typeof checked) => {
            setChecked(refused);
            setRefusals((count) => count + 1);
        },
        refusals,
    };
}

export const devices = [
    { name: 'Desktop', width: 1280, icon: Monitor },
    { name: 'Tablet', width: 768, icon: Tablet },
    { name: 'Phone', width: 390, icon: Smartphone },
];

/** The width a preview has, and how to change it. A desktop on the screen of a phone is too small to read. */
export function usePreviewWidth() {
    const isMobile = useIsMobile();
    const [chosen, setChosen] = useState<number | null>(null);

    return [chosen ?? (isMobile ? 390 : 1280), setChosen] as const;
}

/** The width of a page to look at, in pixels. */
export function DeviceSwitch({
    width,
    onChange,
}: {
    width: number;
    onChange: (width: number) => void;
}) {
    return (
        <ToggleGroup
            type="single"
            variant="outline"
            size="sm"
            aria-label="Width of the preview"
            value={String(width)}
            // Pressing the current one again gives nothing.
            onValueChange={(value) => value && onChange(Number(value))}
        >
            {devices.map(({ name, width, icon: Icon }) => (
                <ToggleGroupItem
                    key={name}
                    value={String(width)}
                    aria-label={name}
                    title={name}
                >
                    <Icon />
                </ToggleGroupItem>
            ))}
        </ToggleGroup>
    );
}

export function Preview({
    title = 'Preview',
    tree,
    failed,
    invalid,
    selected,
    onSelect,
}: {
    title?: string;
    /** The position of the block that is open in the editor. */
    selected?: number;
    onSelect?: (index: number) => void;
} & Pick<ReturnType<typeof usePreview>, 'tree' | 'failed' | 'invalid'>) {
    const [width, setWidth] = usePreviewWidth();
    const status = failed
        ? 'The preview could not be updated. Check your connection and that you are still signed in.'
        : invalid
          ? 'The preview shows the last valid version. Fix the marked blocks to update it.'
          : '';

    return (
        <section
            aria-label={title}
            // At most the rest of the window, under the top bar and the header of the editor.
            className="flex max-h-[max(24rem,calc(100svh-var(--above-preview,11.5rem)))] min-w-0 flex-col gap-3"
        >
            <div className="flex items-center justify-between gap-3">
                <h2 className="text-base/6 font-semibold">{title}</h2>
                <DeviceSwitch width={width} onChange={setWidth} />
            </div>
            <p
                role="status"
                className="text-sm/6 text-muted-foreground empty:sr-only"
            >
                {status}
            </p>
            <PreviewFrame
                tree={tree}
                width={width}
                selected={selected}
                onSelect={onSelect}
                className="min-h-0"
            />
        </section>
    );
}

/** Blocks as the public site shows them, in a frame that scrolls. */
export function PreviewFrame({
    tree,
    width = 1280,
    selected,
    onSelect,
    className,
}: {
    tree: BlockNode[] | null;
    width?: number;
    selected?: number;
    onSelect?: (index: number) => void;
    className?: string;
}) {
    const frame = useRef<HTMLDivElement>(null);
    const shown = useRef<number>(undefined);

    // Once for each selection, not after every change. A block that was just added is drawn later, with the new tree.
    useEffect(() => {
        if (selected === undefined || selected === shown.current) {
            shown.current = selected;

            return;
        }

        const block = frame.current?.querySelector(
            `[data-block="${selected}"]`,
        );

        if (frame.current && block) {
            const view = frame.current.getBoundingClientRect();
            const { top } = block.getBoundingClientRect();
            shown.current = selected;

            if (top < view.top || top > view.bottom - 80) {
                frame.current.scrollTop += top - view.top - 16;
            }
        }
    }, [selected, tree]);

    return (
        <div
            ref={frame}
            // It scrolls, and not every preview holds something that takes the focus.
            tabIndex={0}
            role="group"
            aria-label="Preview"
            className={cn(
                'overflow-auto rounded-lg border bg-muted p-4 outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50',
                className,
            )}
        >
            {tree?.length ? (
                <BlockStage
                    tree={tree}
                    width={width}
                    selected={selected}
                    onSelect={onSelect}
                />
            ) : (
                <p className="p-2 text-sm/6 text-muted-foreground">
                    Nothing to show yet.
                </p>
            )}
        </div>
    );
}
