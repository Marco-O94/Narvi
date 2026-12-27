import { Pause, Play } from 'lucide-react';
import { useMovement } from '@/blocks/movement';
import { blockButtonVariants } from '@/components/ui/block-button';
import { BlockText } from '@/lib/block-text';
import { own } from '@/lib/own';

// The words stay the name of the button for screen readers.
const looks = {
    text: {
        button: `gap-2 ${blockButtonVariants({ variant: 'outline' })}`,
        words: 'min-w-0 wrap-break-word',
    },
    icon: {
        button: 'flex size-12 shrink-0 items-center justify-center rounded-full border border-current transition-colors hover:bg-current/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-current',
        words: 'sr-only',
    },
};

type Props = {
    look?: keyof typeof looks;
    pauseLabel?: string;
    playLabel?: string;
};

export default function MotionToggle({
    look = 'text',
    pauseLabel = 'Pause animations',
    playLabel = 'Play animations',
}: Props) {
    const { isPaused, toggle } = useMovement();
    const Icon = isPaused ? Play : Pause;
    const { button, words } = own(looks, look) ?? looks.text;

    return (
        <button
            type="button"
            onClick={() => toggle()}
            className={`cursor-pointer ${button}`}
        >
            <Icon aria-hidden="true" className="size-4 shrink-0" />
            <span className={words}>
                {isPaused ? (
                    <BlockText at="playLabel" value={playLabel} />
                ) : (
                    <BlockText at="pauseLabel" value={pauseLabel} />
                )}
            </span>
        </button>
    );
}
