import { ArrowRight } from 'lucide-react';
import { useId } from 'react';
import type { ReactNode, RefObject } from 'react';

/** After one of several answers, whose buttons are gone: the keyboard goes on from what still waits. */
export const keepFocus = (band: RefObject<HTMLElement | null>) => {
    // Once the answer is on the screen.
    setTimeout(() => {
        if (document.activeElement === document.body) {
            band.current?.focus({ preventScroll: true });
        }
    }, 50);
};

/** What something is now and what it would be. */
export function Change({ from, to }: { from: ReactNode; to: ReactNode }) {
    return (
        <p className="flex flex-wrap items-baseline gap-x-2 text-sm/6 tabular-nums">
            <span className="text-muted-foreground">
                <span className="sr-only">Now: </span>
                {from}
            </span>
            <ArrowRight
                aria-hidden="true"
                className="size-4 shrink-0 self-center text-muted-foreground"
            />
            <strong className="text-lg/6 font-semibold wrap-anywhere">
                <span className="sr-only">It would be: </span>
                {to}
            </strong>
        </p>
    );
}

/** An agent proposes, a person decides. Nothing else in the panel is navy. Above the list or the form that it is about, only while it waits. */
export function ProposalBand({
    title,
    media,
    change,
    actions,
    list,
    children,
}: {
    /** Who asks for what, such as "An AI agent asks for a new price: Sand". */
    title: string;
    /** A picture or an icon, 48 px. */
    media?: ReactNode;
    /** A Change, or a list of them. */
    change?: ReactNode;
    /** Refuse as an "outline" Button, then Confirm as a "secondary" one. Without them for who cannot decide. */
    actions?: ReactNode;
    /** Under all of it, when several wait: one row for each. */
    list?: ReactNode;
    /** That nothing changes until then. */
    children: ReactNode;
}) {
    const id = useId();

    return (
        <section
            aria-labelledby={id}
            className="flex flex-wrap items-center gap-x-6 gap-y-4 rounded-lg band px-6 py-4 [&_[data-slot=button].border:not(:hover)]:bg-transparent"
        >
            {media}
            <div className="min-w-0 flex-1 basis-80 max-sm:basis-full">
                <h2 id={id} className="text-base/6 font-semibold wrap-anywhere">
                    {title}
                </h2>
                <div className="text-sm/6 text-pretty text-muted-foreground">
                    {children}
                </div>
            </div>
            {change}
            {actions && <div className="flex flex-wrap gap-2">{actions}</div>}
            {list && <div className="min-w-0 basis-full">{list}</div>}
        </section>
    );
}
