import type { ReactNode } from 'react';
import { FieldRow } from '@/components/field-row';
import InputError from '@/components/input-error';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { language, t } from '@/lib/t';

export type Named = { id: number; name: string };

/** A day has no time zone: the one of the browser could show the day before. */
export const written = (day: string) =>
    new Date(day).toLocaleDateString(language(), {
        dateStyle: 'medium',
        timeZone: 'UTC',
    });

/** One of the authors, or nobody. */
export function PersonField({
    id,
    label,
    empty,
    hint,
    error,
    authors,
    value,
    onChange,
}: {
    id: string;
    label: string;
    /** What nobody is called. */
    empty: string;
    hint?: ReactNode;
    error?: string;
    authors: Named[];
    value: number | null;
    onChange: (id: number | null) => void;
}) {
    return (
        <FieldRow id={id} label={label} hint={hint} error={error}>
            {(control) => (
                <Select
                    value={String(value ?? 'none')}
                    onValueChange={(id) =>
                        onChange(id === 'none' ? null : Number(id))
                    }
                >
                    <SelectTrigger {...control} className="w-full">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="none">{empty}</SelectItem>
                        {authors.map(({ id, name }) => (
                            <SelectItem key={id} value={String(id)}>
                                {name}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            )}
        </FieldRow>
    );
}

export function CategoriesField({
    categories,
    chosen,
    errors,
    onChange,
    children,
}: {
    categories: Named[];
    chosen: number[];
    errors: Record<string, string>;
    onChange: (ids: number[]) => void;
    /** Under the list. */
    children?: ReactNode;
}) {
    return (
        <fieldset id="categories" tabIndex={-1} className="space-y-2">
            <legend className="text-sm/5 font-medium">{t('Categories')}</legend>
            {categories.map(({ id, name }) => (
                <Label
                    key={id}
                    className="flex min-h-6 items-center gap-2 font-normal wrap-anywhere"
                >
                    <Checkbox
                        checked={chosen.includes(id)}
                        onCheckedChange={(on) =>
                            // In the order of the list, so that a change and its opposite leave nothing to save.
                            onChange(
                                categories
                                    .map(({ id }) => id)
                                    .filter((other) =>
                                        other === id
                                            ? on === true
                                            : chosen.includes(other),
                                    ),
                            )
                        }
                    />
                    {name}
                </Label>
            ))}
            {children}
            <InputError
                message={
                    Object.entries(errors).find(([key]) =>
                        key.startsWith('categories'),
                    )?.[1]
                }
            />
        </fieldset>
    );
}
