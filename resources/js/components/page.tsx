import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/**
 * What every screen of the panel is in: the whole width of the window, its padding and the space between its regions.
 * Only a text to read is narrower: it has "max-w-[72ch]" of its own.
 */
export function Page({ children }: { children: ReactNode }) {
    return (
        <div
            // Where the keyboard goes when what it was on is gone: see Leave.
            tabIndex={-1}
            className="w-full space-y-6 px-4 pt-6 pb-16 outline-none md:px-8"
        >
            {children}
        </div>
    );
}

export function PageHeader({
    media,
    title,
    description,
    status,
    actions,
    sticky = false,
}: {
    /** 56 px, before the title: a picture of what the screen is about. On a phone such a header keeps all of its words, and only its buttons stay. */
    media?: ReactNode;
    title: string;
    /** One line that everybody needs. */
    description?: ReactNode;
    /** Beside the title, such as a StatusBadge. */
    status?: ReactNode;
    /** One default Button, the only one of the screen, at most one quiet one before it, and a RowMenu for what is rare or destroys. */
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
                media && 'max-sm:contents',
            )}
        >
            <div
                className={cn(
                    'min-w-0',
                    media && 'flex items-center gap-4',
                    sticky && 'flex-1 basis-32 sm:basis-40',
                )}
            >
                {media}
                <div className="min-w-0">
                    <div className="flex min-w-0 items-center gap-3">
                        <h1
                            className={cn(
                                'min-w-0 text-2xl/8 font-semibold tracking-tight',
                                sticky && !media && 'truncate',
                                media && 'sm:truncate',
                                (media || !sticky) && 'max-sm:wrap-anywhere',
                            )}
                        >
                            {title}
                        </h1>
                        {status}
                    </div>
                    {description && (
                        <p
                            className={cn(
                                'max-w-[72ch] text-sm/6 text-pretty text-muted-foreground',
                                // On a phone the space is for what is edited.
                                sticky &&
                                    (media
                                        ? 'sm:truncate'
                                        : 'truncate max-sm:hidden'),
                            )}
                        >
                            {description}
                        </p>
                    )}
                </div>
            </div>
            {actions && (
                <div
                    className={cn(
                        'flex shrink-0 flex-wrap items-center gap-2 sm:justify-end',
                        media &&
                            'max-sm:sticky max-sm:top-14 max-sm:z-10 max-sm:-mx-4 max-sm:mt-2 max-sm:bg-background max-sm:px-4 max-sm:py-2',
                    )}
                >
                    {actions}
                </div>
            )}
        </div>
    );
}

/** Cards side by side, as many as there is room for, each as high as what it holds. Two fit beside the column of Site in a window of 1440 px. */
export const CardGrid = ({ children }: { children: ReactNode }) => (
    <div className="grid grid-cols-[repeat(auto-fit,minmax(min(100%,26rem),1fr))] items-start gap-6">
        {children}
    </div>
);

/** A form longer than the window: its fields at the left, and at the right what follows from them, such as a state, a preview or checks. */
export function Columns({
    aside,
    wide = false,
    children,
}: {
    /** Under the fields when there is no room for both. */
    aside: ReactNode;
    /** More room at the right, for a preview. */
    wide?: boolean;
    children: ReactNode;
}) {
    return (
        <div
            className={cn(
                'grid items-start gap-6',
                wide
                    ? 'xl:grid-cols-[minmax(0,1.55fr)_minmax(0,1fr)]'
                    : 'xl:grid-cols-[minmax(0,1fr)_20rem]',
            )}
        >
            <div className="min-w-0 space-y-6">{children}</div>
            {/* As high as the form: what is in it can be "xl:sticky xl:top-36", under the bar of the screen. */}
            <aside className="min-w-0 space-y-6 xl:self-stretch">{aside}</aside>
        </div>
    );
}
