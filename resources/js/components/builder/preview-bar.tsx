import type { Ref } from 'react';
import { DeviceSegments } from '@/components/builder/segments';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/t';

/** All that is left of the builder while the page is previewed. */
export const PreviewBar = ({
    ref,
    isOn,
    width,
    onWidth,
    onLeave,
}: {
    ref: Ref<HTMLButtonElement>;
    isOn: boolean;
    width: number;
    onWidth: (width: number) => void;
    onLeave: () => void;
}) => (
    // Visible at once when it comes, or it could not take the focus.
    <section
        aria-label={t('Preview')}
        inert={!isOn}
        className="invisible fixed bottom-4 left-1/2 z-40 flex -translate-x-1/2 items-center gap-2 rounded-lg border bg-card p-1.5 whitespace-nowrap opacity-0 shadow-floating transition-[opacity,visibility] duration-180 ease-[ease] not-inert:visible not-inert:opacity-100 not-inert:transition-opacity not-inert:duration-280"
    >
        <DeviceSegments width={width} onWidth={onWidth} />
        <Button ref={ref} size="sm" onClick={onLeave}>
            {t('Back to the editor')}
        </Button>
    </section>
);
