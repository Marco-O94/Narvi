import { Head, Link, router } from '@inertiajs/react';
import { CalendarOff, Plus, Undo2 } from 'lucide-react';
import { useState } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import {
    DataCell,
    DataTable,
    DataTableRow,
    ListCard,
    NameCell,
    stacked,
} from '@/components/data-table';
import { EmptyState } from '@/components/empty-state';
import { FormDialog, useDialogs } from '@/components/form-dialog';
import { Page, PageHeader } from '@/components/page';
import { Pagination } from '@/components/pagination';
import { SectionNav } from '@/components/section-nav';
import { Button } from '@/components/ui/button';
import { DialogClose, DialogFooter } from '@/components/ui/dialog';
import { Violations } from '@/components/violations';
import { useForm } from '@/hooks/use-form';
import { t, tn } from '@/lib/t';
import {
    Choice,
    dateText,
    grid,
    Line,
    otherErrors,
    textLink,
} from '@/pages/modules/booking/parts';
import type { Paginated } from '@/types';

export type Closing = {
    id: number;
    from_date: string | null;
    until_date: string | null;
    opens: string | null;
    closes: string | null;
    note: string | null;
    of: 'site' | 'offer' | 'resource';
    owner: string | null;
    /** To come, on these days. */
    bookings: number;
    /** The list of them. */
    url: string;
};

export type ClosingsProps = {
    closings: Paginated<Closing>;
    state: 'next' | 'past';
    counts: Record<string, number>;
    offers: { id: number; title: string; timezone: string }[];
    resources: { id: number; name: string; timezone: string }[];
    /** That of the settings. */
    timezone: string;
};

const address = '/admin/booking/closings';

const daysOf = ({ from_date, until_date }: Closing) => {
    if (from_date && until_date) {
        return from_date === until_date
            ? dateText(from_date)
            : t(':from to :until', {
                  from: dateText(from_date),
                  until: dateText(until_date),
              });
    }

    return until_date
        ? t('to :day', { day: dateText(until_date) })
        : t(':day on', { day: dateText(from_date!) });
};

export default function Closings({
    closings,
    state,
    counts,
    offers,
    resources,
    timezone,
}: ClosingsProps) {
    const { show, dialog } = useDialogs<'add'>();
    const add = (
        <Button onClick={() => show('add')}>
            <Plus aria-hidden="true" />
            {t('Add closing days')}
        </Button>
    );

    return (
        <>
            <Head title={t('Closing days')} />

            <Page>
                <PageHeader title={t('Closing days')} actions={add} />
                <FormDialog
                    {...dialog('add')}
                    title={t('Add closing days')}
                    description={t('Bookings already made on these days stay.')}
                >
                    <ClosingForm
                        timezone={timezone}
                        offers={offers}
                        resources={resources}
                        onDone={() => show(null)}
                    />
                </FormDialog>

                <div className="space-y-4">
                    <ListCard
                        label={t('Closing days')}
                        views={
                            <SectionNav
                                label={t('Views of the closing days')}
                                value={state}
                                items={[
                                    {
                                        id: 'next',
                                        title: t('Now and to come'),
                                        count: counts.next,
                                    },
                                    {
                                        id: 'past',
                                        title: t('Past', {}, 'days'),
                                        count: counts.past,
                                    },
                                ]}
                                onSelect={(state) =>
                                    router.get(
                                        address,
                                        { state },
                                        {
                                            preserveScroll: true,
                                            preserveState: true,
                                        },
                                    )
                                }
                            />
                        }
                    >
                        {closings.data.length > 0 ? (
                            <DataTable
                                className={stacked}
                                columns={[
                                    { title: t('Days'), width: '34%' },
                                    { title: t('Closed'), width: '26%' },
                                    {
                                        title: t('Booked on them'),
                                        width: '24%',
                                    },
                                    { title: t('Actions'), hidden: true },
                                ]}
                            >
                                {closings.data.map((closing) => (
                                    <ClosingRow
                                        key={closing.id}
                                        closing={closing}
                                    />
                                ))}
                            </DataTable>
                        ) : (
                            <EmptyState
                                icon={CalendarOff}
                                title={
                                    state === 'past'
                                        ? t('No closing days in the past')
                                        : t('No closing days')
                                }
                            >
                                {state === 'next' &&
                                    t(
                                        'Add holidays and other days on which nobody can book.',
                                    )}
                            </EmptyState>
                        )}
                    </ListCard>

                    <Pagination list={closings} label={t('Closing days')} />
                </div>
            </Page>
        </>
    );
}

function ClosingRow({ closing }: { closing: Closing }) {
    const [opening, setOpening] = useState(false);
    const days = daysOf(closing);

    return (
        <DataTableRow>
            <NameCell
                title={days}
                meta={[
                    closing.opens &&
                        t(':from to :until', {
                            from: closing.opens,
                            until: closing.closes ?? '',
                        }),
                    closing.note,
                ]
                    .filter(Boolean)
                    .join(', ')}
            />
            <DataCell>
                {closing.owner ?? t('Everything')}
                {closing.of !== 'site' && (
                    <span className="block text-xs/4 text-muted-foreground">
                        {closing.of === 'offer' ? t('Offer') : t('Resource')}
                    </span>
                )}
            </DataCell>
            <DataCell
                quiet={closing.bookings === 0}
                alert={closing.bookings > 0}
            >
                {closing.bookings === 0 ? (
                    t('Nothing booked')
                ) : (
                    <Link href={closing.url} className={textLink}>
                        {tn(':count booking|:count bookings', closing.bookings)}
                    </Link>
                )}
            </DataCell>
            <DataCell className="text-right max-lg:ml-auto">
                <Button
                    size="sm"
                    variant="outline"
                    aria-label={t('Open again: :days', { days })}
                    onClick={() => setOpening(true)}
                >
                    <Undo2 aria-hidden="true" />
                    {t('Open again')}
                </Button>
                <ConfirmDialog
                    open={opening}
                    onOpenChange={setOpening}
                    title={t('Open again on :days?', { days })}
                    description={t(
                        'Visitors can book these days again, by the usual hours.',
                    )}
                    confirmLabel={t('Open again')}
                    tone="default"
                    form={{
                        action: `${address}/${closing.id}`,
                        method: 'delete',
                    }}
                />
            </DataCell>
        </DataTableRow>
    );
}

function ClosingForm({
    offers,
    resources,
    timezone,
    onDone,
}: Pick<ClosingsProps, 'offers' | 'resources' | 'timezone'> & {
    onDone: () => void;
}) {
    const form = useForm({
        /** "offer 3", "resource 4", or empty for everything. */
        of: '',
        from_date: '',
        until_date: '',
        opens: '',
        closes: '',
        note: '',
    });
    const { data } = form;
    const errors = form.errors as Record<string, string>;
    const zone =
        [
            ...resources.map((one) => ({ ...one, of: `resource ${one.id}` })),
            ...offers.map((one) => ({ ...one, of: `offer ${one.id}` })),
        ].find(({ of }) => of === data.of)?.timezone ?? timezone;
    const line = (
        name: Exclude<keyof typeof data, 'of'>,
        label: string,
        type?: string,
        hint?: string,
    ) => (
        <Line
            id={name}
            label={label}
            type={type}
            hint={hint}
            error={errors[name]}
            value={data[name]}
            onChange={(value) => form.setData({ ...data, [name]: value })}
        />
    );

    return (
        <form
            noValidate
            className="space-y-5"
            onSubmit={(event) => {
                event.preventDefault();
                form.transform(({ of, ...data }) => {
                    const [kind, id] = of.split(' ');

                    return {
                        ...data,
                        // One day is written once.
                        until_date: data.until_date || data.from_date,
                        ...(kind && { [`${kind}_id`]: Number(id) }),
                    };
                });
                form.post(address, { preserveScroll: true, onSuccess: onDone });
            }}
        >
            <Choice
                id="of"
                label={t('What is closed')}
                none={t('Everything')}
                error={errors.offer_id ?? errors.resource_id}
                value={data.of}
                options={[
                    ...resources.map(({ id, name }): [string, string] => [
                        `resource ${id}`,
                        name,
                    ]),
                    ...offers.map(({ id, title }): [string, string] => [
                        `offer ${id}`,
                        t('Offer: :title', { title }),
                    ]),
                ]}
                onChange={(of) => form.setData({ ...data, of })}
            />
            <div className={grid.four}>
                {line('from_date', t('First day'), 'date')}
                {line(
                    'until_date',
                    t('Last day'),
                    'date',
                    t('Empty for one day.'),
                )}
            </div>
            <div className={grid.four}>
                {line('opens', t('Only from'), 'time')}
                {line(
                    'closes',
                    t('Until', {}, 'time'),
                    'time',
                    t('Both empty: the whole day.'),
                )}
            </div>
            <p className="text-xs/5 text-muted-foreground">
                {data.of
                    ? t('Times in :zone.', { zone })
                    : t(
                          'Times in the time zone of each resource. That of the settings is :zone.',
                          { zone },
                      )}
            </p>
            {line(
                'note',
                t('Note'),
                undefined,
                t('For you. Visitors do not see it.'),
            )}
            <Violations
                errors={otherErrors(errors, [
                    'offer_id',
                    'resource_id',
                    ...Object.keys(data),
                ])}
            />
            <DialogFooter>
                <DialogClose asChild>
                    <Button type="button" variant="outline">
                        {t('Cancel')}
                    </Button>
                </DialogClose>
                <Button disabled={form.processing}>
                    {t('Add closing days')}
                </Button>
            </DialogFooter>
        </form>
    );
}

Closings.layout = () => ({
    breadcrumbs: [{ title: t('Closing days'), href: address }],
});
