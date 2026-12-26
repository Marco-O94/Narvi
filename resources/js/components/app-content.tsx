import * as React from 'react';
import { SidebarInset } from '@/components/ui/sidebar';
import type { AppVariant } from '@/types';

type Props = React.ComponentProps<'main'> & {
    variant?: AppVariant;
};

export function AppContent({ variant = 'sidebar', children, ...props }: Props) {
    if (variant === 'sidebar') {
        // AnimatedList moves the focus here when the last item of a list is gone.
        return (
            <SidebarInset tabIndex={-1} {...props}>
                {children}
            </SidebarInset>
        );
    }

    return (
        <main
            className="flex h-full w-full flex-1 flex-col gap-4 rounded-xl"
            {...props}
        >
            {children}
        </main>
    );
}
