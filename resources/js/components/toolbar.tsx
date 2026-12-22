import type { ReactNode } from 'react';

/** The search and the filters of a list. */
export function Toolbar({
    children,
    end,
}: {
    children?: ReactNode;
    /** At the right, such as a total or a button. */
    end?: ReactNode;
}) {
    return (
        <div className="flex flex-wrap items-center gap-3">
            {children}
            {end && (
                <div className="ml-auto flex items-center gap-3 text-sm text-muted-foreground">
                    {end}
                </div>
            )}
        </div>
    );
}
