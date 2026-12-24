import { Head, useForm } from '@inertiajs/react';
import { Plus, X } from 'lucide-react';
import { useRef, useState } from 'react';
import type { ComponentProps, ReactNode } from 'react';
import { flushSync } from 'react-dom';
import { FieldRow } from '@/components/field-row';
import InputError from '@/components/input-error';
import { Page, PageHeader } from '@/components/page';
import { SaveErrors } from '@/components/save-errors';
import { SectionCard } from '@/components/section-card';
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
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';

const texts = [
    'name',
    'legal_name',
    'tax_number',
    'street',
    'postal_code',
    'city',
    'region',
    'country',
    'latitude',
    'longitude',
    'telephone',
    'email',
    'about_page',
    'contact_page',
    'policies_page',
] as const;

type Text = (typeof texts)[number];
type Hours = { days: string[]; opens: string; closes: string };
type Exception = {
    from: string;
    to: string;
    opens: string | null;
    closes: string | null;
};

export type Facts = Record<Text, string | number | null> & {
    kind: 'organization' | 'local_business';
    hours: Hours[];
    exceptions: Exception[];
    profiles: string[];
};

const days = [
    'monday',
    'tuesday',
    'wednesday',
    'thursday',
    'friday',
    'saturday',
    'sunday',
];

const address = '/admin/seo/business';

export default function Business({
    facts,
    revision: current,
}: {
    facts: Facts;
    revision: number;
}) {
    const form = useForm({
        kind: facts.kind,
        ...(Object.fromEntries(
            texts.map((name) => [name, String(facts[name] ?? '')]),
        ) as Record<Text, string>),
        hours: facts.hours,
        exceptions: facts.exceptions,
        profiles: facts.profiles.join('\n'),
    });
    // Not the prop: a refused save brings the facts as they are now, and what is open here is still based on the old ones.
    const [revision, setRevision] = useState(current);
    const [saved, setSaved] = useState(form.data);
    const leaveDialog = useUnsavedChanges(
        JSON.stringify(form.data) !== JSON.stringify(saved),
    );
    const errors = form.errors as Record<string, string>;
    const place = form.data.kind === 'local_business';

    const save = () => {
        form.transform(
            ({ hours, exceptions, latitude, longitude, ...data }) => ({
                ...data,
                // What is not on screen stays as it was saved.
                ...(place && { hours, exceptions, latitude, longitude }),
                revision,
                profiles: data.profiles
                    .split('\n')
                    .map((line) => line.trim())
                    .filter(Boolean),
            }),
        );
        form.put(address, {
            preserveScroll: true,
            onSuccess: ({ flash }) => {
                if (flash.revision !== undefined) {
                    setRevision(flash.revision as number);
                    setSaved(form.data);
                }
            },
            // Where it says why.
            onError: () => window.scrollTo({ top: 0 }),
        });
    };

    const field = (
        name: Text,
        label: string,
        hint?: string,
        input?: ComponentProps<typeof Input>,
    ) => (
        <FieldRow
            id={name}
            label={label}
            hint={hint}
            error={(form.errors as Record<string, string>)[name]}
        >
            {(control) => (
                <Input
                    {...control}
                    maxLength={255}
                    {...input}
                    value={form.data[name]}
                    onChange={({ target }) => form.setData(name, target.value)}
                />
            )}
        </FieldRow>
    );

    const path = {
        autoCapitalize: 'none',
        spellCheck: false,
        placeholder: '/about',
    } as const;

    return (
        <>
            <Head title="Business facts" />
            {leaveDialog}

            <Page>
                <PageHeader
                    sticky
                    title="Business facts"
                    description="Written once, for search engines and for the AI agents that write your pages."
                    actions={
                        <Button form="business" disabled={form.processing}>
                            Save
                        </Button>
                    }
                />

                <SaveErrors errors={errors} />

                <form
                    id="business"
                    noValidate
                    className="max-w-3xl space-y-6"
                    onSubmit={(event) => {
                        event.preventDefault();
                        save();
                    }}
                >
                    <SectionCard
                        title="Who you are"
                        description="Leave empty what does not apply: only what you fill in is given to search engines, from the home page and from the pages named below. Say it on those pages too, because this form changes no text."
                    >
                        <div className="space-y-5">
                            <FieldRow
                                id="kind"
                                label="Kind"
                                hint="A place that people visit, or that serves an area, also has hours and a position."
                                error={errors.kind}
                            >
                                {(control) => (
                                    <Select
                                        value={form.data.kind}
                                        onValueChange={(kind) =>
                                            form.setData(
                                                'kind',
                                                kind as Facts['kind'],
                                            )
                                        }
                                    >
                                        <SelectTrigger
                                            id={control.id}
                                            aria-invalid={
                                                control['aria-invalid']
                                            }
                                            aria-describedby={
                                                control['aria-describedby']
                                            }
                                            className="w-full"
                                        >
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="organization">
                                                Organization
                                            </SelectItem>
                                            <SelectItem value="local_business">
                                                Local business
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                )}
                            </FieldRow>
                            {field(
                                'name',
                                'Name',
                                'When it is empty, the name of the site is used.',
                            )}
                            <Pair>
                                {field(
                                    'legal_name',
                                    'Legal name',
                                    'When it is another one.',
                                )}
                                {field('tax_number', 'Tax or VAT number')}
                            </Pair>
                        </div>
                    </SectionCard>

                    <SectionCard title="Where and how to reach you">
                        <div className="space-y-5">
                            {field('street', 'Street and number')}
                            <Pair>
                                {field('postal_code', 'Postal code')}
                                {field('city', 'City')}
                                {field('region', 'Region or province')}
                                {field(
                                    'country',
                                    'Country',
                                    'Its code of two letters, such as IT.',
                                    { maxLength: 2 },
                                )}
                                {field(
                                    'telephone',
                                    'Telephone',
                                    'With the prefix, such as +39 06 1234567.',
                                    { type: 'tel' },
                                )}
                                {field('email', 'Email', undefined, {
                                    type: 'email',
                                })}
                                {place &&
                                    field(
                                        'latitude',
                                        'Latitude',
                                        'Such as 41.9028.',
                                        { inputMode: 'decimal' },
                                    )}
                                {place &&
                                    field(
                                        'longitude',
                                        'Longitude',
                                        'Such as 12.4964.',
                                        { inputMode: 'decimal' },
                                    )}
                            </Pair>
                        </div>
                    </SectionCard>

                    {place && (
                        <SectionCard
                            title="Opening hours"
                            description="For a day with a break add two rows. A day without a row is closed."
                        >
                            <Rows
                                rows={form.data.hours}
                                name="hours"
                                errors={errors}
                                add="Add hours"
                                empty={{ days: [], opens: '', closes: '' }}
                                onChange={(rows) => form.setData('hours', rows)}
                            >
                                {(row, change, label, of) => (
                                    <>
                                        <div
                                            role="group"
                                            aria-label={`Days of ${label}`}
                                            aria-describedby={`${of('days').id}-error`}
                                            className="flex flex-wrap gap-x-4 gap-y-2"
                                        >
                                            {days.map((day) => (
                                                <Label
                                                    key={day}
                                                    className="flex items-center gap-2 capitalize"
                                                >
                                                    <Checkbox
                                                        aria-invalid={
                                                            of('days').error
                                                                ? true
                                                                : undefined
                                                        }
                                                        checked={row.days.includes(
                                                            day,
                                                        )}
                                                        onCheckedChange={(on) =>
                                                            change({
                                                                days: days.filter(
                                                                    (other) =>
                                                                        other ===
                                                                        day
                                                                            ? on ===
                                                                              true
                                                                            : row.days.includes(
                                                                                  other,
                                                                              ),
                                                                ),
                                                            })
                                                        }
                                                    />
                                                    {day}
                                                </Label>
                                            ))}
                                        </div>
                                        <InputError
                                            id={`${of('days').id}-error`}
                                            message={of('days').error}
                                        />
                                        <Pair>
                                            <Cell
                                                {...of('opens')}
                                                type="time"
                                                label="Opens"
                                                value={row.opens}
                                                onChange={(opens) =>
                                                    change({ opens })
                                                }
                                            />
                                            <Cell
                                                {...of('closes')}
                                                type="time"
                                                label="Closes"
                                                value={row.closes}
                                                onChange={(closes) =>
                                                    change({ closes })
                                                }
                                            />
                                        </Pair>
                                    </>
                                )}
                            </Rows>
                        </SectionCard>
                    )}

                    {place && (
                        <SectionCard
                            title="Days with other hours"
                            description="Holidays and the like. Without times you are closed on those days."
                        >
                            <Rows
                                rows={form.data.exceptions}
                                name="exceptions"
                                errors={errors}
                                add="Add days"
                                empty={{
                                    from: '',
                                    to: '',
                                    opens: null,
                                    closes: null,
                                }}
                                onChange={(rows) =>
                                    form.setData('exceptions', rows)
                                }
                            >
                                {(row, change, _, of) => (
                                    <Pair>
                                        <Cell
                                            {...of('from')}
                                            type="date"
                                            label="From"
                                            value={row.from}
                                            onChange={(from) =>
                                                change({ from })
                                            }
                                        />
                                        <Cell
                                            {...of('to')}
                                            type="date"
                                            label="To, included"
                                            value={row.to}
                                            onChange={(to) => change({ to })}
                                        />
                                        <Cell
                                            {...of('opens')}
                                            type="time"
                                            label="Opens"
                                            value={row.opens ?? ''}
                                            onChange={(opens) =>
                                                change({ opens: opens || null })
                                            }
                                        />
                                        <Cell
                                            {...of('closes')}
                                            type="time"
                                            label="Closes"
                                            value={row.closes ?? ''}
                                            onChange={(closes) =>
                                                change({
                                                    closes: closes || null,
                                                })
                                            }
                                        />
                                    </Pair>
                                )}
                            </Rows>
                        </SectionCard>
                    )}

                    <SectionCard title="Where it is said">
                        <div className="space-y-5">
                            <FieldRow
                                id="profiles"
                                label="Official profiles"
                                hint="One address on each line, starting with https://."
                                error={firstOf(errors, 'profiles')}
                            >
                                {(control) => (
                                    <Textarea
                                        {...control}
                                        rows={4}
                                        autoCapitalize="none"
                                        spellCheck={false}
                                        value={form.data.profiles}
                                        onChange={({ target }) =>
                                            form.setData(
                                                'profiles',
                                                target.value,
                                            )
                                        }
                                    />
                                )}
                            </FieldRow>
                            {field(
                                'about_page',
                                'Page about you',
                                'The path of the page that says who runs the site.',
                                path,
                            )}
                            {field(
                                'contact_page',
                                'Contact page',
                                'The path of the page that says how to reach you.',
                                { ...path, placeholder: '/contact' },
                            )}
                            {field(
                                'policies_page',
                                'Page on how you work',
                                'The path of the page that says how you choose and check what you publish.',
                                { ...path, placeholder: '/how-we-work' },
                            )}
                        </div>
                    </SectionCard>
                </form>
            </Page>
        </>
    );
}

/** The error of a list, or of one of its rows. */
const firstOf = (errors: Record<string, string>, name: string) =>
    Object.entries(errors).find(
        ([key]) => key === name || key.startsWith(`${name}.`),
    )?.[1];

function Pair({ children }: { children: ReactNode }) {
    return (
        <div className="grid items-start gap-5 sm:grid-cols-2">{children}</div>
    );
}

function Cell({
    id,
    error,
    label,
    value,
    type,
    onChange,
}: {
    id: string;
    error: string | undefined;
    label: string;
    value: string;
    type: 'time' | 'date';
    onChange: (value: string) => void;
}) {
    return (
        <FieldRow id={id} label={label} error={error}>
            {(control) => (
                <Input
                    {...control}
                    type={type}
                    value={value}
                    onChange={({ target }) => onChange(target.value)}
                />
            )}
        </FieldRow>
    );
}

function Rows<Row extends object>({
    rows,
    name,
    errors,
    add,
    empty,
    onChange,
    children,
}: {
    rows: Row[];
    name: string;
    errors: Record<string, string>;
    add: string;
    empty: Row;
    onChange: (rows: Row[]) => void;
    children: (
        row: Row,
        change: (values: Partial<Row>) => void,
        label: string,
        /** What the control of a field of the row needs. */
        of: (field: keyof Row & string) => {
            id: string;
            error: string | undefined;
        },
    ) => ReactNode;
}) {
    const addButton = useRef<HTMLButtonElement>(null);

    const remove = (index: number) => {
        flushSync(() => onChange(rows.filter((_, at) => at !== index)));

        // The last button of the list is gone, and the focus with it.
        if (index === rows.length - 1) {
            addButton.current?.focus();
        }
    };

    return (
        <div className="space-y-5">
            {rows.map((row, index) => (
                <div
                    // A row has nothing that names it, and all of what it shows is in the props.
                    key={index}
                    role="group"
                    aria-label={`Row ${index + 1}`}
                    className="space-y-4 rounded-lg border p-4"
                >
                    {children(
                        row,
                        (values) =>
                            onChange(
                                rows.map((other, at) =>
                                    at === index
                                        ? { ...other, ...values }
                                        : other,
                                ),
                            ),
                        `row ${index + 1}`,
                        (field) => ({
                            id: `${name}-${index}-${field}`,
                            error: firstOf(errors, `${name}.${index}.${field}`),
                        }),
                    )}
                    <InputError message={errors[`${name}.${index}`]} />
                    <Button
                        type="button"
                        size="sm"
                        variant="ghost"
                        onClick={() => remove(index)}
                    >
                        <X aria-hidden="true" />
                        Remove
                        <span className="sr-only"> row {index + 1}</span>
                    </Button>
                </div>
            ))}
            <InputError message={errors[name]} />
            <Button
                ref={addButton}
                type="button"
                variant="outline"
                onClick={() => onChange([...rows, empty])}
            >
                <Plus aria-hidden="true" />
                {add}
            </Button>
        </div>
    );
}

Business.layout = {
    breadcrumbs: [{ title: 'Business facts', href: address }],
};
