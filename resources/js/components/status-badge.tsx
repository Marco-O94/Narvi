import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

const tones = {
    positive: 'bg-success-soft text-success',
    neutral: 'bg-muted text-muted-foreground',
    warning: 'bg-warning-soft text-warning',
    danger: 'bg-danger-soft text-danger',
};

/** The state of something. A fact that is not a state goes in a Badge. */
export function StatusBadge({
    tone,
    children,
}: {
    tone: keyof typeof tones;
    children: ReactNode;
}) {
    return (
        <span
            className={cn(
                'inline-flex h-6 shrink-0 items-center gap-1.5 rounded-full px-2 text-xs font-medium whitespace-nowrap',
                tones[tone],
            )}
        >
            <span
                aria-hidden="true"
                className="size-1.5 rounded-full bg-current"
            />
            {children}
        </span>
    );
}
