import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/** A row of buttons, one of which is pressed: which part of the panel is shown. */
export const Segments = ({
    label,
    isLine = false,
    children,
}: {
    label: string;
    /** Underlined, under another row of them. */
    isLine?: boolean;
    children: ReactNode;
}) => (
    <div
        role="group"
        aria-label={label}
        className={cn(
            'flex',
            isLine ? 'gap-5 border-b px-4' : 'rounded-lg bg-muted p-0.5',
        )}
    >
        {children}
    </div>
);

export const SegmentButton = ({
    active,
    isLine = false,
    onClick,
    children,
}: {
    active: boolean;
    isLine?: boolean;
    onClick: () => void;
    children: ReactNode;
}) => (
    <button
        type="button"
        aria-pressed={active}
        onClick={onClick}
        className={cn(
            'flex items-center justify-center gap-2 text-sm font-medium transition-colors outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 [&_svg]:size-4',
            isLine
                ? '-mb-px border-b-2 border-transparent py-2 text-muted-foreground hover:text-foreground aria-pressed:border-primary aria-pressed:text-foreground'
                : 'h-8 flex-1 rounded-md text-muted-foreground hover:text-foreground aria-pressed:bg-card aria-pressed:text-foreground aria-pressed:shadow-card max-md:h-10',
        )}
    >
        {children}
    </button>
);
