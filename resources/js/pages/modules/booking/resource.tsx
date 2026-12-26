import { Head, Link } from '@inertiajs/react';
import {
    BedDouble,
    Clock,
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
            <Head title={resource?.name ?? 'New resource'} />
            {leaveDialog}

            <Page>
                <PageHeader
                    sticky
                    title={resource?.name ?? 'New resource'}
                    description={
                        resource ? undefined : 'A room, a table, a person.'
                    }
                    status={
                        resource &&
                        !resource.is_active && (
                            <StatusBadge state="off">Off</StatusBadge>
                        )
                    }
                    actions={
                        <>
                            {resource && (
                                <RowMenu
                                    label={`More actions for ${resource.name}`}
                                    boxed
                                >
                                    {calendars &&
                                    !calendars.mayChange &&
                                    calendars.read.length > 0 ? (
                                        <DropdownMenuItem disabled>
                                            <Trash2 aria-hidden="true" />
                                            Delete: it has calendars, so ask an
                                            administrator
                                        </DropdownMenuItem>
                                    ) : (
                                        <DropdownMenuItem
                                            variant="destructive"
                                            onSelect={() => setDeleting(true)}
                                        >
                                            <Trash2 aria-hidden="true" />
                                            Delete resource
                                        </DropdownMenuItem>
                                    )}
                                </RowMenu>
                            )}
                            <Button form="resource" disabled={form.processing}>
                                Save
                            </Button>
                        </>
                    }
                />
                {resource && (
                    <ConfirmDialog
                        open={deleting}
                        onOpenChange={setDeleting}
                        title={`Delete ${resource.name}?`}
                        description="Only one that no booking ever had can be deleted. Turn off any other: nobody can book it then, and its bookings stay."
                        confirmLabel="Delete resource"
                        form={{ action: url, method: 'delete' }}
                    />
                )}
                <SaveErrors
                    errors={errors}
                    fields={{
                        name: 'the name',
                        capacity: 'the places',
                        min_people: 'the fewest people',
                        max_people: 'the most people',
                        timezone: 'the time zone',
                    }}
                />

                {over.length > 0 && (
                    <Alert variant="warning">
                        <TriangleAlert aria-hidden="true" />
                        <AlertTitle>
                            There is no room for all of these bookings
                        </AlertTitle>
                        <AlertDescription>
                            <p>
                                None was cancelled. Move some of them, or give
                                it more places.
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
                        <AlertTitle>Taken twice</AlertTitle>
                        <AlertDescription>
                            <p>
                                These bookings are busy in another calendar too.
                                Nothing was cancelled: move or cancel one of the
                                two. If the other site only repeats what it read
                                from here, open the booking and settle it.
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
                                        , {whenOf(clash.booking)}, and in{' '}
                                        {clash.calendar} {spanOf(clash)}
                                    </li>
                                ))}
                            </ul>
                            {clashes.length >= 100 && (
                                <p>Only the first 100 are listed.</p>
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
                                <SectionCard icon={Power} title="In use">
                                    <Tick
                                        checked={data.is_active}
                                        onChange={(is_active) =>
                                            form.setData({ ...data, is_active })
                                        }
                                    >
                                        It can be booked
                                        <span className="block text-xs/5 text-muted-foreground">
                                            Off, nobody can book it, and its
                                            bookings stay. For some days only,
                                            use{' '}
                                            <Link
                                                href="/admin/booking/closings"
                                                className={textLink}
                                            >
                                                Closing days
                                            </Link>
                                            .
                                        </span>
                                    </Tick>
                                </SectionCard>
                                {resource && (
                                    <SectionCard
                                        icon={ConciergeBell}
                                        title="Serves"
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
                                                No offer yet. Choose it in the{' '}
                                                <Link
                                                    href="/admin/booking/offers"
                                                    className={textLink}
                                                >
                                                    offers
                                                </Link>{' '}
                                                that it serves.
                                            </p>
                                        )}
                                    </SectionCard>
                                )}
                                <SectionCard icon={Clock} title="Time zone">
                                    <Choice
                                        id="timezone"
                                        label="Where it is"
                                        none={`As in the settings, ${timezone}`}
                                        hint="All that serves one offer must be in one time zone."
                                        error={errors.timezone}
                                        value={data.timezone}
                                        options={zones(data.timezone)}
                                        onChange={(timezone) =>
                                            form.setData({ ...data, timezone })
                                        }
                                    />
                                </SectionCard>
                            </>
                        }
                    >
                        <SectionCard icon={FileText} title="What it is">
                            <div className="space-y-5">
                                {line(
                                    'name',
                                    'Name',
                                    'For you, such as Room 1, Table 4 or Anna.',
                                )}
                                <div className={grid.two}>
                                    {languages.map((tag) => (
                                        <FieldRow
                                            key={tag}
                                            id={`name-${tag}`}
                                            label={`Name for visitors${languages.length > 1 ? `, ${languageName(tag)}` : ''}`}
                                            hint="Read where they choose it. Empty, they read the name above."
                                            error={errors[`texts.${tag}.name`]}
                                        >
                                            {(control) => (
                                                <Input
                                                    {...control}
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
                            </div>
                        </SectionCard>

                        <SectionCard icon={BedDouble} title="Room">
                            <div className="space-y-5">
                                <div className={grid.four}>
                                    {line(
                                        'capacity',
                                        'Places at the same time',
                                        '1 for a room or a table, 40 for a dining room with 40 seats.',
                                    )}
                                    {line('min_people', 'Fewest people')}
                                    {line(
                                        'max_people',
                                        'Most people',
                                        'Empty for no limit but the places.',
                                    )}
                                </div>
                                {Number(data.capacity) > 1 && (
                                    <Choice
                                        id="shares"
                                        label="Who shares it"
                                        value={data.shares}
                                        options={[
                                            [
                                                'any',
                                                'Whoever comes, while there are places',
                                            ],
                                            [
                                                'same',
                                                'Only who booked the same offer at the same time, as with a guide',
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
        { title: 'Resources', href: address },
        {
            title: resource?.name ?? 'New resource',
            href: resource ? `${address}/${resource.id}` : address,
        },
    ],
});
