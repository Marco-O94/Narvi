import { useId } from 'react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/** A part of a screen on its own surface, with its title and its actions. */
export function SectionCard({
    id,
    title,
    description,
    action,
    footer,
    tone = 'default',
    flush = false,
    children,
}: {
    id?: string;
    title: string;
    description?: ReactNode;
    /** At the right of the title. */
    action?: ReactNode;
    /** The buttons of a form. */
    footer?: ReactNode;
    tone?: 'default' | 'danger';
    /** The body goes to the edges: for a DataList or a table. */
    flush?: boolean;
    children?: ReactNode;
}) {
    const headingId = useId();

    return (
        <section
            id={id}
            aria-labelledby={headingId}
            className={cn(
                'overflow-hidden rounded-lg border bg-card text-card-foreground shadow-card',
                tone === 'danger' && 'border-danger/40',
            )}
        >
            <div className="flex flex-wrap items-start justify-between gap-x-6 gap-y-3 p-5 md:p-6">
                <div className="min-w-0 flex-1 basis-60 space-y-1">
                    <h2
                        id={headingId}
                        className={cn(
                            'text-base/6 font-semibold',
                            tone === 'danger' && 'text-danger',
                        )}
                    >
                        {title}
                    </h2>
                    {description && (
                        <p className="max-w-prose text-sm/6 text-muted-foreground">
                            {description}
                        </p>
                    )}
                </div>
                {action}
            </div>
            {children && (
                <div
                    className={
                        flush
                            ? // The card is already the box of the list.
                              'border-t [&>:is(ul,ol)]:rounded-none [&>:is(ul,ol)]:border-0 [&>:is(ul,ol)>li]:px-5 md:[&>:is(ul,ol)>li]:px-6'
                            : 'p-5 pt-0 md:p-6 md:pt-0'
                    }
                >
                    {children}
                </div>
            )}
            {footer && (
                <div className="flex flex-wrap items-center justify-end gap-2 border-t bg-muted/40 px-5 py-3 md:px-6">
                    {footer}
                </div>
            )}
        </section>
    );
}
