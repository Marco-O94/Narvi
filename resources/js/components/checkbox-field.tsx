import { useId } from 'react';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';

/** A checkbox with its label and what it does. */
export function CheckboxField({
    label,
    hint,
    checked,
    onChange,
}: {
    label: string;
    hint: string;
    checked: boolean;
    onChange: (checked: boolean) => void;
}) {
    const id = useId();

    return (
        <div className="flex items-start gap-3">
            <Checkbox
                id={id}
                className="mt-0.5"
                checked={checked}
                onCheckedChange={(value) => onChange(value === true)}
                aria-describedby={`${id}-hint`}
            />
            <div className="grid min-w-0 gap-1">
                <Label htmlFor={id} className="wrap-anywhere">
                    {label}
                </Label>
                <p
                    id={`${id}-hint`}
                    className="max-w-[72ch] text-xs/5 text-pretty text-muted-foreground"
                >
                    {hint}
                </p>
            </div>
        </div>
    );
}
