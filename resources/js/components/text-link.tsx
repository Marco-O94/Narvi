import { Link } from '@inertiajs/react';
import type { ComponentProps } from 'react';
import { cn } from '@/lib/utils';

/** For a link or a button inside a sentence that is not this component. */
export const textLink =
    'rounded-sm underline underline-offset-4 outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50';

type Props = ComponentProps<typeof Link>;

export default function TextLink({
    className = '',
    children,
    ...props
}: Props) {
    return (
        <Link
            className={cn(
                'text-foreground underline decoration-muted-foreground/60 underline-offset-4 transition-colors hover:decoration-current',
                className,
            )}
            {...props}
        >
            {children}
        </Link>
    );
}
