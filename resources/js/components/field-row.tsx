import type { ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';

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
    hint,
    error,
    required = false,
    children,
}: {
    id: string;
    label: ReactNode;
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
            <Label htmlFor={id}>
                {label}
                {required && (
                    <span aria-hidden="true" className="text-danger">
                        {' '}
                        *
                    </span>
                )}
            </Label>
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
            <InputError id={`${id}-error`} message={error} />
        </div>
    );
}
