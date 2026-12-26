import { router } from '@inertiajs/react';
import {
    CalendarArrowDown,
    CalendarArrowUp,
    CalendarSync,
    Pencil,
    Plus,
    RefreshCw,
    Trash2,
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
import { Button } from '@/components/ui/button';
import { DialogClose, DialogFooter } from '@/components/ui/dialog';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { Spinner } from '@/components/ui/spinner';
import { Violations } from '@/components/violations';
import { useForm } from '@/hooks/use-form';
import { t, tn, tx } from '@/lib/t';
import { Line, otherErrors } from '@/pages/modules/booking/parts';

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
            {t('Add calendar')}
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
                title={t('Busy on other sites')}
                description={t(
                    'What is busy on Booking.com, Airbnb or another site cannot be booked here. It is read every 15 minutes.',
                )}
                action={canAdd && read.length > 0 && add}
                flush
            >
                {read.length > 0 ? (
                    <DataTable
                        className={`${stacked} max-lg:[&_tbody_tr>:first-child]:pl-0!`}
                        columns={[
                            { title: t('Calendar'), width: '34%' },
                            { title: t('State'), width: '42%' },
                            { title: t('Actions'), hidden: true },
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
                        title={t('No other calendar')}
                        action={canAdd && add}
                    >
                        {mayChange
                            ? t(
                                  'Without one, what another site sells can be booked here too.',
                              )
                            : t(
                                  'An administrator can add the calendars of other sites.',
                              )}
                    </EmptyState>
                )}
            </SectionCard>

            <SectionCard
                icon={CalendarArrowUp}
                title={t('Its calendar for other sites')}
                description={t(
                    'Give this address to each site that sells it too. It says when it is taken, and never by whom.',
                )}
            >
                {address ? (
                    <div className="space-y-3">
                        <CopyField
                            label={t('Address of the calendar')}
                            value={address}
                        />
                        <Button
                            size="sm"
                            variant="outline"
                            onClick={() => show('renew')}
                        >
                            <RefreshCw aria-hidden="true" />
                            {t('Replace address')}
                        </Button>
                        <div className="max-w-[72ch] space-y-1 text-sm/6 text-muted-foreground">
                            <p>
                                {t(
                                    'Other sites read this address only every few hours, so a booking made here can still be sold twice. The booking then gets a problem, and you decide.',
                                )}
                            </p>
                            <p>
                                {t(
                                    'Connect the other sites to each other too: nothing is passed on from one to the next.',
                                )}
                            </p>
                        </div>
                    </div>
                ) : (
                    <p className="text-sm/6 text-muted-foreground">
                        {t('Only administrators see the address.')}
                    </p>
                )}
            </SectionCard>

            <FormDialog
                {...dialog('add')}
                title={t('Add calendar')}
                description={t(
                    'On the other site, look for “export calendar” or “iCal”, and copy the address that it gives.',
                )}
            >
                <CalendarForm
                    url={`${url}/calendars`}
                    onDone={() => show(null)}
                />
            </FormDialog>
            <ConfirmDialog
                {...dialog('renew')}
                title={t('Replace the address?')}
                description={t(
                    'The present one stops at once. Each site that reads it needs the new one, and sells what is booked here until it has it.',
                )}
                confirmLabel={t('Replace address')}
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
                {error || unread ? (
                    <>
                        <StatusBadge state={error ? 'error' : 'improve'}>
                            {error ? t('Not read') : t('Read in part')}
                        </StatusBadge>
                        <span className="mt-1 block text-xs/5 text-muted-foreground">
                            {error ?? unread}
                            {error && read_at && (
                                <>
                                    {' '}
                                    {tx('What was read :time still counts.', {
                                        time: <RelativeTime date={read_at} />,
                                    })}
                                </>
                            )}
                        </span>
                    </>
                ) : read_at ? (
                    tx('Read :time', { time: <RelativeTime date={read_at} /> })
                ) : (
                    t('Not read yet')
                )}
            </DataCell>
            <DataCell className="px-2 text-right max-lg:ml-auto">
                {mayChange && (
                    <span className="inline-flex items-center gap-1">
                        <Button
                            size="sm"
                            variant="outline"
                            aria-label={t('Read now: :name', { name })}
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
                            {t('Read now')}
                        </Button>
                        <RowMenu label={t('Actions for :name', { name })}>
                            <DropdownMenuItem onSelect={() => show('edit')}>
                                <Pencil aria-hidden="true" />
                                {t('Change')}
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                variant="destructive"
                                onSelect={() => show('delete')}
                            >
                                <Trash2 aria-hidden="true" />
                                {t('Delete calendar')}
                            </DropdownMenuItem>
                        </RowMenu>
                    </span>
                )}
                <FormDialog
                    {...dialog('edit')}
                    title={t('Change :name', { name })}
                    description={t(
                        'The address is not shown. Leave it empty to keep it.',
                    )}
                >
                    <CalendarForm
                        url={url}
                        calendar={calendar}
                        onDone={() => show(null)}
                    />
                </FormDialog>
                <ConfirmDialog
                    {...dialog('delete')}
                    title={t('Delete :name?', { name })}
                    description={
                        busy === 0
                            ? t('It is not read any more.')
                            : tn(
                                  'It is not read any more, and :count busy time can be booked here again.|It is not read any more, and :count busy times can be booked here again.',
                                  busy,
                              )
                    }
                    confirmLabel={t('Delete calendar')}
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
                label={t('Name')}
                hint={t('For you, such as Booking.com.')}
                required
                maxLength={100}
                error={errors.name}
                value={form.data.name}
                onChange={(name) => form.setData('name', name)}
            />
            <Line
                id="calendar-address"
                label={calendar ? t('New address') : t('Address')}
                hint={
                    calendar
                        ? calendar.site
                            ? t('The present one is on :site.', {
                                  site: calendar.site,
                              })
                            : t('The present one cannot be read any more.')
                        : t(
                              'It begins with https:// and mostly ends with .ics. Whoever has it can read that calendar, so only administrators can change it, and it is not shown again.',
                          )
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
                        {t('Cancel')}
                    </Button>
                </DialogClose>
                <Button disabled={form.processing}>
                    {form.processing && <Spinner />}
                    {form.processing
                        ? t('Reading it')
                        : calendar
                          ? t('Save calendar')
                          : t('Add calendar')}
                </Button>
            </DialogFooter>
        </form>
    );
}
