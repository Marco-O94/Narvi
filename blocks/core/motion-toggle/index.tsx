import { Pause, Play } from 'lucide-react';
import { useMovement } from '@/blocks/movement';
import { blockButtonVariants } from '@/components/ui/block-button';
import { BlockText } from '@/lib/block-text';

type Props = { pauseLabel?: string; playLabel?: string };

export default function MotionToggle({
    pauseLabel = 'Pause animations',
    playLabel = 'Play animations',
}: Props) {
    const { isPaused, toggle } = useMovement();
    const Icon = isPaused ? Play : Pause;

    return (
        <button
            type="button"
            aria-pressed={isPaused}
            onClick={() => toggle()}
            className={`cursor-pointer gap-2 ${blockButtonVariants({ variant: 'outline' })}`}
        >
            <Icon aria-hidden="true" className="size-4 shrink-0" />
            <span className="min-w-0 wrap-break-word">
                {isPaused ? (
                    <BlockText at="playLabel" value={playLabel} />
                ) : (
                    <BlockText at="pauseLabel" value={pauseLabel} />
                )}
            </span>
        </button>
    );
}
