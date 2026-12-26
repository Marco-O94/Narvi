import type { FormDataType } from '@inertiajs/core';
import { useForm as useInertiaForm } from '@inertiajs/react';
import { useState } from 'react';

type Errors = Record<string, string>;

/** What is at a path such as "words.it.title" or "theme/band/light", or what holds it when the values have another shape. */
function valueAt(values: unknown, path: string) {
    const keys = path.split(/[./]/);
    let value = values;
    let depth = 0;

    while (
        depth < keys.length &&
        typeof value === 'object' &&
        value !== null &&
        Object.hasOwn(value, keys[depth])
    ) {
        value = (value as Record<string, unknown>)[keys[depth++]];
    }

    return JSON.stringify([depth, value]);
}

/** A password is written twice, and that the two are not the same is an error of the first. */
const writtenAgain = (values: unknown, path: string) =>
    (values as Record<string, unknown>)[`${path}_confirmation`];

/**
 * The errors whose field still holds what the server refused: the others say nothing about what is on screen. One that is of no
 * field goes away with any change. Only the one about the revision stays: a change does not help.
 */
export const stillTrue = (errors: Errors, refused: unknown, now: unknown) =>
    Object.fromEntries(
        Object.entries(errors).filter(
            ([path]) =>
                path === 'revision' ||
                (valueAt(refused, path) === valueAt(now, path) &&
                    writtenAgain(refused, path) === writtenAgain(now, path)),
        ),
    );

/** For a form whose values are not in useForm. "errors" must be the same object until the server refuses again. */
export function useFreshErrors(errors: Errors, values: unknown): Errors {
    const [refused, setRefused] = useState({ errors, values });

    if (Object.keys(errors).length === 0) {
        return errors;
    }

    if (refused.errors !== errors) {
        setRefused({ errors, values });

        return errors;
    }

    return stillTrue(errors, refused.values, values);
}

/** The useForm of Inertia, whose errors go away when their fields change. Every form of the panel with its values in a state uses it. */
export function useForm<Data extends FormDataType<Data>>(
    data: Data | (() => Data),
) {
    const form = useInertiaForm<Data>(data);
    const errors = useFreshErrors(form.errors as Errors, form.data);

    return { ...form, errors: errors as typeof form.errors };
}
