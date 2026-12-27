import {
    ArrowDown,
    ArrowUp,
    ChevronRight,
    GripVertical,
    Plus,
    X,
} from 'lucide-react';
import { useId, useLayoutEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { flushSync } from 'react-dom';
import { firstSentence, inSentences } from '@/components/blocks/block-groups';
import { ActionInput } from '@/components/blocks/action-input';
import { ImageInput } from '@/components/blocks/image-input';
import { LinkInput } from '@/components/blocks/link-input';
import {
    firstText,
    fits,
    initialValue,
    isBlank,
    itemName,
    labelOf,
    schemaType,
    wordOf,
} from '@/components/blocks/schema';
import type { Props, PropSchema } from '@/components/blocks/schema';
import type { BlockErrors } from '@/components/blocks/tree';
import { dragItem } from '@/components/builder/drag/item';
import { DateField } from '@/components/date-field';
import { FieldRow } from '@/components/field-row';
import InputError from '@/components/input-error';
import { Tip } from '@/components/tip';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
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
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { t } from '@/lib/t';
import { cn } from '@/lib/utils';

const inputTypes: Record<string, string> = {
    email: 'email',
    uri: 'url',
};

const text = (value: unknown) =>
    typeof value === 'string' ? value : JSON.stringify(value);

/** The items of a list after a change: where each was before it, or -1 for a new one. */
export type Order = number[];

/** The fields of an object: the props of a block, or a nested object. */
export function ObjectFields({
    schema,
    value,
    path,
    errors,
    only = () => true,
    hasManyPresses = false,
    mark,
    onChange,
}: {
    schema: PropSchema;
    value: Props;
    path: string;
    errors: BlockErrors;
    /** Which fields to show. */
    only?: (name: string) => boolean;
    /** Each link and each action is of a part of its own, as in a markup block: none takes the place of another. */
    hasManyPresses?: boolean;
    /** What stands at the right of the label of a field, such as who filled it in. */
    mark?: (name: string) => ReactNode;
    /** "arranged" is the list of which an item was added, removed or moved. */
    onChange: (value: Props, arranged?: { name: string; order: Order }) => void;
}) {
    return Object.entries(schema.properties ?? {}).map(([name, property]) => {
        if (!only(name)) {
            return null;
        }

        const required = schema.required?.includes(name) ?? false;
        const label = labelOf(name, property);

        return (
            // The builder finds the field of a problem by its path.
            <div
                key={name}
                data-path={`${path}/${name}`}
                className="relative min-w-0"
            >
                {mark && (
                    <span className="absolute top-0 right-0 text-xs/4 text-muted-foreground">
                        {mark(name)}
                    </span>
                )}
                <Field
                    label={label}
                    schema={property}
                    value={value[name]}
                    required={required}
                    path={`${path}/${name}`}
                    errors={errors}
                    onChange={(next, { alt, order } = {}) => {
                        // A press does one thing: what is chosen last takes the place of the other.
                        const rival = { action: 'link', link: 'action' }[
                            property.role ?? ''
                        ];
                        const kept =
                            rival &&
                            !hasManyPresses &&
                            next !== undefined &&
                            next !== ''
                                ? Object.fromEntries(
                                      Object.entries(value).filter(
                                          ([other]) =>
                                              schema.properties?.[other]
                                                  ?.role !== rival,
                                      ),
                                  )
                                : value;
                        const { [name]: _, ...others } = kept;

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
                                : { ...kept, ...others, [name]: next },
                            order && { name, order },
                        );
                    }}
                />
                {/* After the field, which is the first that the builder and the keyboard go to. */}
                {property.tip && (
                    <Tip label={label}>{inSentences(property.tip)}</Tip>
                )}
            </div>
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
    onChange: (
        value: unknown,
        more?: {
            /** The alternative text of an image chosen from the library. */
            alt?: string | null;
            /** What became of the items of a list. */
            order?: Order;
        },
    ) => void;
};

function Field({ value: given, ...others }: FieldProps) {
    const value = fits(others.schema, given) ? given : undefined;
    const props = { ...others, value };
    const { label, schema, required, path, errors, onChange } = props;
    const id = useId();
    const error = errors[path];
    const name = path.split('/').at(-1);
    const description = schema.description && inSentences(schema.description);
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
                    className="text-xs/5 text-pretty text-muted-foreground"
                >
                    {description}
                </p>
            )}
            <InputError id={`${id}-error`} message={error} />
        </>
    );

    const marker = required && (
        <span aria-hidden="true" className="text-danger">
            *
        </span>
    );

    if (schema.role === 'action') {
        return (
            <ActionInput
                label={label}
                // The rest is for agents, who write the ids that nobody sees here.
                hint={schema.description && firstSentence(schema.description)}
                error={
                    Object.entries(errors).find(([at]) =>
                        `${at}/`.startsWith(`${path}/`),
                    )?.[1]
                }
                schema={schema}
                value={value}
                onChange={onChange}
            />
        );
    }

    if (!options && (type === 'object' || type === 'array')) {
        const fields =
            value ??
            schema.default ??
            (required ? initialValue(schema) : undefined);

        return (
            <fieldset
                aria-describedby={described}
                className={cn(
                    'min-w-0',
                    type === 'object' ? 'space-y-4' : 'space-y-3',
                )}
            >
                <legend
                    className={cn(
                        'text-sm/5',
                        type === 'object'
                            ? 'mb-3 font-semibold'
                            : 'mb-2 font-medium',
                    )}
                >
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
                            onChange={(next) => onChange(next)}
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
                        {t(value === undefined ? 'Add :name' : 'Remove :name', {
                            name: label,
                        })}
                    </Button>
                )}
            </fieldset>
        );
    }

    if (!options && type === 'boolean') {
        return (
            <div className="space-y-2">
                <div className="flex items-center gap-3">
                    <Checkbox
                        id={id}
                        aria-invalid={error ? true : undefined}
                        aria-describedby={described}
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
    return (
        <FieldRow
            id={id}
            label={label}
            hint={description}
            error={error}
            required={required}
        >
            {(control) => {
                if (options) {
                    // Left out it is the default, and choosing the default leaves it out.
                    const shown =
                        value ?? (required ? undefined : schema.default);
                    const selected = options.findIndex(
                        (option) =>
                            JSON.stringify(option) === JSON.stringify(shown),
                    );
                    const canBeUnset = !required && !hasDefault;
                    const { required: _, ...trigger } = control;

                    // A few numbers, one of which must be chosen, such as the level of a title.
                    if (type === 'integer' && required) {
                        return (
                            <ToggleGroup
                                {...trigger}
                                type="single"
                                size="sm"
                                aria-label={label}
                                value={String(selected)}
                                // Pressing the current one again gives nothing.
                                onValueChange={(index) =>
                                    index && onChange(options[Number(index)])
                                }
                                className="gap-0.5 bg-muted p-0.5"
                            >
                                {options.map((option, index) => (
                                    <ToggleGroupItem
                                        key={text(option)}
                                        value={String(index)}
                                        className="flex-1 rounded-sm! hover:bg-transparent data-[state=on]:bg-card data-[state=on]:shadow-xs"
                                    >
                                        {wordOf(option, options, name)}
                                    </ToggleGroupItem>
                                ))}
                            </ToggleGroup>
                        );
                    }

                    return (
                        <Select
                            value={
                                selected >= 0
                                    ? String(selected)
                                    : canBeUnset
                                      ? 'unset'
                                      : ''
                            }
                            onValueChange={(index) =>
                                onChange(
                                    index === 'unset'
                                        ? undefined
                                        : options[Number(index)],
                                )
                            }
                        >
                            <SelectTrigger
                                {...trigger}
                                aria-required={required}
                                className="w-full"
                            >
                                <SelectValue placeholder={t('Choose')} />
                            </SelectTrigger>
                            <SelectContent avoidCollisions>
                                {canBeUnset && (
                                    <SelectItem value="unset">
                                        {t('Not set')}
                                    </SelectItem>
                                )}
                                {options.map((option, index) => (
                                    <SelectItem
                                        key={text(option)}
                                        value={String(index)}
                                    >
                                        {wordOf(option, options, name)}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    );
                }

                if (type === 'integer' || type === 'number') {
                    return (
                        <Input
                            {...control}
                            type="number"
                            min={schema.minimum}
                            max={schema.maximum}
                            step={
                                schema.multipleOf ??
                                (type === 'integer' ? 1 : 'any')
                            }
                            placeholder={placeholder}
                            value={typeof value === 'number' ? value : ''}
                            onChange={({ target }) =>
                                onChange(
                                    target.value === ''
                                        ? undefined
                                        : Number(target.value),
                                )
                            }
                        />
                    );
                }

                const field = {
                    ...control,
                    placeholder,
                    maxLength: schema.maxLength,
                    value: typeof value === 'string' ? value : '',
                    onChange: ({ target }: { target: { value: string } }) =>
                        onChange(target.value),
                };

                if (schema.format === 'image') {
                    return (
                        <ImageInput
                            {...field}
                            label={label}
                            onPick={(src, alt) => onChange(src, { alt })}
                        />
                    );
                }

                if (/href$/i.test(path)) {
                    return (
                        <LinkInput {...field} label={label} onPick={onChange} />
                    );
                }

                if (schema.format === 'date') {
                    return (
                        <DateField
                            {...control}
                            value={field.value}
                            onChange={onChange}
                        />
                    );
                }

                return (schema.format && schema.format !== 'inline') ||
                    // A pattern for all of the value, such as an address, is not for prose.
                    /^\^.*\$$/.test(schema.pattern ?? '') ||
                    (schema.maxLength ?? Infinity) <= 200 ? (
                    <Input
                        {...field}
                        type={inputTypes[schema.format ?? ''] ?? 'text'}
                    />
                ) : (
                    <Textarea {...field} />
                );
            }}
        </FieldRow>
    );
}

const dragged =
    'relative data-dragged:z-10 data-dragged:scale-[1.02] data-dragged:rounded-lg data-dragged:bg-card data-dragged:shadow-floating';

function Items(props: FieldProps) {
    const { label, schema, value, path, errors, onChange } = props;
    const items = (value ?? schema.default ?? []) as unknown[];
    const itemSchema = schema.items!;
    const add = useRef<HTMLButtonElement>(null);
    // By position: the new ones, and those that the author opened.
    const [open, setOpen] = useState<boolean[]>([]);

    const arrange = (order: Order) => {
        setOpen(order.map((from) => from < 0 || open[from]));
        onChange(
            order.map((from) =>
                from < 0 ? (initialValue(itemSchema) ?? null) : items[from],
            ),
            { order },
        );
    };
    const places = items.map((_, index) => index);
    const moved = (from: number, to: number) =>
        places.toSpliced(from, 1).toSpliced(to, 0, from);
    // The values can change between the press on a grip and the drop.
    const drop = useRef<(from: number, to: number) => void>(() => {});
    useLayoutEffect(() => {
        drop.current = (from, to) => flushSync(() => arrange(moved(from, to)));
    });

    const remove = (index: number) => {
        // Now, so that the button below is not disabled any more.
        flushSync(() => arrange(places.toSpliced(index, 1)));

        // The last button of the list is gone, and the focus with it.
        if (index === items.length - 1) {
            add.current?.focus();
        }
    };

    const move = (index: number, by: -1 | 1, item: Element) => {
        flushSync(() => arrange(moved(index, index + by)));

        // The next press moves the same one.
        const next = by < 0 ? 'previousElementSibling' : 'nextElementSibling';
        item[next]?.querySelector<HTMLElement>(`[data-move="${by}"]`)?.focus();
    };

    return (
        <>
            {items.map((item, index) => {
                const itemLabel = `${itemName(itemSchema, label)} ${index + 1}`;
                const itemPath = `${path}/${index}`;
                const grip = items.length > 1 && (
                    // Not a button: the keyboard moves an item with the arrows beside it.
                    <span
                        aria-hidden="true"
                        title={t('Drag to move')}
                        onPointerDown={(event) =>
                            dragItem(event, (from, to) =>
                                drop.current(from, to),
                            )
                        }
                        className="grid h-9 w-6 shrink-0 cursor-grab touch-none place-items-center text-muted-foreground select-none group-data-dragged/item:cursor-grabbing hover:text-foreground pointer-coarse:w-8"
                    >
                        <GripVertical className="size-4" />
                    </span>
                );
                const buttons = (
                    <div className="flex shrink-0 *:w-7 *:text-muted-foreground">
                        {(
                            [
                                [
                                    -1,
                                    t('Move :name up', { name: itemLabel }),
                                    ArrowUp,
                                ],
                                [
                                    1,
                                    t('Move :name down', { name: itemLabel }),
                                    ArrowDown,
                                ],
                            ] as const
                        ).map(([by, label, Icon]) => {
                            const isEnd = !(index + by in items);

                            return (
                                <Button
                                    key={by}
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    className="aria-disabled:opacity-40"
                                    data-move={by}
                                    aria-label={label}
                                    // Not disabled: at the end of the list the button would lose the focus.
                                    aria-disabled={isEnd}
                                    onClick={({ currentTarget }) =>
                                        !isEnd &&
                                        move(
                                            index,
                                            by,
                                            currentTarget.closest(
                                                '[data-item]',
                                            )!,
                                        )
                                    }
                                >
                                    <Icon />
                                </Button>
                            );
                        })}
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            aria-label={t('Remove :name', { name: itemLabel })}
                            onClick={() => remove(index)}
                        >
                            <X />
                        </Button>
                    </div>
                );
                const change = (next: unknown) =>
                    onChange(items.with(index, next));

                if (!itemSchema.enum && schemaType(itemSchema) === 'object') {
                    const fields = (
                        fits(itemSchema, item) ? item : initialValue(itemSchema)
                    ) as Props;

                    return (
                        <Collapsible
                            // Items have no identity of their own, and their fields hold no state.
                            // eslint-disable-next-line react/no-array-index-key
                            key={index}
                            open={
                                open[index] ||
                                Object.keys(errors).some((key) =>
                                    `${key}/`.startsWith(`${itemPath}/`),
                                )
                            }
                            onOpenChange={(next) => {
                                const all = [...open];
                                all[index] = next;
                                setOpen(all);
                            }}
                            data-item=""
                            className={cn(
                                dragged,
                                'group/item rounded-lg border',
                            )}
                        >
                            <div className="flex items-center px-1">
                                {grip}
                                <CollapsibleTrigger className="group flex h-11 min-w-0 flex-1 items-center gap-2 rounded-lg px-1.5 text-left text-sm outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50">
                                    <ChevronRight
                                        aria-hidden="true"
                                        className="size-4 shrink-0 text-muted-foreground transition-transform group-data-[state=open]:rotate-90"
                                    />
                                    <span className="truncate">
                                        {firstText(itemSchema, fields) ??
                                            itemLabel}
                                    </span>
                                </CollapsibleTrigger>
                                {buttons}
                            </div>
                            <CollapsibleContent>
                                <fieldset className="min-w-0 space-y-5 border-t p-4">
                                    <legend className="sr-only">
                                        {itemLabel}
                                    </legend>
                                    <InputError message={errors[itemPath]} />
                                    <ObjectFields
                                        schema={itemSchema}
                                        value={fields}
                                        path={itemPath}
                                        errors={errors}
                                        onChange={change}
                                    />
                                </fieldset>
                            </CollapsibleContent>
                        </Collapsible>
                    );
                }

                return (
                    // As above.
                    // eslint-disable-next-line react/no-array-index-key
                    <div
                        key={index}
                        data-item=""
                        className={cn(
                            dragged,
                            // Some way into the margin, so that the text keeps its room.
                            'group/item -ml-2 flex items-start gap-1',
                        )}
                    >
                        {/* Beside the control, under the label. */}
                        <div className="pt-7">{grip}</div>
                        <div className="min-w-0 flex-1">
                            <Field
                                label={itemLabel}
                                schema={itemSchema}
                                value={item ?? undefined}
                                required
                                path={itemPath}
                                errors={errors}
                                // A list has no gaps: null keeps the place until a value is chosen.
                                onChange={(next) => change(next ?? null)}
                            />
                        </div>
                        <div className="pt-7">{buttons}</div>
                    </div>
                );
            })}
            <Button
                ref={add}
                type="button"
                variant="outline"
                size="sm"
                disabled={items.length >= (schema.maxItems ?? Infinity)}
                onClick={() => arrange([...places, -1])}
            >
                <Plus />{' '}
                {itemSchema.title
                    ? t('Add :name', {
                          name: t(itemSchema.title).toLowerCase(),
                      })
                    : t('Add item')}
            </Button>
        </>
    );
}
