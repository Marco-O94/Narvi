import { Head } from '@inertiajs/react';
import {
    Building2,
    CalendarDays,
    CircleDashed,
    Clock,
    FileText,
    MapPin,
    Plus,
    X,
} from 'lucide-react';
import { useRef, useState } from 'react';
import type { ComponentProps, ReactNode } from 'react';
import { flushSync } from 'react-dom';
import { DateField } from '@/components/date-field';
import { FieldRow } from '@/components/field-row';
import InputError from '@/components/input-error';
import { Columns, Page, PageHeader } from '@/components/page';
import { SaveErrors } from '@/components/save-errors';
import { SearchSelect } from '@/components/search-select';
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
import { language, msg, t, tx } from '@/lib/t';

const pageFields = ['about_page', 'contact_page', 'policies_page'] as const;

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
    ...pageFields,
] as const;

type Text = (typeof texts)[number];
type PageField = (typeof pageFields)[number];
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

/** By the id of the field, in the order of the form. */
const labels = {
    kind: msg('Kind'),
    name: msg('Name'),
    legal_name: msg('Legal name'),
    tax_number: msg('Tax or VAT number'),
    street: msg('Street and number'),
    postal_code: msg('Postal code'),
    city: msg('City'),
    region: msg('Region or province'),
    country: msg('Country'),
    telephone: msg('Telephone'),
    email: msg('Email'),
    latitude: msg('Latitude'),
    longitude: msg('Longitude'),
    hours: msg('Opening hours'),
    exceptions: msg('Days with other hours'),
    profiles: msg('Official profiles'),
    about_page: msg('Page about you'),
    contact_page: msg('Contact page'),
    policies_page: msg('Page on how you work'),
} satisfies Record<Text, string> & Record<string, string>;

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
/** "Monday", and "lunedì" in Italian. The first of January 2024 was one. */
const nameOf = (day: string) =>
    new Date(Date.UTC(2024, 0, days.indexOf(day) + 1)).toLocaleDateString(
        language(),
        { weekday: 'long', timeZone: 'UTC' },
    );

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
    pages,
}: {
    facts: Facts;
    revision: number;
    /** Those that visitors can open. */
    pages: { title: string; path: string }[];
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
    /** A page that was saved, and that is a draft or deleted by now. */
    const isGone = (path: string) =>
        path !== '' && !pages.some((page) => page.path === path);

    const save = () => {
        const { hours: sentHours, rows } = grouped(form.data.hours);
        setSentRows(rows);
        form.transform(({ exceptions, latitude, longitude, ...data }) => ({
            ...data,
            // What is not on screen stays as it was saved: JSON leaves out what is undefined.
            hours: place ? sentHours : undefined,
            ...(place && { exceptions, latitude, longitude }),
            // The page that was saved stays, also when it is gone by now and its path would be refused.
            ...Object.fromEntries(
                pageFields
                    .filter((name) => data[name] === saved[name])
                    .map((name) => [name, undefined]),
            ),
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
        hint?: string,
        input?: ComponentProps<typeof Input>,
    ) => (
        <FieldRow
            id={name}
            label={t(labels[name])}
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

    const pageField = (name: PageField, hint?: string) => {
        const value = form.data[name];
        const saved = String(facts[name] ?? '');

        return (
            <FieldRow
                id={name}
                label={t(labels[name])}
                hint={
                    isGone(value)
                        ? t(
                              'Visitors cannot open this page now, so search engines are not told of it.',
                          )
                        : hint
                }
                error={errors[name]}
            >
                {(control) => (
                    <SearchSelect
                        {...control}
                        options={[
                            ...(value
                                ? [{ value: '', name: t('No page') }]
                                : []),
                            ...(isGone(saved)
                                ? [{ value: saved, name: saved }]
                                : []),
                            ...pages.map(({ title, path }) => ({
                                value: path,
                                name: title,
                            })),
                        ]}
                        value={value}
                        name={
                            pages.find(({ path }) => path === value)?.title ??
                            value
                        }
                        label={t('Pages')}
                        placeholder={t('Choose a page')}
                        empty={t('No page matches the search.')}
                        onChange={(path) => form.setData(name, path)}
                    />
                )}
            </FieldRow>
        );
    };

    const { data } = form;
    const isOpen = days.some((day) => !data.hours[day].every(isClosed));
    /** What is empty, with the field that takes it. */
    const missing = (
        [
            ['street', labels.street, data.street],
            ['city', labels.city, data.city],
            ['country', labels.country, data.country],
            ['telephone', labels.telephone, data.telephone],
            ['email', labels.email, data.email],
            ['latitude', msg('Position'), !place || data.latitude],
            ['hours-monday-0-opens', labels.hours, !place || isOpen],
            ['profiles', labels.profiles, data.profiles.trim()],
            ['about_page', labels.about_page, data.about_page],
            ['contact_page', labels.contact_page, data.contact_page],
            ['policies_page', labels.policies_page, data.policies_page],
        ] as const
    ).filter(([, , value]) => !value);

    return (
        <>
            <Head title={t('Business facts')} />
            {leaveDialog}

            <Page>
                <PageHeader
                    sticky
                    title={t('Business facts')}
                    description={t(
                        'What search engines and the AI agents of your pages read. It changes no text on the pages.',
                    )}
                    actions={
                        <Button form="business" disabled={form.processing}>
                            {t('Save')}
                        </Button>
                    }
                />

                <SaveErrors
                    errors={errors}
                    fields={Object.fromEntries(
                        Object.entries(labels).map(([id, label]) => [
                            id,
                            t(label),
                        ]),
                    )}
                />

                <Columns
                    aside={
                        <div className="space-y-6 xl:sticky xl:top-36">
                            <Missing missing={missing} />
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
                        <SectionCard icon={Building2} title={t('Who you are')}>
                            <div className="space-y-5">
                                <FieldRow
                                    id="kind"
                                    label={t(labels.kind)}
                                    hint={t(
                                        'A local business also has opening hours and a position.',
                                    )}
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
                                                    {t('Organization')}
                                                </SelectItem>
                                                <SelectItem value="local_business">
                                                    {t('Local business')}
                                                </SelectItem>
                                            </SelectContent>
                                        </Select>
                                    )}
                                </FieldRow>
                                {field(
                                    'name',
                                    t(
                                        'When it is empty, the name of the site is used.',
                                    ),
                                )}
                                <Pair>
                                    {field(
                                        'legal_name',
                                        t('If it is not the name above.'),
                                    )}
                                    {field('tax_number')}
                                </Pair>
                            </div>
                        </SectionCard>

                        <SectionCard
                            icon={MapPin}
                            title={t('Where and how to reach you')}
                        >
                            <div className="space-y-5">
                                {field('street')}
                                <Pair>
                                    {field('postal_code')}
                                    {field('city')}
                                    {field('region')}
                                    {field(
                                        'country',
                                        t(
                                            'Its code of two letters, such as IT.',
                                        ),
                                        { maxLength: 2 },
                                    )}
                                    {field(
                                        'telephone',
                                        t(
                                            'With the prefix, such as +39 06 1234567.',
                                        ),
                                        { type: 'tel' },
                                    )}
                                    {field('email', undefined, {
                                        type: 'email',
                                    })}
                                    {place &&
                                        field(
                                            'latitude',
                                            t('Such as 41.9028.'),
                                            {
                                                inputMode: 'decimal',
                                            },
                                        )}
                                    {place &&
                                        field(
                                            'longitude',
                                            t('Such as 12.4964.'),
                                            {
                                                inputMode: 'decimal',
                                            },
                                        )}
                                </Pair>
                            </div>
                        </SectionCard>

                        {place && (
                            <SectionCard
                                icon={Clock}
                                title={t(labels.hours)}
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
                                icon={CalendarDays}
                                title={t(labels.exceptions)}
                                description={t(
                                    'Without times you are closed on those days.',
                                )}
                            >
                                <Rows
                                    rows={form.data.exceptions}
                                    name="exceptions"
                                    errors={errors}
                                    add={t('Add days')}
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
                                                label={t('From')}
                                                value={row.from}
                                                onChange={(from) =>
                                                    change({ from })
                                                }
                                            />
                                            <Cell
                                                {...of('to')}
                                                type="date"
                                                label={t('To, included')}
                                                value={row.to}
                                                onChange={(to) =>
                                                    change({ to })
                                                }
                                            />
                                            <Cell
                                                {...of('opens')}
                                                type="time"
                                                label={t('Opens')}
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
                                                label={t('Closes')}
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
                            icon={FileText}
                            title={t('Where it is said')}
                        >
                            <div className="space-y-5">
                                <FieldRow
                                    id="profiles"
                                    label={t(labels.profiles)}
                                    hint={t(
                                        'One address on each line, starting with https://.',
                                    )}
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
                                {pageField('about_page')}
                                {pageField('contact_page')}
                                {pageField(
                                    'policies_page',
                                    t(
                                        'How you choose and check what you publish.',
                                    ),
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
        missing.length > 0 && (
            <SectionCard
                icon={CircleDashed}
                title={t('Still empty')}
                description={t('Fill in what applies to you.')}
            >
                <ul role="list" className="space-y-2 text-sm/5">
                    {missing.map(([id, label]) => (
                        <li key={id}>
                            <button
                                type="button"
                                className={jump}
                                onClick={() =>
                                    document.getElementById(id)?.focus()
                                }
                            >
                                {t(label)}
                            </button>
                        </li>
                    ))}
                </ul>
            </SectionCard>
        )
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
        // The notice of a refused save leads here.
        <ul role="list" id="hours" tabIndex={-1} className="divide-y">
            {days.map((day) => {
                const said = nameOf(day);
                const name = said[0].toUpperCase() + said.slice(1);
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
                                            aria-label={label}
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
                                                {time(
                                                    'opens',
                                                    t(
                                                        at > 0
                                                            ? ':day, after the break, opens'
                                                            : ':day, opens',
                                                        { day: name },
                                                    ),
                                                )}
                                                <span className="text-muted-foreground">
                                                    {t('to', {}, 'hours')}
                                                </span>
                                                {time(
                                                    'closes',
                                                    t(
                                                        at > 0
                                                            ? ':day, after the break, closes'
                                                            : ':day, closes',
                                                        { day: name },
                                                    ),
                                                )}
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
                                                            {t(
                                                                'Remove the hours after the break of :day',
                                                                { day: said },
                                                            )}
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
                                                            {tx(
                                                                'Add a break<rest> on :day</rest>',
                                                                {
                                                                    rest: (
                                                                        words,
                                                                    ) => (
                                                                        <span className="sr-only">
                                                                            {
                                                                                words
                                                                            }
                                                                        </span>
                                                                    ),
                                                                    day: said,
                                                                },
                                                            )}
                                                        </Button>
                                                    ) : (
                                                        at === 0 && (
                                                            <span className="px-3 text-muted-foreground">
                                                                {t('Closed')}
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
            {(control) =>
                type === 'date' ? (
                    <DateField {...control} value={value} onChange={onChange} />
                ) : (
                    <Input
                        {...control}
                        type={type}
                        value={value}
                        onChange={({ target }) => onChange(target.value)}
                    />
                )
            }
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
        // The notice of a refused save leads here.
        <div id={name} tabIndex={-1} className="space-y-5">
            {rows.map((row, index) => (
                <div
                    // A row has nothing that names it, and all of what it shows is in the props.
                    key={index}
                    role="group"
                    aria-label={t('Row :number', { number: index + 1 })}
                    className="space-y-4 border-b pb-5"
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
                        {tx('Remove<rest> row :number</rest>', {
                            rest: (words) => (
                                <span className="sr-only">{words}</span>
                            ),
                            number: index + 1,
                        })}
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

Business.layout = () => ({
    breadcrumbs: [{ title: t('Business facts'), href: address }],
});
