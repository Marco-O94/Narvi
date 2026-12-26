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
import {
    Choice,
    count,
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

const daysOf = ({ from_date, until_date }: Closing) =>
    from_date === until_date
        ? dateText(from_date!)
        : [
              from_date && dateText(from_date),
              until_date ? `to ${dateText(until_date)}` : 'on',
          ]
              .filter(Boolean)
              .join(' ');

export default function Closings({
    closings,
    state,
    counts,
    offers,
    resources,
    timezone,
}: ClosingsProps) {
    const { show, dialog } = useDialogs<'add'>();
    const add = (variant: 'default' | 'outline') => (
        <Button variant={variant} onClick={() => show('add')}>
            <Plus aria-hidden="true" />
            Add closing days
        </Button>
    );

    return (
        <>
            <Head title="Closing days" />

            <Page>
                <PageHeader
                    title="Closing days"
                    description="Holidays, works, the winter. Nobody can book on them, and what is booked already stays."
                    actions={add('default')}
                />
                <FormDialog
                    {...dialog('add')}
                    title="Add closing days"
                    description="They cancel no booking. The list says how many are on these days."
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
                        label="Closing days"
                        views={
                            <SectionNav
                                label="Views of the closing days"
                                value={state}
                                items={[
                                    {
                                        id: 'next',
                                        title: 'Now and to come',
                                        count: counts.next,
                                    },
                                    {
                                        id: 'past',
                                        title: 'Past',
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
                                    { title: 'Days', width: '34%' },
                                    { title: 'Closed', width: '26%' },
                                    { title: 'Booked on them', width: '24%' },
                                    { title: 'Actions', hidden: true },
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
                                        ? 'No closing days in the past'
                                        : 'No closing days'
                                }
                                action={state === 'next' && add('outline')}
                            >
                                {state === 'next' &&
                                    'What is open each week stands with the offers and the resources. Here are the exceptions.'}
                            </EmptyState>
                        )}
                    </ListCard>

                    <Pagination list={closings} label="Closing days" />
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
                    closing.opens && `${closing.opens} to ${closing.closes}`,
                    closing.note,
                ]
                    .filter(Boolean)
                    .join(', ')}
            />
            <DataCell>
                {closing.owner ?? 'Everything'}
                {closing.of !== 'site' && (
                    <span className="block text-xs/4 text-muted-foreground">
                        {closing.of === 'offer' ? 'Offer' : 'Resource'}
                    </span>
                )}
            </DataCell>
            <DataCell
                quiet={closing.bookings === 0}
                alert={closing.bookings > 0}
            >
                {closing.bookings === 0 ? (
                    'Nothing booked'
                ) : (
                    <Link href={closing.url} className={textLink}>
                        {count(closing.bookings, 'booking')}
                    </Link>
                )}
            </DataCell>
            <DataCell className="text-right max-lg:ml-auto">
                <Button
                    size="sm"
                    variant="outline"
                    aria-label={`Open again: ${days}`}
                    onClick={() => setOpening(true)}
                >
                    <Undo2 aria-hidden="true" />
                    Open again
                </Button>
                <ConfirmDialog
                    open={opening}
                    onOpenChange={setOpening}
                    title={`Open again on ${days}?`}
                    description="Visitors can book these days again, by the usual hours."
                    confirmLabel="Open again"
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
                label="What is closed"
                none="Everything"
                error={errors.offer_id ?? errors.resource_id}
                value={data.of}
                options={[
                    ...resources.map(({ id, name }): [string, string] => [
                        `resource ${id}`,
                        name,
                    ]),
                    ...offers.map(({ id, title }): [string, string] => [
                        `offer ${id}`,
                        `Offer: ${title}`,
                    ]),
                ]}
                onChange={(of) => form.setData({ ...data, of })}
            />
            <div className={grid.four}>
                {line('from_date', 'First day', 'date')}
                {line('until_date', 'Last day', 'date', 'Empty for one day.')}
            </div>
            <div className={grid.four}>
                {line('opens', 'Only from', 'time')}
                {line('closes', 'Until', 'time', 'Both empty: the whole day.')}
            </div>
            <p className="text-xs/5 text-muted-foreground">
                {data.of
                    ? `Times of the place, ${zone}.`
                    : `Times of each place. That of the settings is ${zone}.`}
            </p>
            {line(
                'note',
                'Note',
                undefined,
                'For you. Visitors do not see it.',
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
                        Cancel
                    </Button>
                </DialogClose>
                <Button disabled={form.processing}>Add closing days</Button>
            </DialogFooter>
        </form>
    );
}

Closings.layout = {
    breadcrumbs: [{ title: 'Closing days', href: address }],
};
