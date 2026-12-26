import { Head, Link } from '@inertiajs/react';
import {
    CalendarCheck,
    DoorOpen,
    EyeOff,
    FileText,
    Images,
    LayoutTemplate,
    Link2,
    ListChecks,
    Plus,
    X,
} from 'lucide-react';
import { useState } from 'react';
import { ImageDialog } from '@/components/blocks/image-input';
import { SegmentButton, Segments } from '@/components/builder/segments';
import { FieldRow } from '@/components/field-row';
import InputError from '@/components/input-error';
import { AnimatedItem, AnimatedList } from '@/components/motion';
import { Columns, Page, PageHeader } from '@/components/page';
import { SaveErrors } from '@/components/save-errors';
import { SectionCard } from '@/components/section-card';
import { Button } from '@/components/ui/button';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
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
import { typed } from '@/lib/amounts';
import { languageName } from '@/lib/language';
import {
    offerBreadcrumbs,
    OfferHeader,
    TryCard,
} from '@/pages/modules/booking/offer-parts';
import type { OfferHead } from '@/pages/modules/booking/offers';
import {
    Choice,
    grid,
    keyed,
    Line,
    textLink,
    thenFocus,
    Tick,
    withoutKey,
} from '@/pages/modules/booking/parts';
import {
    Hours,
    hoursOf,
    sentHours,
} from '@/pages/modules/booking/schedule-rows';
import type { StoredHours } from '@/pages/modules/booking/schedule-rows';
import type { TrialOffer } from '@/pages/modules/booking/trial';

type Texts = Record<'title' | 'summary' | 'description', string>;

export type StoredOffer = OfferHead & {
    texts: Record<string, Partial<Texts>>;
    pictures: { src: string; alt: string | null }[];
    unit: 'night' | 'slot';
    unit_minutes: number | null;
    min_units: number;
    max_units: number;
    check_in: string | null;
    check_out: string | null;
    buffer_before: number;
    buffer_after: number;
    min_people: number;
    max_people: number;
    takes: 'one' | 'people' | 'all';
    chooses_resource: boolean;
    lead_minutes: number;
    horizon_days: number;
    /** Their ids. */
    resources: number[];
    schedule: StoredHours[];
    has_bookings: boolean;
};

export type OfferProps = {
    /** Null for a new one. */
    offer: StoredOffer | null;
    resources: {
        id: number;
        name: string;
        capacity: number;
        min_people: number;
        max_people: number | null;
        is_active: boolean;
    }[];
    trial: TrialOffer | null;
    timezone: string;
    /** That of the site, and the others that it has. */
    language: string;
    languages: string[];
};

const address = '/admin/booking/offers';

const kinds: Record<string, [title: string, values: Partial<StoredOffer>]> = {
    room: [
        'A room',
        {
            unit: 'night',
            max_units: 14,
            check_in: '15:00',
            check_out: '10:00',
            max_people: 2,
        },
    ],
    table: ['A table', { unit_minutes: 120, max_people: 4, lead_minutes: 60 }],
    tour: [
        'A tour or a course',
        { unit_minutes: 180, max_people: 6, takes: 'people' },
    ],
    appointment: [
        'An appointment',
        {
            unit_minutes: 45,
            buffer_after: 15,
            chooses_resource: true,
            lead_minutes: 1440,
        },
    ],
};

const leads = [
    [1440, 'days'],
    [60, 'hours'],
    [1, 'minutes'],
] as const;

const fields = (offer: Partial<StoredOffer>) => {
    const lead = offer.lead_minutes ?? 0;
    const [size] = leads.find(([size]) => lead > 0 && lead % size === 0) ?? [
        60,
    ];

    return {
        unit: offer.unit ?? ('slot' as const),
        unit_minutes: String(offer.unit_minutes ?? ''),
        min_units: String(offer.min_units ?? 1),
        max_units: String(offer.max_units ?? 1),
        check_in: offer.check_in ?? '',
        check_out: offer.check_out ?? '',
        buffer_before: String(offer.buffer_before ?? 0),
        buffer_after: String(offer.buffer_after ?? 0),
        min_people: String(offer.min_people ?? 1),
        max_people: String(offer.max_people ?? 1),
        takes: offer.takes ?? ('one' as const),
        chooses_resource: offer.chooses_resource ?? false,
        lead: String(lead / size),
        lead_size: String(size),
        horizon_days: String(offer.horizon_days ?? 365),
    };
};

const names: Record<string, string> = {
    slug: 'the name in the address',
    unit: 'how it is booked',
    unit_minutes: 'its length',
    min_units: 'the least',
    max_units: 'the most',
    check_in: 'the arrival',
    check_out: 'the departure',
    buffer_before: 'the minutes before',
    buffer_after: 'the minutes after',
    min_people: 'the fewest people',
    max_people: 'the most people',
    lead: 'how late',
    horizon_days: 'how early',
};

export default function Offer(props: OfferProps) {
    // What was open when it was saved last. Not the prop: a refused save brings the offer as it is now, and what is typed is based on the old one.
    const [open, setOpen] = useState({ count: 0, offer: props.offer });

    return (
        <Editor
            key={open.count}
            {...props}
            offer={open.offer}
            onSaved={(offer) => setOpen({ count: open.count + 1, offer })}
        />
    );
}

function Editor({
    offer,
    resources,
    trial,
    timezone,
    language,
    languages,
    onSaved,
}: OfferProps & { onSaved: (offer: StoredOffer) => void }) {
    const [shown, setShown] = useState(language);
    const form = useForm(() => ({
        ...fields(offer ?? kinds.table[1]),
        slug: offer?.slug ?? '',
        texts: Object.fromEntries(
            [language, ...languages].map((tag) => [
                tag,
                {
                    title: '',
                    summary: '',
                    description: '',
                    ...offer?.texts[tag],
                },
            ]),
        ) as Record<string, Texts>,
        pictures: (offer?.pictures ?? []).map((picture) =>
            keyed({ src: picture.src, alt: picture.alt ?? '' }),
        ),
        resources: offer?.resources ?? [],
        schedule: (offer?.schedule ?? []).map(hoursOf),
    }));
    const { data } = form;
    const errors = form.errors as Record<string, string>;
    const leaveDialog = useUnsavedChanges(form.isDirty);
    const isByNight = data.unit === 'night';
    const isStuck = offer?.has_bookings ?? false;

    const save = (status: 'draft' | 'published') => {
        form.transform(({ lead, lead_size, ...data }) => {
            const time = typed(lead, 0);

            return {
                ...data,
                status,
                revision: offer?.revision,
                slug: data.slug || null,
                unit_minutes: isByNight ? null : typed(data.unit_minutes, 0),
                check_in: isByNight ? data.check_in : null,
                check_out: isByNight ? data.check_out : null,
                lead_minutes:
                    typeof time === 'number' ? time * Number(lead_size) : time,
                ...Object.fromEntries(
                    (
                        [
                            'min_units',
                            'max_units',
                            'buffer_before',
                            'buffer_after',
                            'min_people',
                            'max_people',
                            'horizon_days',
                        ] as const
                    ).map((name) => [name, typed(data[name], 0)]),
                ),
                texts: Object.fromEntries(
                    Object.entries(data.texts).map(([tag, own]) => [
                        tag,
                        tag !== language &&
                        Object.values(own).every((text) => text === '')
                            ? null
                            : own,
                    ]),
                ),
                pictures: data.pictures.map(withoutKey),
                schedule: sentHours(data.schedule),
            };
        });
        form.submit(
            offer === null ? 'post' : 'put',
            offer === null ? address : `${address}/${offer.id}`,
            {
                preserveScroll: true,
                onSuccess: ({ props }) => {
                    const saved = (props as unknown as OfferProps).offer;

                    // After the first save the prices are open.
                    if (saved && 'schedule' in saved) {
                        onSaved(saved);
                    }
                },
                onError: () => {
                    setShown(language);
                    window.scrollTo({ top: 0 });
                },
            },
        );
    };

    const line = (
        name: Exclude<
            keyof ReturnType<typeof fields>,
            'unit' | 'takes' | 'chooses_resource' | 'lead' | 'lead_size'
        >,
        label: string,
        hint?: string,
        type?: string,
    ) => (
        <Line
            id={name}
            label={label}
            hint={hint}
            type={type}
            inputMode={type ? undefined : 'numeric'}
            error={errors[name]}
            value={data[name]}
            onChange={(value) => form.setData({ ...data, [name]: value })}
        />
    );
    const own = data.texts[shown];
    const text = (
        name: keyof Texts,
        label: string,
        hint: string | undefined,
        maxLength: number,
        rows?: number,
    ) => (
        <FieldRow
            id={`text-${name}`}
            label={label}
            hint={hint}
            error={errors[`texts.${shown}.${name}`]}
            required={name === 'title' && shown === language}
        >
            {(control) => {
                const props = {
                    ...control,
                    maxLength,
                    lang: shown,
                    value: own[name],
                    onChange: ({ target }: { target: { value: string } }) =>
                        form.setData('texts', {
                            ...data.texts,
                            [shown]: { ...own, [name]: target.value },
                        }),
                };

                return rows ? (
                    <Textarea {...props} rows={rows} />
                ) : (
                    <Input {...props} />
                );
            }}
        </FieldRow>
    );
    const saveButton = (
        <Button form="offer" disabled={form.processing}>
            {offer?.published ? 'Save' : 'Save draft'}
        </Button>
    );
    const isWithoutResource = offer?.resources.length === 0;
    const isWithoutPrice = offer?.has_price === false;

    return (
        <>
            <Head title={offer?.title ?? 'New offer'} />
            {leaveDialog}

            <Page>
                {offer ? (
                    <OfferHeader
                        offer={offer}
                        part="offer"
                        menu={
                            offer.published && (
                                <DropdownMenuItem
                                    disabled={form.processing}
                                    onSelect={() => save('draft')}
                                >
                                    <EyeOff aria-hidden="true" />
                                    Unpublish
                                </DropdownMenuItem>
                            )
                        }
                        actions={
                            <>
                                {!offer.published && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        disabled={form.processing}
                                        onClick={() => save('published')}
                                    >
                                        Publish
                                    </Button>
                                )}
                                {saveButton}
                            </>
                        }
                    />
                ) : (
                    <PageHeader sticky title="New offer" actions={saveButton} />
                )}
                <SaveErrors errors={errors} fields={names} />
                <InputError message={errors.prices} />

                <Columns
                    aside={
                        <>
                            {(isWithoutResource || isWithoutPrice) && (
                                <SectionCard
                                    icon={ListChecks}
                                    title="Before you publish it"
                                >
                                    <ul className="list-disc space-y-1 pl-5 text-sm/6">
                                        {isWithoutResource && (
                                            <li>
                                                Choose a resource, such as a
                                                room, a table or a person.
                                            </li>
                                        )}
                                        {isWithoutPrice && (
                                            <li>
                                                <Link
                                                    href={`${address}/${offer!.id}/terms`}
                                                    className={textLink}
                                                >
                                                    Add a price
                                                </Link>
                                                , also when it is free. Only an
                                                administrator can.
                                            </li>
                                        )}
                                    </ul>
                                </SectionCard>
                            )}
                            {trial && offer?.has_price && (
                                <TryCard offer={trial} />
                            )}
                            <SectionCard icon={Link2} title="Address">
                                <Line
                                    id="slug"
                                    label="Name in the address"
                                    hint={
                                        offer
                                            ? 'When you change it, the old address leads to the new one.'
                                            : 'Such as double-room. Empty, it is made from the title.'
                                    }
                                    error={errors.slug}
                                    maxLength={100}
                                    autoCapitalize="none"
                                    spellCheck={false}
                                    value={data.slug}
                                    onChange={(slug) =>
                                        form.setData('slug', slug)
                                    }
                                />
                                {offer && (
                                    <dl className="mt-5 space-y-3 text-sm/6 wrap-anywhere [&_dt]:text-muted-foreground">
                                        {offer.published && (
                                            <div>
                                                <dt>Page</dt>
                                                <dd>
                                                    <a
                                                        href={`/book/${offer.slug}`}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                        className={textLink}
                                                    >
                                                        /book/{offer.slug}
                                                    </a>
                                                </dd>
                                            </div>
                                        )}
                                        <div>
                                            <dt>Code for blocks</dt>
                                            <dd>
                                                <code className="font-mono text-[0.8125rem]/5">
                                                    {offer.code}
                                                </code>
                                            </dd>
                                        </div>
                                    </dl>
                                )}
                            </SectionCard>
                        </>
                    }
                >
                    <form
                        id="offer"
                        noValidate
                        className="space-y-6"
                        onSubmit={(event) => {
                            event.preventDefault();
                            save(offer?.published ? 'published' : 'draft');
                        }}
                    >
                        {offer === null && (
                            <SectionCard
                                icon={LayoutTemplate}
                                title="Start from"
                            >
                                <div className="flex flex-wrap gap-2">
                                    {Object.entries(kinds).map(
                                        ([name, [title, values]]) => (
                                            <Button
                                                key={name}
                                                type="button"
                                                variant="outline"
                                                onClick={() =>
                                                    form.setData({
                                                        ...data,
                                                        ...fields(values),
                                                    })
                                                }
                                            >
                                                {title}
                                            </Button>
                                        ),
                                    )}
                                </div>
                            </SectionCard>
                        )}

                        <SectionCard icon={FileText} title="What it is">
                            <div className="space-y-5">
                                {languages.length > 0 && (
                                    <div className="flex overflow-x-auto p-0.5 [&_button]:flex-none [&_button]:px-3">
                                        <Segments label="Language of the texts">
                                            {[language, ...languages].map(
                                                (tag) => (
                                                    <SegmentButton
                                                        key={tag}
                                                        active={tag === shown}
                                                        onClick={() =>
                                                            setShown(tag)
                                                        }
                                                    >
                                                        {languageName(tag)}
                                                    </SegmentButton>
                                                ),
                                            )}
                                        </Segments>
                                    </div>
                                )}
                                {text(
                                    'title',
                                    'Title',
                                    shown === language
                                        ? undefined
                                        : `Empty, visitors read that in ${languageName(language)}.`,
                                    150,
                                )}
                                {text(
                                    'summary',
                                    'In one or two sentences',
                                    'For the list of the offers.',
                                    300,
                                    2,
                                )}
                                {text(
                                    'description',
                                    'Description',
                                    undefined,
                                    5000,
                                    6,
                                )}
                            </div>
                        </SectionCard>

                        <Pictures
                            pictures={data.pictures}
                            errors={errors}
                            onChange={(pictures) =>
                                form.setData('pictures', pictures)
                            }
                        />

                        <SectionCard
                            icon={CalendarCheck}
                            title="How it is booked"
                        >
                            <div className="space-y-5">
                                <div className={grid.two}>
                                    <Choice
                                        id="unit"
                                        label="Booked"
                                        hint={
                                            isStuck
                                                ? 'Somebody booked it, so this stays.'
                                                : undefined
                                        }
                                        error={errors.unit}
                                        disabled={isStuck}
                                        value={data.unit}
                                        options={[
                                            ['night', 'By the night'],
                                            ['slot', 'For a time'],
                                        ]}
                                        onChange={(unit) =>
                                            form.setData({
                                                ...data,
                                                unit: unit as 'night' | 'slot',
                                            })
                                        }
                                    />
                                    <Choice
                                        id="takes"
                                        label="One booking takes"
                                        disabled={isStuck}
                                        value={data.takes}
                                        options={[
                                            [
                                                'one',
                                                'One: a room, a table, an hour of somebody',
                                            ],
                                            [
                                                'people',
                                                'A place for each person',
                                            ],
                                            ['all', 'All of it, for one party'],
                                        ]}
                                        onChange={(takes) =>
                                            form.setData({
                                                ...data,
                                                takes: takes as StoredOffer['takes'],
                                            })
                                        }
                                    />
                                </div>
                                <div className={grid.four}>
                                    {isByNight ? (
                                        <>
                                            {line(
                                                'check_in',
                                                'Arrival from',
                                                undefined,
                                                'time',
                                            )}
                                            {line(
                                                'check_out',
                                                'Departure until',
                                                undefined,
                                                'time',
                                            )}
                                            {line('min_units', 'Fewest nights')}
                                            {line('max_units', 'Most nights')}
                                        </>
                                    ) : (
                                        <>
                                            {line(
                                                'unit_minutes',
                                                'Minutes it takes',
                                            )}
                                            {line(
                                                'min_units',
                                                'Fewest in a row',
                                            )}
                                            {line(
                                                'max_units',
                                                'Most in a row',
                                                'More than 1 for a court that is booked for hours.',
                                            )}
                                        </>
                                    )}
                                </div>
                                <div className={grid.two}>
                                    {line('min_people', 'Fewest people')}
                                    {line('max_people', 'Most people')}
                                </div>
                                <div className={grid.two}>
                                    {line(
                                        'buffer_before',
                                        'Minutes free before',
                                    )}
                                    {line(
                                        'buffer_after',
                                        'Minutes free after',
                                        'Such as for cleaning.',
                                    )}
                                </div>
                                <div className={grid.two}>
                                    <FieldRow
                                        id="lead"
                                        label="Book at least this long before"
                                        error={errors.lead_minutes}
                                    >
                                        {(control) => (
                                            <div className="flex gap-2">
                                                <Input
                                                    {...control}
                                                    inputMode="numeric"
                                                    value={data.lead}
                                                    onChange={({ target }) =>
                                                        form.setData(
                                                            'lead',
                                                            target.value,
                                                        )
                                                    }
                                                />
                                                <Select
                                                    value={data.lead_size}
                                                    onValueChange={(size) =>
                                                        form.setData(
                                                            'lead_size',
                                                            size,
                                                        )
                                                    }
                                                >
                                                    <SelectTrigger
                                                        aria-label="Unit"
                                                        className="w-32 shrink-0"
                                                    >
                                                        <SelectValue />
                                                    </SelectTrigger>
                                                    <SelectContent>
                                                        {leads.map(
                                                            ([size, name]) => (
                                                                <SelectItem
                                                                    key={size}
                                                                    value={String(
                                                                        size,
                                                                    )}
                                                                >
                                                                    {name}
                                                                </SelectItem>
                                                            ),
                                                        )}
                                                    </SelectContent>
                                                </Select>
                                            </div>
                                        )}
                                    </FieldRow>
                                    {line(
                                        'horizon_days',
                                        'Book at most this many days before',
                                    )}
                                </div>
                            </div>
                        </SectionCard>

                        <SectionCard
                            id="resources"
                            icon={DoorOpen}
                            title="Resources"
                            description="A booking takes any one of these. One can be in many offers: what is taken in one is taken in all."
                            action={
                                <Button size="sm" variant="outline" asChild>
                                    <Link href="/admin/booking/resources/create">
                                        <Plus aria-hidden="true" />
                                        Add resource
                                    </Link>
                                </Button>
                            }
                        >
                            <div className="space-y-5">
                                {resources.length > 0 ? (
                                    <div className={grid.two}>
                                        {resources.map((resource) => (
                                            <Tick
                                                key={resource.id}
                                                checked={data.resources.includes(
                                                    resource.id,
                                                )}
                                                onChange={(checked) =>
                                                    form.setData(
                                                        'resources',
                                                        // In the order of the list, which decides who is taken first.
                                                        resources
                                                            .map(({ id }) => id)
                                                            .filter((id) =>
                                                                id ===
                                                                resource.id
                                                                    ? checked
                                                                    : data.resources.includes(
                                                                          id,
                                                                      ),
                                                            ),
                                                    )
                                                }
                                            >
                                                {resource.name}
                                                <span className="block text-xs/5 text-muted-foreground">
                                                    {[
                                                        resource.capacity > 1 &&
                                                            `${resource.capacity} places`,
                                                        resource.max_people !==
                                                        null
                                                            ? `${resource.min_people} to ${resource.max_people} people`
                                                            : resource.min_people >
                                                                  1 &&
                                                              `${resource.min_people} or more people`,
                                                        !resource.is_active &&
                                                            'turned off',
                                                    ]
                                                        .filter(Boolean)
                                                        .join(', ')}
                                                </span>
                                            </Tick>
                                        ))}
                                    </div>
                                ) : (
                                    <p className="text-sm/6 text-muted-foreground">
                                        There is nothing yet.{' '}
                                        <Link
                                            href="/admin/booking/resources/create"
                                            className={textLink}
                                        >
                                            Add a room, a table or a person
                                        </Link>{' '}
                                        first.
                                    </p>
                                )}
                                <InputError message={errors.resources} />
                                <Tick
                                    checked={data.chooses_resource}
                                    onChange={(chooses_resource) =>
                                        form.setData({
                                            ...data,
                                            chooses_resource,
                                        })
                                    }
                                >
                                    The visitor chooses which one, such as the
                                    person who cuts their hair
                                </Tick>
                            </div>
                        </SectionCard>

                        <Hours
                            of={data.unit}
                            zone={timezone}
                            rows={data.schedule}
                            errors={errors}
                            onChange={(schedule) =>
                                form.setData('schedule', schedule)
                            }
                        />
                    </form>
                </Columns>
            </Page>
        </>
    );
}

type PictureRow = { key: number; src: string; alt: string };

function Pictures({
    pictures,
    errors,
    onChange,
}: {
    pictures: PictureRow[];
    errors: Record<string, string>;
    onChange: (pictures: PictureRow[]) => void;
}) {
    const [open, setOpen] = useState(false);

    return (
        <SectionCard
            icon={Images}
            title="Pictures"
            action={
                <ImageDialog
                    trigger={
                        <Button
                            id="add-picture"
                            type="button"
                            size="sm"
                            variant="outline"
                            disabled={pictures.length >= 20}
                        >
                            <Plus aria-hidden="true" />
                            Add picture
                        </Button>
                    }
                    open={open}
                    onOpenChange={setOpen}
                    onPick={(src, alt) => {
                        if (!pictures.some((picture) => picture.src === src)) {
                            onChange([
                                ...pictures,
                                keyed({ src, alt: alt ?? '' }),
                            ]);
                        }
                    }}
                />
            }
        >
            {pictures.length > 0 ? (
                <AnimatedList className="grid grid-cols-[repeat(auto-fill,minmax(10rem,1fr))] items-start gap-x-5 gap-y-4">
                    {pictures.map((picture, index) => (
                        <AnimatedItem key={picture.key} className="grid gap-2">
                            <img
                                src={picture.src}
                                alt=""
                                className="aspect-3/2 w-full rounded-md bg-muted object-cover"
                            />
                            <Line
                                id={`picture-${index}`}
                                label="Alternative text"
                                error={
                                    errors[`pictures.${index}.src`] ??
                                    errors[`pictures.${index}.alt`]
                                }
                                value={picture.alt}
                                onChange={(alt) =>
                                    onChange(
                                        pictures.map((other) =>
                                            other === picture
                                                ? { ...other, alt }
                                                : other,
                                        ),
                                    )
                                }
                            />
                            <div className="flex items-center justify-between">
                                {index === 0 ? (
                                    <span className="text-xs/5 text-muted-foreground">
                                        The main one
                                    </span>
                                ) : (
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        className="-ml-3"
                                        aria-label={`Make main: picture ${index + 1}`}
                                        onClick={() =>
                                            thenFocus(
                                                () =>
                                                    onChange([
                                                        picture,
                                                        ...pictures.filter(
                                                            (other) =>
                                                                other !==
                                                                picture,
                                                        ),
                                                    ]),
                                                'add-picture',
                                            )
                                        }
                                    >
                                        Make main
                                    </Button>
                                )}
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    aria-label={`Remove picture ${index + 1}`}
                                    onClick={() =>
                                        thenFocus(
                                            () =>
                                                onChange(
                                                    pictures.filter(
                                                        (other) =>
                                                            other !== picture,
                                                    ),
                                                ),
                                            'add-picture',
                                        )
                                    }
                                >
                                    <X />
                                </Button>
                            </div>
                        </AnimatedItem>
                    ))}
                </AnimatedList>
            ) : (
                <p className="text-sm/6 text-muted-foreground">
                    No picture yet. Choose them from the library, the main one
                    first.
                </p>
            )}
            <InputError message={errors.pictures} />
        </SectionCard>
    );
}

Offer.layout = ({ offer }: OfferProps) => ({
    breadcrumbs: offerBreadcrumbs(offer),
});
