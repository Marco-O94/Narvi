import { Monitor, Smartphone, Tablet } from 'lucide-react';
import { useState } from 'react';
import type { BlockNode } from '@/blocks/render';
import { BlockStage } from '@/components/blocks/block-stage';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { useIsMobile } from '@/hooks/use-mobile';
import { msg, t } from '@/lib/t';
import { cn } from '@/lib/utils';

export const devices = [
    { name: msg('Desktop'), width: 1280, icon: Monitor },
    { name: msg('Tablet'), width: 768, icon: Tablet },
    { name: msg('Phone'), width: 390, icon: Smartphone },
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
            aria-label={t('Width of the preview')}
            value={String(width)}
            // Pressing the current one again gives nothing.
            onValueChange={(value) => value && onChange(Number(value))}
        >
            {devices.map(({ name, width, icon: Icon }) => (
                <ToggleGroupItem
                    key={name}
                    value={String(width)}
                    aria-label={t(name)}
                    title={t(name)}
                >
                    <Icon />
                </ToggleGroupItem>
            ))}
        </ToggleGroup>
    );
}

/** Blocks as the public site shows them, in a frame that scrolls. */
export function PreviewFrame({
    tree,
    width = 1280,
    className,
}: {
    tree: BlockNode[] | null;
    width?: number;
    className?: string;
}) {
    return (
        <div
            // It scrolls, and not every preview holds something that takes the focus.
            tabIndex={0}
            role="group"
            aria-label={t('Preview')}
            className={cn(
                'overflow-auto rounded-lg border bg-muted p-4 outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50',
                className,
            )}
        >
            {tree?.length ? (
                <BlockStage tree={tree} width={width} />
            ) : (
                <p className="p-2 text-sm/6 text-muted-foreground">
                    {t('Nothing to show yet.')}
                </p>
            )}
        </div>
    );
}
