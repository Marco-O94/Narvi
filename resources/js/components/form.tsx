import { Form as InertiaForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import type { ComponentProps, ReactNode } from 'react';
import { stillTrue } from '@/hooks/use-form';

type FormProps = ComponentProps<typeof InertiaForm<Record<string, any>>>;
type Slot = Parameters<
    Extract<FormProps['children'], (...args: never[]) => unknown>
>[0];

/** What the fields hold. A file has no JSON of its own. */
const written = ({ getData }: Slot) =>
    JSON.stringify(getData(), (_, value) =>
        value instanceof File
            ? [value.name, value.size, value.lastModified]
            : value,
    );

/** The Form of Inertia, whose errors go away when their fields change. Every form of the panel with its values in the page uses it. */
export function Form({ children, onChange, ...props }: FormProps) {
    const [changes, setChanges] = useState(0);

    return (
        <InertiaForm
            {...props}
            onChange={(event) => {
                onChange?.(event);
                setChanges((count) => count + 1);
            }}
        >
            {typeof children === 'function'
                ? (form: Slot) => (
                      <Fields form={form} changes={changes}>
                          {children}
                      </Fields>
                  )
                : children}
        </InertiaForm>
    );
}

function Fields({
    form,
    children,
}: {
    form: Slot;
    /** How many there were. It is not read: it is what renders this again. */
    changes: number;
    children: (form: Slot) => ReactNode;
}) {
    const [seen, setSeen] = useState({
        errors: form.errors,
        refused: '{}',
        now: '{}',
    });

    // After every render, and not only at a change: a choice that the screen keeps reaches its hidden field without an event.
    useEffect(() => {
        if (Object.keys(form.errors).length === 0) {
            return;
        }

        const now = written(form);

        if (seen.errors !== form.errors) {
            setSeen({ errors: form.errors, refused: now, now });
        } else if (seen.now !== now) {
            setSeen({ ...seen, now });
        }
    });

    return children({
        ...form,
        errors:
            seen.errors === form.errors
                ? stillTrue(
                      form.errors,
                      JSON.parse(seen.refused),
                      JSON.parse(seen.now),
                  )
                : form.errors,
    });
}
