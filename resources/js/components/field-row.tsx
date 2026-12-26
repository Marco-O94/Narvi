import type { ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';
import { askFor } from '@/lib/error-words';

/** What the control of a field takes, so that its label, its hint and its error belong to it. */
export type FieldControl = {
    id: string;
    required: boolean;
    'aria-invalid': true | undefined;
    'aria-describedby': string | undefined;
};

/** A field of a form: label, control, hint, error. */
export function FieldRow({
    id,
    label,
    beside,
    hint,
    error,
    required = false,
    children,
}: {
    id: string;
    label: ReactNode;
    /** At the right of the label, such as who wrote the text. */
    beside?: ReactNode;
    hint?: ReactNode;
    error?: string;
    required?: boolean;
    children: (control: FieldControl) => ReactNode;
}) {
    const described = [hint && `${id}-hint`, error && `${id}-error`]
        .filter(Boolean)
        .join(' ');

    return (
        <div className="grid min-w-0 gap-2">
            <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
                <Label id={`${id}-label`} htmlFor={id}>
                    {label}
                    {required && (
                        <span aria-hidden="true" className="text-danger">
                            {' '}
                            *
                        </span>
                    )}
                </Label>
                {beside}
            </div>
            {children({
                id,
                required,
                'aria-invalid': error ? true : undefined,
                'aria-describedby': described || undefined,
            })}
            {hint && (
                <p
                    id={`${id}-hint`}
                    className="text-xs/5 text-pretty text-muted-foreground"
                >
                    {hint}
                </p>
            )}
            <InputError
                id={`${id}-error`}
                message={error}
                ask={typeof label === 'string' ? askFor(label) : undefined}
            />
        </div>
    );
}
