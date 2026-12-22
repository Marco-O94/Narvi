import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/** What every screen of the panel is in: its width, its padding and the space between its regions. */
export function Page({
    wide = false,
    children,
}: {
    /** For an editor, which takes the whole width. */
    wide?: boolean;
    children: ReactNode;
}) {
    return (
        <div
            className={cn(
                'mx-auto w-full space-y-8 px-4 pt-6 pb-16 md:px-8',
                !wide && 'max-w-7xl',
            )}
        >
            {children}
        </div>
    );
}

export function PageHeader({
    title,
    description,
    status,
    actions,
    sticky = false,
}: {
    title: string;
    description?: ReactNode;
    /** Beside the title, such as a StatusBadge. */
    status?: ReactNode;
    actions?: ReactNode;
    /** Stays under the top bar. For a screen with a form longer than the window. */
    sticky?: boolean;
}) {
    return (
        <div
            data-bar={sticky ? 'page' : undefined}
            className={cn(
                'flex gap-x-3 gap-y-4 sm:gap-x-6',
                sticky
                    ? 'sticky top-14 z-10 -mx-4 -mt-6 flex-wrap items-center justify-between border-b bg-background px-4 py-3 md:-mx-8 md:px-8'
                    : 'flex-col sm:flex-row sm:items-start sm:justify-between',
            )}
        >
            <div
                className={cn(
                    'min-w-0',
                    sticky && 'flex-1 basis-32 sm:basis-40',
                )}
            >
                <div className="flex min-w-0 items-center gap-3">
                    <h1
                        className={cn(
                            'min-w-0 text-2xl/8 font-semibold tracking-tight',
                            sticky ? 'truncate' : 'wrap-anywhere',
                        )}
                    >
                        {title}
                    </h1>
                    {status}
                </div>
                {description && (
                    <p
                        className={cn(
                            'max-w-prose text-sm/6 text-muted-foreground',
                            // On a phone the space is for what is edited.
                            sticky && 'truncate max-sm:hidden',
                        )}
                    >
                        {description}
                    </p>
                )}
            </div>
            {actions && (
                <div className="flex shrink-0 flex-wrap items-center gap-2 sm:justify-end">
                    {actions}
                </div>
            )}
        </div>
    );
}
