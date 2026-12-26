import { Head, Link } from '@inertiajs/react';
import { Pencil, Store, Trash2, Truck } from 'lucide-react';
import { useRef } from 'react';
import type { ReactNode, RefObject } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import {
    DataCell,
    DataTable,
    DataTableRow,
    NameCell,
} from '@/components/data-table';
import { EmptyState } from '@/components/empty-state';
import { FieldRow } from '@/components/field-row';
import { Form } from '@/components/form';
import InputError from '@/components/input-error';
import { Page, PageHeader } from '@/components/page';
import { RowMenu } from '@/components/row-menu';
import { SectionCard } from '@/components/section-card';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { DialogClose, DialogFooter } from '@/components/ui/dialog';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { languageName } from '@/lib/language';
import { digitsOf, typed, written } from '@/pages/modules/shop/amounts';
import { FormDialog, useDialogs } from '@/components/form-dialog';

type Way = {
    id: number;
    kind: 'delivery' | 'pickup';
    names: Record<string, string>;
    price: number;
    free_from: number | null;
    days_min: number | null;
    days_max: number | null;
    place: string | null;
    is_active: boolean;
    url: string;
};

type Zone = {
    id: number;
    name: string;
    countries: string[];
    ways: Way[];
    url: string;
};

type Country = { code: string; name: string };

export type DeliveryProps = {
    zones: Zone[];
    pickups: Way[];
    /** Where the shop may send. Empty until it says in which country it is. */
    countries: Country[];
    /** That of the site first. */
    languages: string[];
    currency: string;
};

const address = '/admin/shop/delivery';

export default function Delivery({
    zones,
    pickups,
    countries,
    languages,
    currency,
}: DeliveryProps) {
    const add = useRef<HTMLButtonElement>(null);
    const names = Object.fromEntries(
        countries.map(({ code, name }) => [code, name]),
    );
    const { show, dialog } = useDialogs<'zone' | 'pickup'>();
    const rows = (ways: Way[]) => (
        <Ways
            ways={ways}
            languages={languages}
            currency={currency}
            addButton={add}
        />
    );

    return (
        <>
            <Head title="Delivery" />

            <Page>
                <PageHeader
                    title="Delivery"
                    description="Where you send, how, and what it costs. Prices are with VAT, and the delivery follows the rate of the articles."
                    actions={
                        countries.length > 0 && (
                            <Button ref={add} onClick={() => show('zone')}>
                                Add zone
                            </Button>
                        )
                    }
                />

                {countries.length === 0 ? (
                    <EmptyState
                        icon={Truck}
                        title="Say first in which country the shop is"
                        action={
                            <Button variant="outline" asChild>
                                <Link href="/admin/shop/selling">
                                    Open Selling
                                </Link>
                            </Button>
                        }
                    >
                        The country of the seller decides where you can send. It
                        is under Selling.
                    </EmptyState>
                ) : (
                    <div className="space-y-6">
                        {zones.map((zone) => (
                            <ZoneCard
                                key={zone.id}
                                zone={zone}
                                names={names}
                                countries={countries}
                                languages={languages}
                                currency={currency}
                                addButton={add}
                            >
                                {rows(zone.ways)}
                            </ZoneCard>
                        ))}

                        <SectionCard
                            icon={Store}
                            title="Pickup at the shop"
                            description="Free, and with the VAT of your country, also for who lives elsewhere."
                            flush={pickups.length > 0}
                            action={
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() => show('pickup')}
                                >
                                    Add pickup
                                </Button>
                            }
                        >
                            {pickups.length > 0 && rows(pickups)}
                        </SectionCard>
                    </div>
                )}
            </Page>

            <ZoneDialog countries={countries} {...dialog('zone')} />
            <WayDialog
                kind="pickup"
                languages={languages}
                currency={currency}
                {...dialog('pickup')}
            />
        </>
    );
}

function ZoneCard({
    zone,
    names,
    countries,
    languages,
    currency,
    addButton,
    children,
}: {
    zone: Zone;
    /** Of the countries, by code. */
    names: Record<string, string>;
    countries: Country[];
    languages: string[];
    currency: string;
    addButton: RefObject<HTMLButtonElement | null>;
    /** Its ways. */
    children: ReactNode;
}) {
    const { show, dialog } = useDialogs<'way' | 'edit' | 'delete'>();

    return (
        <SectionCard
            icon={Truck}
            title={zone.name}
            description={zone.countries
                .map((code) => names[code] ?? code)
                .join(', ')}
            flush={zone.ways.length > 0}
            action={
                <div className="flex items-center gap-2">
                    <Button
                        size="sm"
                        variant="outline"
                        aria-label={`Add a way to ${zone.name}`}
                        onClick={() => show('way')}
                    >
                        Add way
                    </Button>
                    <RowMenu label={`Actions for the zone ${zone.name}`}>
                        <DropdownMenuItem onSelect={() => show('edit')}>
                            <Pencil aria-hidden="true" />
                            Edit zone
                        </DropdownMenuItem>
                        <DropdownMenuItem
                            variant="destructive"
                            onSelect={() => show('delete')}
                        >
                            <Trash2 aria-hidden="true" />
                            Delete zone
                        </DropdownMenuItem>
                    </RowMenu>
                    <WayDialog
                        kind="delivery"
                        zone={zone.id}
                        languages={languages}
                        currency={currency}
                        {...dialog('way')}
                    />
                    <ZoneDialog
                        zone={zone}
                        countries={countries}
                        {...dialog('edit')}
                    />
                    <ConfirmDialog
                        {...dialog('delete')}
                        title={`Delete the zone ${zone.name}?`}
                        description="Its ways go with it, and nobody there can order any more. The orders keep what they have."
                        confirmLabel="Delete zone"
                        form={{ action: zone.url, method: 'delete' }}
                        fallbackFocus={addButton}
                    />
                </div>
            }
        >
            {zone.ways.length > 0 ? (
                children
            ) : (
                <p className="text-sm/6 text-muted-foreground">
                    No way yet, so nobody there can order.
                </p>
            )}
        </SectionCard>
    );
}

function Ways({
    ways,
    ...others
}: {
    ways: Way[];
    languages: string[];
    currency: string;
    addButton: RefObject<HTMLButtonElement | null>;
}) {
    const isPickup = ways.every(({ kind }) => kind === 'pickup');

    return (
        <DataTable
            className={isPickup ? 'min-w-0' : 'min-w-150'}
            columns={[
                { title: isPickup ? 'Pickup' : 'Way', width: '36%' },
                ...(isPickup
                    ? []
                    : [
                          {
                              title: `Price, ${others.currency}`,
                              width: '16%',
                              numeric: true,
                          },
                          {
                              title: `Free from, ${others.currency}`,
                              width: '18%',
                              numeric: true,
                          },
                      ]),
                { title: 'Days', width: '12%' },
                { title: 'State', width: '12%' },
                { title: 'Actions', width: '6%', hidden: true },
            ]}
        >
            {ways.map((way) => (
                <WayRow key={way.id} way={way} {...others} />
            ))}
        </DataTable>
    );
}

function WayRow({
    way,
    languages,
    currency,
    addButton,
}: {
    way: Way;
    languages: string[];
    currency: string;
    addButton: RefObject<HTMLButtonElement | null>;
}) {
    const { show, dialog } = useDialogs<'edit' | 'delete'>();
    const name = way.names[languages[0]] ?? '';
    const digits = digitsOf(currency);

    return (
        <DataTableRow>
            <NameCell
                title={
                    <button
                        type="button"
                        className="text-left"
                        onClick={() => show('edit')}
                    >
                        {name}
                    </button>
                }
                meta={way.place?.replaceAll('\n', ', ')}
            />
            {way.kind === 'delivery' && (
                <>
                    <DataCell numeric>{written(way.price, digits)}</DataCell>
                    <DataCell numeric quiet={way.free_from === null}>
                        {way.free_from === null
                            ? 'Never'
                            : written(way.free_from, digits)}
                    </DataCell>
                </>
            )}
            <DataCell quiet={way.days_max === null}>
                {way.days_max === null
                    ? 'Not said'
                    : [
                          ...new Set([
                              way.days_min ?? way.days_max,
                              way.days_max,
                          ]),
                      ].join(' to ')}
            </DataCell>
            <DataCell>
                <StatusBadge state={way.is_active ? 'done' : 'off'}>
                    {way.is_active ? 'On' : 'Off'}
                </StatusBadge>
            </DataCell>
            <DataCell className="px-2">
                <RowMenu label={`Actions for ${name}`}>
                    <DropdownMenuItem onSelect={() => show('edit')}>
                        <Pencil aria-hidden="true" />
                        Edit
                    </DropdownMenuItem>
                    <DropdownMenuItem
                        variant="destructive"
                        onSelect={() => show('delete')}
                    >
                        <Trash2 aria-hidden="true" />
                        Delete
                    </DropdownMenuItem>
                </RowMenu>
                <WayDialog
                    way={way}
                    kind={way.kind}
                    languages={languages}
                    currency={currency}
                    {...dialog('edit')}
                />
                <ConfirmDialog
                    {...dialog('delete')}
                    title={`Delete ${name}?`}
                    description="Nobody can choose it any more. The orders keep what they have."
                    confirmLabel="Delete"
                    form={{ action: way.url, method: 'delete' }}
                    fallbackFocus={addButton}
                />
            </DataCell>
        </DataTableRow>
    );
}

function ZoneDialog({
    zone,
    countries,
    ...dialog
}: {
    zone?: Zone;
    countries: Country[];
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    return (
        <FormDialog
            {...dialog}
            title={zone ? `Edit ${zone.name}` : 'Add a zone'}
            description="Countries to which the delivery costs the same. Each is in one zone at most."
        >
            <Form
                action={zone?.url ?? '/admin/shop/zones'}
                method={zone ? 'put' : 'post'}
                options={{ preserveScroll: true }}
                transform={(data) => ({ countries: [], ...data })}
                onSuccess={() => dialog.onOpenChange(false)}
                noValidate
                className="space-y-5"
            >
                {({ processing, errors }) => (
                    <>
                        <FieldRow
                            id="name"
                            label="Name"
                            hint="Only you see it."
                            required
                            error={errors.name}
                        >
                            {(control) => (
                                <Input
                                    {...control}
                                    name="name"
                                    maxLength={100}
                                    defaultValue={zone?.name}
                                />
                            )}
                        </FieldRow>
                        <fieldset
                            aria-describedby={
                                errors.countries ? 'countries-error' : undefined
                            }
                        >
                            <legend className="mb-2 text-sm font-medium">
                                Countries
                            </legend>
                            <div className="grid max-h-60 gap-x-4 gap-y-3 overflow-auto rounded-md border p-3 sm:grid-cols-2">
                                {countries.map(({ code, name }) => (
                                    <div
                                        key={code}
                                        className="flex items-center gap-2"
                                    >
                                        <Checkbox
                                            id={`country-${code}`}
                                            name="countries[]"
                                            value={code}
                                            defaultChecked={zone?.countries.includes(
                                                code,
                                            )}
                                        />
                                        <Label htmlFor={`country-${code}`}>
                                            {name}
                                        </Label>
                                    </div>
                                ))}
                            </div>
                            <InputError
                                id="countries-error"
                                message={errors.countries}
                                className="mt-2"
                            />
                        </fieldset>
                        <Buttons
                            processing={processing}
                            label={zone ? 'Save' : 'Add zone'}
                        />
                    </>
                )}
            </Form>
        </FormDialog>
    );
}

function WayDialog({
    way,
    kind,
    zone,
    languages,
    currency,
    ...dialog
}: {
    way?: Way;
    kind: Way['kind'];
    zone?: number;
    languages: string[];
    currency: string;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const digits = digitsOf(currency);
    const isPickup = kind === 'pickup';

    return (
        <FormDialog
            {...dialog}
            title={
                way
                    ? `Edit ${way.names[languages[0]] ?? ''}`
                    : isPickup
                      ? 'Add a pickup'
                      : 'Add a way to deliver'
            }
            description="Visitors choose it at the checkout. An order that was placed keeps what it has."
        >
            <Form
                action={way?.url ?? '/admin/shop/ways'}
                method={way ? 'put' : 'post'}
                options={{ preserveScroll: true }}
                transform={(data) => ({
                    kind,
                    ...(zone !== undefined && { zone_id: zone }),
                    ...data,
                    is_active: 'is_active' in data,
                    ...(!isPickup && {
                        price: typed(String(data.price), digits),
                        free_from: typed(String(data.free_from), digits),
                        days_min: typed(String(data.days_min), 0),
                        days_max: typed(String(data.days_max), 0),
                    }),
                })}
                onSuccess={() => dialog.onOpenChange(false)}
                noValidate
                className="space-y-5"
            >
                {({ processing, errors }) => {
                    const field = (
                        name: 'price' | 'free_from' | 'days_min' | 'days_max',
                        label: string,
                        value: string,
                        hint?: string,
                    ) => (
                        <FieldRow
                            id={name}
                            label={label}
                            hint={hint}
                            required={name === 'price'}
                            error={errors[name]}
                        >
                            {(control) => (
                                <Input
                                    {...control}
                                    name={name}
                                    inputMode="decimal"
                                    defaultValue={value}
                                />
                            )}
                        </FieldRow>
                    );

                    return (
                        <>
                            {languages.map((language, index) => (
                                <FieldRow
                                    key={language}
                                    id={`names-${language}`}
                                    label={
                                        languages.length === 1
                                            ? 'Name'
                                            : `Name in ${languageName(language)}`
                                    }
                                    hint={
                                        index > 0
                                            ? undefined
                                            : isPickup
                                              ? 'Such as: Collect it at the shop.'
                                              : 'Such as: Courier.'
                                    }
                                    required={index === 0}
                                    error={errors[`names.${language}`]}
                                >
                                    {(control) => (
                                        <Input
                                            {...control}
                                            name={`names[${language}]`}
                                            maxLength={100}
                                            defaultValue={way?.names[language]}
                                        />
                                    )}
                                </FieldRow>
                            ))}
                            {isPickup ? (
                                <FieldRow
                                    id="place"
                                    label="Address and hours"
                                    hint="As visitors read them, in every language."
                                    required
                                    error={errors.place}
                                >
                                    {(control) => (
                                        <Textarea
                                            {...control}
                                            name="place"
                                            maxLength={500}
                                            defaultValue={way?.place ?? ''}
                                        />
                                    )}
                                </FieldRow>
                            ) : (
                                <>
                                    <div className="grid items-start gap-5 sm:grid-cols-2">
                                        {field(
                                            'price',
                                            `Price in ${currency}, with VAT`,
                                            way
                                                ? written(way.price, digits)
                                                : '',
                                        )}
                                        {field(
                                            'free_from',
                                            'Free from',
                                            written(
                                                way?.free_from ?? null,
                                                digits,
                                            ),
                                            'What the articles cost after a discount. Empty for never.',
                                        )}
                                    </div>
                                    <div className="grid items-start gap-5 sm:grid-cols-2">
                                        {field(
                                            'days_min',
                                            'Days until it arrives, from',
                                            String(way?.days_min ?? ''),
                                        )}
                                        {field(
                                            'days_max',
                                            'to',
                                            String(way?.days_max ?? ''),
                                            'The law wants a date or a number of days: without one, 30 days.',
                                        )}
                                    </div>
                                </>
                            )}
                            <div className="flex items-center gap-2">
                                <Checkbox
                                    id="is_active"
                                    name="is_active"
                                    value="1"
                                    defaultChecked={way?.is_active ?? true}
                                />
                                <Label htmlFor="is_active">
                                    Visitors can choose it
                                </Label>
                            </div>
                            <Buttons
                                processing={processing}
                                label={
                                    way
                                        ? 'Save'
                                        : isPickup
                                          ? 'Add pickup'
                                          : 'Add way'
                                }
                            />
                        </>
                    );
                }}
            </Form>
        </FormDialog>
    );
}

const Buttons = ({
    processing,
    label,
}: {
    processing: boolean;
    label: string;
}) => (
    <DialogFooter>
        <DialogClose asChild>
            <Button type="button" variant="outline">
                Cancel
            </Button>
        </DialogClose>
        <Button disabled={processing}>{label}</Button>
    </DialogFooter>
);

Delivery.layout = {
    breadcrumbs: [{ title: 'Delivery', href: address }],
};
