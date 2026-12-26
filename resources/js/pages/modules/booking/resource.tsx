import { Head, Link } from '@inertiajs/react';
import {
    BedDouble,
    ConciergeBell,
    FileText,
    Power,
    Trash2,
    TriangleAlert,
} from 'lucide-react';
import { useState } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { FieldRow } from '@/components/field-row';
import { Columns, Page, PageHeader } from '@/components/page';
import { RowMenu } from '@/components/row-menu';
import { SaveErrors } from '@/components/save-errors';
import { SectionCard } from '@/components/section-card';
import { StatusBadge } from '@/components/status-badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { useForm } from '@/hooks/use-form';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import { typed } from '@/lib/amounts';
import { languageName } from '@/lib/language';
import { t, tx } from '@/lib/t';
import { Calendars } from '@/pages/modules/booking/calendars';
import type { CalendarsProps } from '@/pages/modules/booking/calendars';
import {
    Choice,
    grid,
    Line,
    nameOf,
    partyOf,
    spanOf,
    textLink,
    Tick,
    whenOf,
} from '@/pages/modules/booking/parts';
import type { BookingRow, Clash } from '@/pages/modules/booking/parts';
import {
    Hours,
    hoursOf,
    sentHours,
} from '@/pages/modules/booking/schedule-rows';
import type { StoredHours } from '@/pages/modules/booking/schedule-rows';

export type StoredResource = {
    id: number;
    name: string;
    capacity: number;
    shares: 'any' | 'same';
    min_people: number;
    max_people: number | null;
    timezone: string | null;
    is_active: boolean;
    revision: number;
    texts: Record<string, { name?: string }>;
    schedule: StoredHours[];
    offers: { id: number; title: string }[];
};

export type ResourceProps = {
    /** Null for a new one. */
    resource: StoredResource | null;
    /** The bookings to come for which it has no room any more. */
    over: BookingRow[];
    /** The bookings that are busy in another calendar at the same time. */
    clashes: (Clash & { booking: BookingRow })[];
    /** Null for a new one. */
    calendars: CalendarsProps | null;
    /** That of the settings. */
    timezone: string;
    languages: string[];
};

const address = '/admin/booking/resources';

export default function Resource(props: ResourceProps) {
    // As in the screen of an offer: a refused save must not bring a later revision.
    const [open, setOpen] = useState({ count: 0, resource: props.resource });

    return (
        <Editor
            key={open.count}
            {...props}
            resource={open.resource}
            onSaved={(resource) => setOpen({ count: open.count + 1, resource })}
        />
    );
}

function Editor({
    resource,
    over,
    clashes,
    calendars,
    timezone,
    languages,
    onSaved,
}: ResourceProps & { onSaved: (resource: StoredResource) => void }) {
    const form = useForm(() => ({
        name: resource?.name ?? '',
        texts: Object.fromEntries(
            languages.map((tag) => [
                tag,
                { name: resource?.texts[tag]?.name ?? '' },
            ]),
        ),
        capacity: String(resource?.capacity ?? 1),
        shares: resource?.shares ?? ('any' as const),
        min_people: String(resource?.min_people ?? 1),
        max_people: String(resource?.max_people ?? ''),
        timezone: resource?.timezone ?? '',
        is_active: resource?.is_active ?? true,
        schedule: (resource?.schedule ?? []).map(hoursOf),
    }));
    const { data } = form;
    const errors = form.errors as Record<string, string>;
    const leaveDialog = useUnsavedChanges(form.isDirty);
    const [deleting, setDeleting] = useState(false);
    const url = resource ? `${address}/${resource.id}` : address;

    const save = () => {
        form.transform((data) => ({
            ...data,
            revision: resource?.revision,
            capacity: typed(data.capacity, 0),
            min_people: typed(data.min_people, 0),
            max_people: typed(data.max_people, 0),
            timezone: data.timezone || null,
            schedule: sentHours(data.schedule),
        }));
        form.submit(resource ? 'put' : 'post', url, {
            preserveScroll: true,
            onSuccess: ({ props }) => {
                const saved = (props as unknown as ResourceProps).resource;

                if (saved) {
                    onSaved(saved);
                }
            },
            onError: () => window.scrollTo({ top: 0 }),
        });
    };

    const line = (
        name: 'name' | 'capacity' | 'min_people' | 'max_people',
        label: string,
        hint?: string,
    ) => (
        <Line
            id={name}
            label={label}
            hint={hint}
            required={name === 'name'}
            inputMode={name === 'name' ? undefined : 'numeric'}
            maxLength={name === 'name' ? 150 : undefined}
            error={errors[name]}
            value={data[name]}
            onChange={(value) => form.setData({ ...data, [name]: value })}
        />
    );

    return (
        <>
            <Head title={resource?.name ?? t('New resource')} />
            {leaveDialog}

            <Page>
                <PageHeader
                    sticky
                    title={resource?.name ?? t('New resource')}
                    status={
                        resource &&
                        !resource.is_active && (
                            <StatusBadge state="off">
                                {t('Off', {}, 'resource')}
                            </StatusBadge>
                        )
                    }
                    actions={
                        <>
                            {resource && (
                                <RowMenu
                                    label={t('More actions for :name', {
                                        name: resource.name,
                                    })}
                                    boxed
                                >
                                    {calendars &&
                                    !calendars.mayChange &&
                                    calendars.read.length > 0 ? (
                                        <DropdownMenuItem disabled>
                                            <Trash2 aria-hidden="true" />
                                            {t(
                                                'Delete: it has calendars, so ask an administrator',
                                            )}
                                        </DropdownMenuItem>
                                    ) : (
                                        <DropdownMenuItem
                                            variant="destructive"
                                            onSelect={() => setDeleting(true)}
                                        >
                                            <Trash2 aria-hidden="true" />
                                            {t('Delete resource')}
                                        </DropdownMenuItem>
                                    )}
                                </RowMenu>
                            )}
                            <Button form="resource" disabled={form.processing}>
                                {t('Save')}
                            </Button>
                        </>
                    }
                />
                {resource && (
                    <ConfirmDialog
                        open={deleting}
                        onOpenChange={setDeleting}
                        title={t('Delete :name?', { name: resource.name })}
                        description={t(
                            'Only one that no booking ever had can be deleted. Turn off any other: nobody can book it then, and its bookings stay.',
                        )}
                        confirmLabel={t('Delete resource')}
                        form={{ action: url, method: 'delete' }}
                    />
                )}
                <SaveErrors
                    errors={errors}
                    fields={{
                        name: t('the name'),
                        capacity: t('the places'),
                        min_people: t('the fewest people'),
                        max_people: t('the most people'),
                        timezone: t('the time zone'),
                    }}
                />

                {over.length > 0 && (
                    <Alert variant="warning">
                        <TriangleAlert aria-hidden="true" />
                        <AlertTitle>
                            {t('There is no room for all of these bookings')}
                        </AlertTitle>
                        <AlertDescription>
                            <p>
                                {t(
                                    'None was cancelled. Move some of them, or give it more places.',
                                )}
                            </p>
                            <ul className="list-disc pl-5">
                                {over.map((booking) => (
                                    <li key={booking.id}>
                                        <Link
                                            href={booking.url}
                                            className={textLink}
                                        >
                                            {nameOf(booking)}
                                        </Link>
                                        , {whenOf(booking)}, {partyOf(booking)}
                                    </li>
                                ))}
                            </ul>
                        </AlertDescription>
                    </Alert>
                )}

                {clashes.length > 0 && (
                    <Alert variant="destructive">
                        <TriangleAlert aria-hidden="true" />
                        <AlertTitle>{t('Taken twice')}</AlertTitle>
                        <AlertDescription>
                            <p>
                                {t(
                                    'These bookings are busy in another calendar too. Nothing was cancelled: move or cancel one of the two. If the other site only repeats what it read from here, open the booking and settle it.',
                                )}
                            </p>
                            <ul className="list-disc pl-5">
                                {clashes.map((clash) => (
                                    <li
                                        key={`${clash.booking.id} ${clash.place}`}
                                    >
                                        <Link
                                            href={clash.booking.url}
                                            className={textLink}
                                        >
                                            {nameOf(clash.booking)}
                                        </Link>
                                        ,{' '}
                                        {t(':when, and in :calendar :span', {
                                            when: whenOf(clash.booking),
                                            calendar: clash.calendar,
                                            span: spanOf(clash),
                                        })}
                                    </li>
                                ))}
                            </ul>
                            {clashes.length >= 100 && (
                                <p>{t('Only the first 100 are listed.')}</p>
                            )}
                        </AlertDescription>
                    </Alert>
                )}

                <form
                    id="resource"
                    noValidate
                    onSubmit={(event) => {
                        event.preventDefault();
                        save();
                    }}
                >
                    <Columns
                        aside={
                            <>
                                <SectionCard icon={Power} title={t('In use')}>
                                    <Tick
                                        checked={data.is_active}
                                        onChange={(is_active) =>
                                            form.setData({ ...data, is_active })
                                        }
                                    >
                                        {t('Can be booked')}
                                        <span className="block text-xs/5 text-muted-foreground">
                                            {t('When off, its bookings stay.')}
                                        </span>
                                    </Tick>
                                </SectionCard>
                                {resource && (
                                    <SectionCard
                                        icon={ConciergeBell}
                                        title={t('Offers')}
                                    >
                                        {resource.offers.length > 0 ? (
                                            <ul className="space-y-1 text-sm/6">
                                                {resource.offers.map(
                                                    ({ id, title }) => (
                                                        <li key={id}>
                                                            <Link
                                                                href={`/admin/booking/offers/${id}`}
                                                                className={
                                                                    textLink
                                                                }
                                                            >
                                                                {title}
                                                            </Link>
                                                        </li>
                                                    ),
                                                )}
                                            </ul>
                                        ) : (
                                            <p className="text-sm/6 text-muted-foreground">
                                                {tx(
                                                    'In no offer yet. Choose it in one of the <a>offers</a>.',
                                                    {
                                                        a: (words) => (
                                                            <Link
                                                                href="/admin/booking/offers"
                                                                className={
                                                                    textLink
                                                                }
                                                            >
                                                                {' '}
                                                                {words}{' '}
                                                            </Link>
                                                        ),
                                                    },
                                                )}
                                            </p>
                                        )}
                                    </SectionCard>
                                )}
                            </>
                        }
                    >
                        <SectionCard icon={FileText} title={t('What it is')}>
                            <div className="space-y-5">
                                {line(
                                    'name',
                                    t('Name'),
                                    t(
                                        'For you, such as Room 1, Table 4 or Anna.',
                                    ),
                                )}
                                <div className={grid.two}>
                                    {languages.map((tag) => (
                                        <FieldRow
                                            key={tag}
                                            id={`name-${tag}`}
                                            label={t(
                                                languages.length > 1
                                                    ? 'Name for visitors, :language'
                                                    : 'Name for visitors',
                                                { language: languageName(tag) },
                                            )}
                                            error={errors[`texts.${tag}.name`]}
                                        >
                                            {(control) => (
                                                <Input
                                                    {...control}
                                                    aria-describedby={[
                                                        control[
                                                            'aria-describedby'
                                                        ],
                                                        'names-hint',
                                                    ]
                                                        .filter(Boolean)
                                                        .join(' ')}
                                                    lang={tag}
                                                    maxLength={150}
                                                    value={data.texts[tag].name}
                                                    onChange={({ target }) =>
                                                        form.setData('texts', {
                                                            ...data.texts,
                                                            [tag]: {
                                                                name: target.value,
                                                            },
                                                        })
                                                    }
                                                />
                                            )}
                                        </FieldRow>
                                    ))}
                                </div>
                                <p
                                    id="names-hint"
                                    className="-mt-3 text-xs/5 text-muted-foreground"
                                >
                                    {t('Empty, visitors read the name above.')}
                                </p>
                                <Choice
                                    id="timezone"
                                    label={t('Time zone')}
                                    none={t('As in the settings, :zone', {
                                        zone: timezone,
                                    })}
                                    hint={t(
                                        'All resources of one offer must be in one time zone.',
                                    )}
                                    error={errors.timezone}
                                    value={data.timezone}
                                    options={zones(data.timezone)}
                                    onChange={(timezone) =>
                                        form.setData({ ...data, timezone })
                                    }
                                />
                            </div>
                        </SectionCard>

                        <SectionCard
                            icon={BedDouble}
                            title={t('Places and people')}
                        >
                            <div className="space-y-5">
                                <div className={grid.four}>
                                    {line(
                                        'capacity',
                                        t('Places at the same time'),
                                        t(
                                            '1 for a room or a table, 40 for a dining room with 40 seats.',
                                        ),
                                    )}
                                    {line('min_people', t('Fewest people'))}
                                    {line(
                                        'max_people',
                                        t('Most people'),
                                        t('Empty for no limit but the places.'),
                                    )}
                                </div>
                                {Number(data.capacity) > 1 && (
                                    <Choice
                                        id="shares"
                                        label={t('Who shares it')}
                                        value={data.shares}
                                        options={[
                                            [
                                                'any',
                                                t(
                                                    'Whoever comes, while there are places',
                                                ),
                                            ],
                                            [
                                                'same',
                                                t(
                                                    'Only who booked the same offer at the same time, as with a guide',
                                                ),
                                            ],
                                        ]}
                                        onChange={(shares) =>
                                            form.setData({
                                                ...data,
                                                shares: shares as
                                                    | 'any'
                                                    | 'same',
                                            })
                                        }
                                    />
                                )}
                            </div>
                        </SectionCard>

                        <Hours
                            of="resource"
                            zone={data.timezone || timezone}
                            rows={data.schedule}
                            errors={errors}
                            onChange={(schedule) =>
                                form.setData('schedule', schedule)
                            }
                        />
                    </Columns>
                </form>

                {calendars && <Calendars url={url} calendars={calendars} />}
            </Page>
        </>
    );
}

/** Also the present one, which the browser may not know. */
export const zones = (present: string): [string, string][] =>
    [
        ...new Set([
            ...(present ? [present] : []),
            'UTC',
            ...Intl.supportedValuesOf('timeZone'),
        ]),
    ].map((zone) => [zone, zone]);

Resource.layout = ({ resource }: ResourceProps) => ({
    breadcrumbs: [
        { title: t('Resources'), href: address },
        {
            title: resource?.name ?? t('New resource'),
            href: resource ? `${address}/${resource.id}` : address,
        },
    ],
});
