import { router } from '@inertiajs/react';
import {
    CalendarArrowDown,
    CalendarArrowUp,
    CalendarSync,
    Pencil,
    Plus,
    RefreshCw,
    Trash2,
    TriangleAlert,
} from 'lucide-react';
import { useRef, useState } from 'react';
import type { RefObject } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { CopyField } from '@/components/copy-field';
import {
    DataCell,
    DataTable,
    DataTableRow,
    NameCell,
    stacked,
} from '@/components/data-table';
import { EmptyState } from '@/components/empty-state';
import { FormDialog, useDialogs } from '@/components/form-dialog';
import { RelativeTime } from '@/components/relative-time';
import { RowMenu } from '@/components/row-menu';
import { SectionCard } from '@/components/section-card';
import { StatusBadge } from '@/components/status-badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { DialogClose, DialogFooter } from '@/components/ui/dialog';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { Spinner } from '@/components/ui/spinner';
import { Violations } from '@/components/violations';
import { useForm } from '@/hooks/use-form';
import { count, Line, otherErrors } from '@/pages/modules/booking/parts';

export type OtherCalendar = {
    id: number;
    name: string;
    /** The host of its address. The rest of it is a secret. */
    site: string;
    /** How many busy times it had when it was last read. */
    busy: number;
    read_at: string | null;
    /** Why it was not read the last time. */
    error: string | null;
    /** What of it was not read. */
    unread: string | null;
};

export type CalendarsProps = {
    mayChange: boolean;
    /** Of the own one. Null for who is no administrator. */
    address: string | null;
    /** How many others there can be. */
    most: number;
    read: OtherCalendar[];
};

/** The calendars of a resource: its own for other sites, and theirs that are read here. */
export function Calendars({
    url,
    calendars: { mayChange, address, most, read },
}: {
    /** Of the resource. */
    url: string;
    calendars: CalendarsProps;
}) {
    const { show, dialog } = useDialogs<'add' | 'renew'>();
    const heading = useRef<HTMLDivElement>(null);
    const canAdd = mayChange && read.length < most;
    const add = (
        <Button size="sm" variant="outline" onClick={() => show('add')}>
            <Plus aria-hidden="true" />
            Add calendar
        </Button>
    );

    return (
        <div
            id="calendars"
            ref={heading}
            tabIndex={-1}
            className="scroll-mt-24 space-y-6 outline-none"
        >
            <SectionCard
                icon={CalendarArrowDown}
                title="Busy on other sites"
                description="Is it also sold on Booking.com, Airbnb or another site? Add the iCal address that the site gives. What is busy there cannot be booked here. It is read every 15 minutes."
                action={canAdd && read.length > 0 && add}
                flush
            >
                {read.length > 0 ? (
                    <DataTable
                        className={`${stacked} max-lg:[&_tbody_tr>:first-child]:pl-0!`}
                        columns={[
                            { title: 'Calendar', width: '34%' },
                            { title: 'State', width: '30%' },
                            { title: 'Busy times', numeric: true },
                            { title: 'Last read' },
                            { title: 'Actions', hidden: true },
                        ]}
                    >
                        {read.map((calendar) => (
                            <CalendarRow
                                key={calendar.id}
                                url={`${url}/calendars/${calendar.id}`}
                                calendar={calendar}
                                mayChange={mayChange}
                                fallbackFocus={heading}
                            />
                        ))}
                    </DataTable>
                ) : (
                    <EmptyState
                        icon={CalendarSync}
                        title="No other calendar"
                        action={canAdd && add}
                    >
                        {mayChange
                            ? 'Without one, what another site sells can be booked here too.'
                            : 'An administrator can add the calendars of other sites.'}
                    </EmptyState>
                )}
            </SectionCard>

            <SectionCard
                icon={CalendarArrowUp}
                title="Its calendar for other sites"
                description="Give this address to each site that sells it too. It says when it is taken by a booking, somebody who is paying or a closing day, and never by whom."
            >
                <div className="space-y-5">
                    {address ? (
                        <div className="space-y-3">
                            <CopyField
                                label="Address of the calendar"
                                value={address}
                            />
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() => show('renew')}
                            >
                                <RefreshCw aria-hidden="true" />
                                Replace address
                            </Button>
                        </div>
                    ) : (
                        <p className="text-sm/6 text-muted-foreground">
                            Only administrators see the address.
                        </p>
                    )}
                    <Alert variant="warning">
                        <TriangleAlert aria-hidden="true" />
                        <AlertTitle>
                            It can still be sold twice within some hours
                        </AlertTitle>
                        <AlertDescription>
                            <p>
                                Each site reads this address when it wants to,
                                often only every few hours. Until then it sells
                                what was booked here. When that happens, the
                                booking gets a problem and you decide.
                            </p>
                            <p>
                                What is busy on one site is not passed on to the
                                others: connect them to each other too.
                            </p>
                        </AlertDescription>
                    </Alert>
                </div>
            </SectionCard>

            <FormDialog
                {...dialog('add')}
                title="Add calendar"
                description="On the other site, look for “export calendar” or “iCal”, and copy the address that it gives."
            >
                <CalendarForm
                    url={`${url}/calendars`}
                    onDone={() => show(null)}
                />
            </FormDialog>
            <ConfirmDialog
                {...dialog('renew')}
                title="Replace the address?"
                description="The present one stops at once. Each site that reads it needs the new one, and sells what is booked here until it has it."
                confirmLabel="Replace address"
                form={{ action: `${url}/address`, method: 'post' }}
            />
        </div>
    );
}

function CalendarRow({
    url,
    calendar,
    mayChange,
    fallbackFocus,
}: {
    url: string;
    calendar: OtherCalendar;
    mayChange: boolean;
    fallbackFocus: RefObject<HTMLDivElement | null>;
}) {
    const { show, dialog } = useDialogs<'edit' | 'delete'>();
    const [reading, setReading] = useState(false);
    const { name, site, busy, read_at, error, unread } = calendar;

    return (
        <DataTableRow>
            <NameCell title={name} meta={site} />
            <DataCell className="max-lg:basis-full">
                <StatusBadge
                    state={error ? 'error' : unread ? 'improve' : 'done'}
                >
                    {error ? 'Not read' : unread ? 'Read in part' : 'Read'}
                </StatusBadge>
                {(error ?? unread) && (
                    <span className="mt-1 block text-xs/5 text-muted-foreground">
                        {error
                            ? `${error}${read_at ? ' What was read before still counts.' : ''}`
                            : unread}
                    </span>
                )}
            </DataCell>
            <DataCell numeric>
                {busy}
                <span className="lg:hidden">
                    {busy === 1 ? ' busy time' : ' busy times'}
                </span>
            </DataCell>
            <DataCell quiet>
                <span className="lg:hidden">Read </span>
                {read_at ? <RelativeTime date={read_at} /> : 'never'}
            </DataCell>
            <DataCell className="px-2 text-right max-lg:ml-auto">
                {mayChange && (
                    <span className="inline-flex items-center gap-1">
                        <Button
                            size="sm"
                            variant="outline"
                            aria-label={`Read now: ${name}`}
                            disabled={reading}
                            onClick={() =>
                                router.post(
                                    `${url}/read`,
                                    {},
                                    {
                                        preserveScroll: true,
                                        onStart: () => setReading(true),
                                        onFinish: () => setReading(false),
                                    },
                                )
                            }
                        >
                            <RefreshCw aria-hidden="true" />
                            Read now
                        </Button>
                        <RowMenu label={`Actions for ${name}`}>
                            <DropdownMenuItem onSelect={() => show('edit')}>
                                <Pencil aria-hidden="true" />
                                Change
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                variant="destructive"
                                onSelect={() => show('delete')}
                            >
                                <Trash2 aria-hidden="true" />
                                Delete calendar
                            </DropdownMenuItem>
                        </RowMenu>
                    </span>
                )}
                <FormDialog
                    {...dialog('edit')}
                    title={`Change ${name}`}
                    description="The address is not shown. Leave it empty to keep it."
                >
                    <CalendarForm
                        url={url}
                        calendar={calendar}
                        onDone={() => show(null)}
                    />
                </FormDialog>
                <ConfirmDialog
                    {...dialog('delete')}
                    title={`Delete ${name}?`}
                    description={
                        busy === 0
                            ? 'It is not read any more.'
                            : `It is not read any more, and ${count(busy, 'busy time')} can be booked here again.`
                    }
                    confirmLabel="Delete calendar"
                    form={{ action: url, method: 'delete' }}
                    fallbackFocus={fallbackFocus}
                />
            </DataCell>
        </DataTableRow>
    );
}

function CalendarForm({
    url,
    calendar,
    onDone,
}: {
    url: string;
    /** Null to add one. */
    calendar?: OtherCalendar;
    onDone: () => void;
}) {
    const form = useForm({ name: calendar?.name ?? '', address: '' });
    const errors = form.errors as Record<string, string>;

    return (
        <form
            noValidate
            className="space-y-5"
            onSubmit={(event) => {
                event.preventDefault();
                form.submit(calendar ? 'put' : 'post', url, {
                    preserveScroll: true,
                    onSuccess: onDone,
                });
            }}
        >
            <Line
                id="calendar-name"
                label="Name"
                hint="For you, such as Booking.com."
                required
                maxLength={100}
                error={errors.name}
                value={form.data.name}
                onChange={(name) => form.setData('name', name)}
            />
            <Line
                id="calendar-address"
                label={calendar ? 'New address' : 'Address'}
                hint={
                    calendar
                        ? calendar.site
                            ? `The present one is on ${calendar.site}.`
                            : 'The present one cannot be read any more.'
                        : 'It begins with https:// and mostly ends with .ics. Whoever has it can read that calendar, so only administrators can change it, and it is not shown again.'
                }
                required={!calendar}
                autoComplete="off"
                spellCheck={false}
                error={errors.address}
                value={form.data.address}
                onChange={(address) => form.setData('address', address)}
            />
            <Violations errors={otherErrors(errors, ['name', 'address'])} />
            <DialogFooter>
                <DialogClose asChild>
                    <Button type="button" variant="outline">
                        Cancel
                    </Button>
                </DialogClose>
                <Button disabled={form.processing}>
                    {form.processing && <Spinner />}
                    {form.processing
                        ? 'Reading it'
                        : calendar
                          ? 'Save calendar'
                          : 'Add calendar'}
                </Button>
            </DialogFooter>
        </form>
    );
}
