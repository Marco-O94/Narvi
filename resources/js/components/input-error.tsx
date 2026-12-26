import type { HTMLAttributes } from 'react';
import { inWords } from '@/lib/error-words';
import { cn } from '@/lib/utils';

export default function InputError({
    message,
    ask,
    className = '',
    children,
    ...props
}: HTMLAttributes<HTMLParagraphElement> & {
    message?: string;
    /** What to do when the field is empty, such as "Write a title." */
    ask?: string;
}) {
    return message ? (
        <p
            // One with an id is the description of its field. The others are read out when they appear.
            role={props.id ? undefined : 'alert'}
            {...props}
            className={cn('text-sm text-danger', className)}
        >
            {inWords(message, ask)}
            {children}
        </p>
    ) : null;
}
