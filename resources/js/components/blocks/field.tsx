import { Plus, X } from 'lucide-react';
import { useId, useRef } from 'react';
import type { ReactNode } from 'react';
import { flushSync } from 'react-dom';
import { ImageInput } from '@/components/blocks/image-input';
import { initialValue, isBlank, schemaType } from '@/components/blocks/schema';
import type { Props, PropSchema } from '@/components/blocks/schema';
import type { BlockErrors } from '@/components/blocks/tree';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';

const inputTypes: Record<string, string> = {
    date: 'date',
    email: 'email',
    uri: 'url',
};

const text = (value: unknown) =>
    typeof value === 'string' ? value : JSON.stringify(value);

/** "newTab" becomes "New tab". */
const humanise = (name: string) => {
    const words = name.replace(/[A-Z]/g, ' $&').toLowerCase();

    return words[0].toUpperCase() + words.slice(1);
};

/** The fields of an object: the props of a block, or a nested object. */
export function ObjectFields({
    schema,
    value,
    path,
    errors,
    onChange,
}: {
    schema: PropSchema;
    value: Props;
    path: string;
    errors: BlockErrors;
    onChange: (value: Props) => void;
}) {
    return Object.entries(schema.properties ?? {}).map(([name, property]) => {
        const required = schema.required?.includes(name) ?? false;
        const missing = required && value[name] === undefined && errors[path];

        return (
            <Field
                key={name}
                label={property.title ?? humanise(name)}
                schema={property}
                value={value[name]}
                required={required}
                path={`${path}/${name}`}
                // The server reports a missing prop on the object that lacks it.
                errors={
                    missing
                        ? {
                              ...errors,
                              [`${path}/${name}`]: 'This field is required.',
                          }
                        : errors
                }
                onChange={(next, alt) => {
                    const { [name]: _, ...others } = value;

                    if (
                        alt &&
                        !value.alt &&
                        schema.properties?.alt &&
                        schemaType(schema.properties.alt) === 'string'
                    ) {
                        others.alt = alt;
                    }

                    onChange(
                        next === undefined ||
                            (!required && isBlank(property, next))
                            ? others
                            : { ...value, ...others, [name]: next },
                    );
                }}
            />
        );
    });
}

type FieldProps = {
    label: string;
    schema: PropSchema;
    value: unknown;
    required: boolean;
    path: string;
    errors: BlockErrors;
    /** alt is the alternative text of an image chosen from the library. */
    onChange: (value: unknown, alt?: string | null) => void;
};

function Field(props: FieldProps) {
    const { label, schema, value, required, path, errors, onChange } = props;
    const id = useId();
    const error = errors[path];
    const type = schemaType(schema);
    const options =
        schema.enum ?? (schema.const === undefined ? null : [schema.const]);

    const described =
        [schema.description && `${id}-hint`, error && `${id}-error`]
            .filter(Boolean)
            .join(' ') || undefined;

    const messages = (
        <>
            {schema.description && (
                <p
                    id={`${id}-hint`}
                    className="text-xs text-pretty text-muted-foreground"
                >
                    {schema.description}
                </p>
            )}
            <InputError id={`${id}-error`} message={error} />
        </>
    );

    const marker = required && (
        <span aria-hidden="true" className="text-red-600 dark:text-red-400">
            *
        </span>
    );

    if (!options && (type === 'object' || type === 'array')) {
        const fields =
            value ??
            schema.default ??
            (required ? initialValue(schema) : undefined);

        return (
            <fieldset
                aria-describedby={described}
                className="min-w-0 space-y-4 rounded-md border p-3"
            >
                <legend className="px-1 text-sm font-medium">
                    {label} {marker}
                </legend>
                {messages}
                {type === 'array' ? (
                    <Items {...props} />
                ) : (
                    fields !== undefined && (
                        <ObjectFields
                            schema={schema}
                            value={fields as Props}
                            path={path}
                            errors={errors}
                            onChange={onChange}
                        />
                    )
                )}
                {type === 'object' && !required && (
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() =>
                            onChange(
                                value === undefined
                                    ? initialValue(schema)
                                    : undefined,
                            )
                        }
                    >
                        {value === undefined ? 'Add' : 'Remove'} {label}
                    </Button>
                )}
            </fieldset>
        );
    }

    const control = {
        id,
        'aria-invalid': error ? true : undefined,
        'aria-describedby': described,
    };

    if (!options && type === 'boolean') {
        return (
            <div className="space-y-2">
                <div className="flex items-center gap-3">
                    <Checkbox
                        {...control}
                        checked={(value ?? schema.default ?? false) === true}
                        onCheckedChange={(checked) =>
                            onChange(checked === true)
                        }
                    />
                    <Label htmlFor={id}>{label}</Label>
                </div>
                {messages}
            </div>
        );
    }

    const hasDefault = schema.default !== undefined;
    const placeholder = hasDefault ? text(schema.default) : undefined;
    let input: ReactNode;

    if (options) {
        const unset = hasDefault ? `Default (${placeholder})` : 'Not set';
        const selected = options.findIndex(
            (option) => JSON.stringify(option) === JSON.stringify(value),
        );

        input = (
            <Select
                value={
                    selected >= 0 ? String(selected) : required ? '' : 'unset'
                }
                onValueChange={(index) =>
                    onChange(
                        index === 'unset' ? undefined : options[Number(index)],
                    )
                }
            >
                <SelectTrigger
                    {...control}
                    aria-required={required}
                    className="w-full"
                >
                    <SelectValue placeholder="Choose" />
                </SelectTrigger>
                <SelectContent avoidCollisions>
                    {!required && (
                        <SelectItem value="unset">{unset}</SelectItem>
                    )}
                    {options.map((option, index) => (
                        <SelectItem key={text(option)} value={String(index)}>
                            {text(option)}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        );
    } else if (type === 'integer' || type === 'number') {
        input = (
            <Input
                {...control}
                type="number"
                required={required}
                min={schema.minimum}
                max={schema.maximum}
                step={schema.multipleOf ?? (type === 'integer' ? 1 : 'any')}
                placeholder={placeholder}
                value={typeof value === 'number' ? value : ''}
                onChange={({ target }) =>
                    onChange(
                        target.value === '' ? undefined : Number(target.value),
                    )
                }
            />
        );
    } else {
        const props = {
            ...control,
            required,
            placeholder,
            maxLength: schema.maxLength,
            value: typeof value === 'string' ? value : '',
            onChange: ({ target }: { target: { value: string } }) =>
                onChange(target.value),
        };

        input =
            schema.format === 'image' ? (
                <ImageInput {...props} label={label} onPick={onChange} />
            ) : schema.format || (schema.maxLength ?? Infinity) <= 200 ? (
                <Input
                    {...props}
                    type={inputTypes[schema.format ?? ''] ?? 'text'}
                />
            ) : (
                <Textarea {...props} rows={1} />
            );
    }

    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>
                {label} {marker}
            </Label>
            {input}
            {messages}
        </div>
    );
}

function Items({ label, schema, value, path, errors, onChange }: FieldProps) {
    const items = (value ?? schema.default ?? []) as unknown[];
    const itemSchema = schema.items!;
    const add = useRef<HTMLButtonElement>(null);

    return (
        <>
            {items.map((item, index) => {
                const itemLabel = `${itemSchema.title ?? label} ${index + 1}`;

                return (
                    // Items have no identity of their own, and their fields hold no state.
                    // eslint-disable-next-line react/no-array-index-key
                    <div key={index} className="flex items-start gap-2">
                        <div className="min-w-0 flex-1">
                            <Field
                                label={itemLabel}
                                schema={itemSchema}
                                value={item ?? undefined}
                                required
                                path={`${path}/${index}`}
                                errors={errors}
                                // A list has no gaps: null keeps the place until a value is chosen.
                                onChange={(next) =>
                                    onChange(items.with(index, next ?? null))
                                }
                            />
                        </div>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            aria-label={`Remove ${itemLabel}`}
                            onClick={() => {
                                // Now, so that the button below is not disabled any more.
                                flushSync(() =>
                                    onChange(items.toSpliced(index, 1)),
                                );

                                // The last button of the list is gone, and the focus with it.
                                if (index === items.length - 1) {
                                    add.current?.focus();
                                }
                            }}
                        >
                            <X />
                        </Button>
                    </div>
                );
            })}
            <Button
                ref={add}
                type="button"
                variant="outline"
                size="sm"
                disabled={items.length >= (schema.maxItems ?? Infinity)}
                onClick={() =>
                    onChange([...items, initialValue(itemSchema) ?? null])
                }
            >
                <Plus /> Add {itemSchema.title?.toLowerCase() ?? 'item'}
            </Button>
        </>
    );
}
