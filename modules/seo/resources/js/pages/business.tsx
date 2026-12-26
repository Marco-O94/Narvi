import { Head } from '@inertiajs/react';
import {
    Building2,
    CalendarDays,
    CircleAlert,
    CircleDashed,
    Clock,
    FileText,
    ListChecks,
    MapPin,
    Plus,
    X,
} from 'lucide-react';
import { useRef, useState } from 'react';
import type { ComponentProps, ReactNode } from 'react';
import { flushSync } from 'react-dom';
import { FieldRow } from '@/components/field-row';
import InputError from '@/components/input-error';
import { Columns, Page, PageHeader } from '@/components/page';
import { SaveErrors } from '@/components/save-errors';
import { SectionCard } from '@/components/section-card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useForm } from '@/hooks/use-form';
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

const whoFields = ['kind', 'name', 'legal_name', 'tax_number'];
const saidFields = ['profiles', 'about_page', 'contact_page', 'policies_page'];
const reachFields = texts.filter(
    (name) => !whoFields.includes(name) && !saidFields.includes(name),
);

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

type Interval = { opens: string; closes: string };
/** The hours of each day, by its name. A day that is closed has one interval without times. */
type Week = Record<string, Interval[]>;

const closed: Interval = { opens: '', closes: '' };
const isClosed = ({ opens, closes }: Interval) => !opens && !closes;

const weekOf = (hours: Hours[]): Week =>
    Object.fromEntries(
        days.map((day) => {
            const own = hours
                .filter((row) => row.days.includes(day))
                .map(({ opens, closes }) => ({ opens, closes }))
                .sort((a, b) => a.opens.localeCompare(b.opens));

            return [day, own.length > 0 ? own : [closed]];
        }),
    );

/** The days with the same times together, as they are stored, and the number of the row that each interval is in, for its errors. */
function grouped(week: Week) {
    const hours: Hours[] = [];
    const rows: Record<string, number> = {};

    for (const day of days) {
        week[day].forEach(({ opens, closes }, at) => {
            if (isClosed({ opens, closes })) {
                return;
            }

            let row = hours.findIndex(
                (other) => other.opens === opens && other.closes === closes,
            );

            if (row === -1) {
                row = hours.push({ days: [], opens, closes }) - 1;
            }

            if (!hours[row].days.includes(day)) {
                hours[row].days.push(day);
            }

            rows[`${day}-${at}`] = row;
        });
    }

    return { hours, rows };
}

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
        hours: weekOf(facts.hours),
        exceptions: facts.exceptions,
        profiles: facts.profiles.join('\n'),
    });
    // Not the prop: a refused save brings the facts as they are now, and what is open here is still based on the old ones.
    const [revision, setRevision] = useState(current);
    const [saved, setSaved] = useState(form.data);
    const leaveDialog = useUnsavedChanges(
        JSON.stringify(form.data) !== JSON.stringify(saved),
    );
    /** Of the hours that were sent last: the errors speak of them. */
    const [sentRows, setSentRows] = useState<Record<string, number>>({});
    const errors = form.errors as Record<string, string>;
    const place = form.data.kind === 'local_business';

    const save = () => {
        const { hours: sentHours, rows } = grouped(form.data.hours);
        setSentRows(rows);
        form.transform(({ exceptions, latitude, longitude, ...data }) => ({
            ...data,
            // What is not on screen stays as it was saved: JSON leaves out what is undefined.
            hours: place ? sentHours : undefined,
            ...(place && { exceptions, latitude, longitude }),
            revision,
            profiles: data.profiles
                .split('\n')
                .map((line) => line.trim())
                .filter(Boolean),
        }));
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

    const parts = [
        { id: 'who', title: 'Who you are', fields: whoFields },
        {
            id: 'reach',
            title: 'Where and how to reach you',
            fields: reachFields,
        },
        ...(place
            ? [
                  { id: 'hours', title: 'Opening hours', fields: ['hours'] },
                  {
                      id: 'other-days',
                      title: 'Days with other hours',
                      fields: ['exceptions'],
                  },
              ]
            : []),
        { id: 'said', title: 'Where it is said', fields: saidFields },
    ];
    const { data } = form;
    const isOpen = days.some((day) => !data.hours[day].every(isClosed));
    /** What is empty, with the field that takes it. */
    const missing = (
        [
            ['street', 'Street and number', data.street],
            ['city', 'City', data.city],
            ['country', 'Country', data.country],
            ['telephone', 'Telephone', data.telephone],
            ['email', 'Email', data.email],
            ['latitude', 'Position', !place || data.latitude],
            ['hours-monday-0-opens', 'Opening hours', !place || isOpen],
            ['profiles', 'Official profiles', data.profiles.trim()],
            ['about_page', 'Page about you', data.about_page],
            ['contact_page', 'Contact page', data.contact_page],
            ['policies_page', 'Page on how you work', data.policies_page],
        ] as const
    ).filter(([, , value]) => !value);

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

                <Columns
                    aside={
                        <div className="space-y-6 xl:sticky xl:top-36">
                            <Missing missing={missing} />
                            <SectionCard
                                icon={ListChecks}
                                title="Parts of this form"
                            >
                                <ul role="list" className="space-y-2 text-sm/5">
                                    {parts.map(({ id, title, fields }) => (
                                        <li
                                            key={id}
                                            className="flex items-center gap-2"
                                        >
                                            <a href={`#${id}`} className={jump}>
                                                {title}
                                            </a>
                                            {fields.some((field) =>
                                                firstOf(errors, field),
                                            ) && (
                                                <>
                                                    <CircleAlert
                                                        aria-hidden="true"
                                                        className="size-4 shrink-0 text-danger"
                                                    />
                                                    <span className="sr-only">
                                                        has problems
                                                    </span>
                                                </>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            </SectionCard>
                        </div>
                    }
                >
                    <form
                        id="business"
                        noValidate
                        className="space-y-6"
                        onSubmit={(event) => {
                            event.preventDefault();
                            save();
                        }}
                    >
                        <SectionCard
                            id="who"
                            icon={Building2}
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

                        <SectionCard
                            id="reach"
                            icon={MapPin}
                            title="Where and how to reach you"
                        >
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
                                id="hours"
                                icon={Clock}
                                title="Opening hours"
                                description="Leave a day empty when you are closed."
                                flush
                            >
                                <WeekRows
                                    week={form.data.hours}
                                    errorOf={(day, at, field) =>
                                        errors[
                                            `hours.${sentRows[`${day}-${at}`]}.${field}`
                                        ]
                                    }
                                    onChange={(week) =>
                                        form.setData('hours', week)
                                    }
                                />
                                <InputError
                                    message={errors.hours}
                                    className="px-5 pb-4 md:px-6"
                                />
                            </SectionCard>
                        )}

                        {place && (
                            <SectionCard
                                id="other-days"
                                icon={CalendarDays}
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
                                                onChange={(to) =>
                                                    change({ to })
                                                }
                                            />
                                            <Cell
                                                {...of('opens')}
                                                type="time"
                                                label="Opens"
                                                value={row.opens ?? ''}
                                                onChange={(opens) =>
                                                    change({
                                                        opens: opens || null,
                                                    })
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

                        <SectionCard
                            id="said"
                            icon={FileText}
                            title="Where it is said"
                        >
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
                </Columns>
            </Page>
        </>
    );
}

/** The error of a list, or of one of its rows. */
const firstOf = (errors: Record<string, string>, name: string) =>
    Object.entries(errors).find(
        ([key]) => key === name || key.startsWith(`${name}.`),
    )?.[1];

const jump =
    'rounded-sm underline decoration-muted-foreground/60 underline-offset-4 outline-none hover:decoration-current focus-visible:ring-[3px] focus-visible:ring-ring/50';

/** What nobody filled in, each with the way to its field. */
function Missing({
    missing,
}: {
    missing: (readonly [id: string, label: string, ...unknown[]])[];
}) {
    return (
        <SectionCard
            icon={CircleDashed}
            title="Still empty"
            description={
                missing.length > 0
                    ? 'Fill in what applies to you.'
                    : 'Nothing: search engines get all of it.'
            }
        >
            {missing.length > 0 && (
                <ul role="list" className="space-y-2 text-sm/5">
                    {missing.map(([id, label]) => (
                        <li key={id} className="flex items-center gap-2">
                            <CircleDashed
                                aria-hidden="true"
                                className="size-4 shrink-0 text-muted-foreground"
                            />
                            <button
                                type="button"
                                className={jump}
                                onClick={() =>
                                    document.getElementById(id)?.focus()
                                }
                            >
                                {label}
                            </button>
                        </li>
                    ))}
                </ul>
            )}
        </SectionCard>
    );
}

/** One row for each day, from Monday to Sunday. */
function WeekRows({
    week,
    errorOf,
    onChange,
}: {
    week: Week;
    errorOf: (
        day: string,
        at: number,
        field: keyof Interval | 'days',
    ) => string | undefined;
    onChange: (week: Week) => void;
}) {
    return (
        <ul role="list" className="divide-y">
            {days.map((day) => {
                const name = day[0].toUpperCase() + day.slice(1);
                const own = week[day];
                const set = (intervals: Interval[]) =>
                    onChange({ ...week, [day]: intervals });

                return (
                    <li key={day} className="py-3">
                        <div
                            role="group"
                            aria-label={name}
                            aria-describedby={
                                own
                                    .flatMap((_, at) =>
                                        errorOf(day, at, 'days')
                                            ? `hours-${day}-${at}-days-error`
                                            : [],
                                    )
                                    .join(' ') || undefined
                            }
                            className="grid gap-x-4 gap-y-2 text-sm/5 sm:grid-cols-[6rem_minmax(0,1fr)]"
                        >
                            <span className="font-medium sm:py-2">{name}</span>
                            <div className="space-y-2">
                                {own.map((interval, at) => {
                                    const time = (
                                        field: keyof Interval,
                                        label: string,
                                    ) => (
                                        <Input
                                            id={`hours-${day}-${at}-${field}`}
                                            type="time"
                                            aria-label={`${name}, ${at > 0 ? 'after the break, ' : ''}${label}`}
                                            aria-invalid={
                                                errorOf(day, at, field)
                                                    ? true
                                                    : undefined
                                            }
                                            aria-describedby={
                                                errorOf(day, at, field) &&
                                                `hours-${day}-${at}-${field}-error`
                                            }
                                            className="w-30"
                                            value={interval[field]}
                                            onChange={({ target }) =>
                                                set(
                                                    own.map((other, index) =>
                                                        index === at
                                                            ? {
                                                                  ...other,
                                                                  [field]:
                                                                      target.value,
                                                              }
                                                            : other,
                                                    ),
                                                )
                                            }
                                        />
                                    );

                                    return (
                                        // An interval has nothing that names it, and all of what it shows is in the props.
                                        <div key={at}>
                                            <div className="flex flex-wrap items-center gap-2">
                                                {time('opens', 'opens')}
                                                <span className="text-muted-foreground">
                                                    to
                                                </span>
                                                {time('closes', 'closes')}
                                                {at > 0 && (
                                                    <Button
                                                        type="button"
                                                        size="icon"
                                                        variant="ghost"
                                                        onClick={() => {
                                                            flushSync(() =>
                                                                set(
                                                                    own.filter(
                                                                        (
                                                                            _,
                                                                            index,
                                                                        ) =>
                                                                            index !==
                                                                            at,
                                                                    ),
                                                                ),
                                                            );
                                                            document
                                                                .getElementById(
                                                                    `hours-${day}-${at - 1}-closes`,
                                                                )
                                                                ?.focus();
                                                        }}
                                                    >
                                                        <X aria-hidden="true" />
                                                        <span className="sr-only">
                                                            Remove the hours
                                                            after the break of{' '}
                                                            {name}
                                                        </span>
                                                    </Button>
                                                )}
                                                {at === own.length - 1 &&
                                                    (!isClosed(interval) ? (
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="ghost"
                                                            onClick={() => {
                                                                flushSync(() =>
                                                                    set([
                                                                        ...own,
                                                                        closed,
                                                                    ]),
                                                                );
                                                                document
                                                                    .getElementById(
                                                                        `hours-${day}-${at + 1}-opens`,
                                                                    )
                                                                    ?.focus();
                                                            }}
                                                        >
                                                            <Plus aria-hidden="true" />
                                                            Add a break
                                                            <span className="sr-only">
                                                                {' '}
                                                                on {name}
                                                            </span>
                                                        </Button>
                                                    ) : (
                                                        at === 0 && (
                                                            <span className="px-3 text-muted-foreground">
                                                                Closed
                                                            </span>
                                                        )
                                                    ))}
                                            </div>
                                            {(
                                                [
                                                    'days',
                                                    'opens',
                                                    'closes',
                                                ] as const
                                            ).map((field) => (
                                                <InputError
                                                    key={field}
                                                    id={`hours-${day}-${at}-${field}-error`}
                                                    message={errorOf(
                                                        day,
                                                        at,
                                                        field,
                                                    )}
                                                    className="mt-1"
                                                />
                                            ))}
                                        </div>
                                    );
                                })}
                            </div>
                        </div>
                    </li>
                );
            })}
        </ul>
    );
}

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
