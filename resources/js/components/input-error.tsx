import type { HTMLAttributes } from 'react';
import { cn } from '@/lib/utils';

export default function InputError({
    message,
    className = '',
    ...props
}: HTMLAttributes<HTMLParagraphElement> & { message?: string }) {
    return message ? (
        <p
            // One with an id is the description of its field. The others are read out when they appear.
            role={props.id ? undefined : 'alert'}
            {...props}
            className={cn('text-sm text-danger', className)}
        >
            {message}
        </p>
    ) : null;
}
