import type { Ref } from 'react';
import { DeviceSwitch } from '@/components/blocks/preview';
import { Button } from '@/components/ui/button';

/** All that is left of the builder while the page is previewed. */
export const PreviewBar = ({
    ref,
    width,
    onWidth,
    onLeave,
}: {
    ref: Ref<HTMLButtonElement>;
    width: number;
    onWidth: (width: number) => void;
    onLeave: () => void;
}) => (
    <section
        aria-label="Preview"
        className="fixed bottom-4 left-1/2 z-40 flex -translate-x-1/2 animate-in items-center gap-2 rounded-xl border bg-card p-1.5 whitespace-nowrap shadow-raised duration-280 fade-in-0 slide-in-from-bottom-4"
    >
        <DeviceSwitch width={width} onChange={onWidth} />
        <Button ref={ref} size="sm" onClick={onLeave}>
            Back to the editor
        </Button>
    </section>
);
