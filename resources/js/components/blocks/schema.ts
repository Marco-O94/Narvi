/** The subset of JSON Schema a block describes its props in: schemas/props.json. */
export type PropSchema = {
    type: string | string[];
    title?: string;
    description?: string;
    default?: unknown;
    const?: unknown;
    enum?: unknown[];
    minimum?: number;
    maximum?: number;
    multipleOf?: number;
    maxLength?: number;
    pattern?: string;
    format?: string;
    items?: PropSchema;
    maxItems?: number;
    properties?: Record<string, PropSchema>;
    required?: string[];
};

export type Props = Record<string, unknown>;

// shortcut: a prop that accepts several types is edited as the first one, add a type picker when a block needs it
export const schemaType = (schema: PropSchema) =>
    [schema.type].flat().find((type) => type !== 'null');

/** What a required value starts from. Undefined when only the author can choose. */
export function initialValue(schema: PropSchema): unknown {
    const fixed = schema.default ?? schema.const;

    if (fixed !== undefined || schema.enum) {
        return fixed;
    }

    switch (schemaType(schema)) {
        case 'string':
            return '';
        case 'boolean':
            return false;
        case 'array':
            return [];
        case 'object':
            return Object.fromEntries(
                (schema.required ?? [])
                    .map((name) => [
                        name,
                        initialValue(schema.properties![name]),
                    ])
                    .filter(([, value]) => value !== undefined),
            );
        default:
            return undefined;
    }
}

/** Whether an optional value says nothing, so it is left out of the data. */
export function isBlank(schema: PropSchema, value: unknown): boolean {
    // A select has its own option for leaving the value out.
    if (schema.enum || schema.const !== undefined) {
        return value === undefined;
    }

    if (typeof value === 'boolean') {
        return value === (schema.default ?? false);
    }

    if (Array.isArray(value)) {
        // With a default, an empty list says that nothing of it is wanted.
        return value.length === 0 && schema.default === undefined;
    }

    return value === undefined || value === '';
}

/** The first text an author typed, to tell apart two blocks, or two items of a list, of the same kind. */
export const firstText = (
    schema: PropSchema,
    value: Props,
): string | undefined =>
    Object.entries(schema.properties ?? {})
        .filter(([, property]) => !property.enum)
        .map(([name]) => value[name])
        .find((text) => typeof text === 'string' && text !== '') as
        | string
        | undefined;
