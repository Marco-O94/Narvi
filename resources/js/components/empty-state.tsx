import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';

/** What a list shows when it has nothing, and what to do about it. */
export function EmptyState({
    icon: Icon,
    title,
    action,
    children,
}: {
    icon: LucideIcon;
    title: string;
    action?: ReactNode;
    children?: ReactNode;
}) {
    return (
        <div className="flex flex-col items-center gap-4 rounded-lg border border-dashed px-6 py-12 text-center text-sm/6">
            <span className="flex size-12 items-center justify-center rounded-full bg-muted text-muted-foreground">
                <Icon aria-hidden="true" className="size-6" />
            </span>
            <div className="max-w-prose space-y-1">
                <p className="font-medium">{title}</p>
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
