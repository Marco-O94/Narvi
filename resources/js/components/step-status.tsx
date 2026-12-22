import { Circle, CircleCheck } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Appear } from '@/components/motion';

/** What the dashboard last showed for each step, until the browser loads the panel again. */
const shown = new Map<string, boolean>();

/** Whether a step of a checklist is done. The mark appears when that happened since the checklist was last on screen. */
export function StepStatus({ step, done }: { step: string; done: boolean }) {
    const [before] = useState(() => shown.get(step));

    useEffect(() => {
        shown.set(step, done);
    }, [step, done]);

    if (!done) {
        return (
            <Circle
                role="img"
                aria-label="To do"
                className="mt-0.5 size-4 shrink-0 text-muted-foreground"
            />
        );
    }

    return (
        <Appear
            {...(before !== false && { initial: false })}
            from={{ scale: 0.3 }}
            className="mt-0.5 shrink-0"
        >
            <CircleCheck role="img" aria-label="Done" className="size-4" />
        </Appear>
    );
}
