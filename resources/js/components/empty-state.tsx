import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';

/** What a list shows when it has nothing, and what to do about it. In a ListCard or a flush SectionCard it takes the place of the table, and there and in a sheet it has no box of its own. */
export function EmptyState({
    icon: Icon,
    title,
    action,
    children,
}: {
    icon: LucideIcon;
    /** What is missing, such as "No products yet". */
    title: string;
    /** One outlined Button: the default one is in the header of the screen. */
    action?: ReactNode;
    children?: ReactNode;
}) {
    return (
        <div
            data-empty=""
            className="flex flex-col items-center gap-4 rounded-lg border bg-card px-6 py-12 text-center text-sm/6 text-card-foreground in-data-[slot=sheet-content]:border-0 in-data-[slot=sheet-content]:bg-transparent"
        >
            <span className="flex size-12 items-center justify-center rounded-lg bg-muted text-muted-foreground">
                <Icon aria-hidden="true" className="size-6" />
            </span>
            <div className="max-w-[44ch] space-y-1">
                <p className="text-base/6 font-semibold wrap-anywhere">
                    {title}
                </p>
                {children && (
                    <div className="text-pretty text-muted-foreground">
                        {children}
                    </div>
                )}
            </div>
            {action}
        </div>
    );
}
