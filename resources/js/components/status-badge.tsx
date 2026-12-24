import {
    Circle,
    CircleCheck,
    CircleDashed,
    CircleHelp,
    Hourglass,
    OctagonAlert,
    TriangleAlert,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

const neutral = 'bg-muted text-muted-foreground';
const warning = 'bg-warning-soft text-warning';

const states = {
    /** Published, on, connected, paid: nothing to do. */
    done: [CircleCheck, null],
    /** Not there for visitors yet. */
    draft: [CircleDashed, neutral],
    /** Off, out, over. */
    off: [Circle, neutral],
    /** Only a person knows the answer. */
    question: [CircleHelp, neutral],
    /** It waits for a person. */
    waits: [Hourglass, warning],
    /** It works, and can be better. */
    improve: [TriangleAlert, warning],
    /** It does not work, or is gone. */
    error: [OctagonAlert, 'bg-danger-soft text-danger'],
} satisfies Record<string, [LucideIcon, string | null]>;

export type State = keyof typeof states;

/** The state of something: a shape and a word. The normal one stays quiet. A fact that is not a state goes in a Badge. */
export function StatusBadge({
    state,
    quiet = false,
    children,
}: {
    state: State;
    /** As the normal one, for a state that is no exception where it is shown. */
    quiet?: boolean;
    /** The word, such as "Published". */
    children: ReactNode;
}) {
    const [Icon, tone] = states[state];
    const isQuiet = quiet || tone === null;

    return (
        <span
            className={cn(
                'inline-flex shrink-0 items-center gap-1.5 align-middle whitespace-nowrap',
                isQuiet
                    ? 'text-sm text-muted-foreground'
                    : `h-6 rounded-full px-2 text-xs font-medium ${tone}`,
            )}
        >
            <Icon
                aria-hidden="true"
                className={cn(
                    'size-3.5 shrink-0',
                    tone === null && 'text-success',
                    quiet && state === 'waits' && 'text-warning',
                )}
            />
            {children}
        </span>
    );
}
