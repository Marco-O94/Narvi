import { ChevronRight } from 'lucide-react';
import type { ReactNode } from 'react';
import { AnimatedItem, AnimatedList } from '@/components/motion';

/** A list of things to open or act on. Its children are DataRow. */
export function DataList({
    ordered,
    children,
}: {
    ordered?: boolean;
    children: ReactNode;
}) {
    return (
        <AnimatedList
            ordered={ordered}
            className="divide-y overflow-hidden rounded-lg border bg-card text-card-foreground"
        >
            {children}
        </AnimatedList>
    );
}

/** When the title is a link or a button, all of the row is that link, and an arrow at its end says so. */
export function DataRow({
    leading,
    title,
    meta,
    actions,
}: {
    /** An icon or an image. */
    leading?: ReactNode;
    title: ReactNode;
    meta?: ReactNode;
    /** On a phone there is room for one, and the rest goes in a RowMenu. */
    actions?: ReactNode;
}) {
    return (
        <AnimatedItem className="group/row relative flex min-h-16 items-center gap-3 px-4 py-3 transition-colors has-[>div>[data-title]>:is(a,button)]:hover:bg-accent/50">
            {leading}
            <div className="min-w-0 flex-1">
                <p
                    data-title=""
                    className="truncate text-sm/5 font-medium [&>:is(a,button)]:outline-none [&>:is(a,button)]:after:absolute [&>:is(a,button)]:after:inset-0 [&>:is(a,button)]:after:ring-ring/50 [&>:is(a,button)]:after:ring-inset [&>:is(a,button)]:focus-visible:after:ring-[3px]"
                >
                    {title}
                </p>
                {meta && (
                    <p className="text-sm/6 text-muted-foreground max-sm:line-clamp-2 sm:truncate">
                        {meta}
                    </p>
                )}
            </div>
            {actions && (
                <div className="relative flex shrink-0 items-center gap-2">
                    {actions}
                </div>
            )}
            <ChevronRight
                aria-hidden="true"
                className="hidden size-4 shrink-0 text-muted-foreground group-has-[[data-title]>:is(a,button)]/row:block"
            />
        </AnimatedItem>
    );
}
