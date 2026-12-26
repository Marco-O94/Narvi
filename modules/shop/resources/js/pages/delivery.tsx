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
import { bare, digitsOf, typed, written } from '@/pages/modules/shop/amounts';
import { FormDialog, useDialogs } from '@/components/form-dialog';
import { t } from '@/lib/t';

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
            <Head title={t('Delivery')} />

            <Page>
                <PageHeader
                    title={t('Delivery')}
                    description={t(
                        'Prices are with VAT, and the delivery follows the rate of the products.',
                    )}
                    actions={
                        countries.length > 0 && (
                            <Button ref={add} onClick={() => show('zone')}>
                                {t('Add zone')}
                            </Button>
                        )
                    }
                />

                {countries.length === 0 ? (
                    <EmptyState
                        icon={Truck}
                        title={t('Say first in which country the shop is')}
                        action={
                            <Button variant="outline" asChild>
                                <Link href="/admin/shop/selling">
                                    {t('Open Selling')}
                                </Link>
                            </Button>
                        }
                    >
                        {t(
                            'The country of the seller decides where you can send.',
                        )}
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
                            title={t('Pickup at the shop')}
                            description={t(
                                'Free, and with the VAT of your country, also for who lives elsewhere.',
                            )}
                            flush={pickups.length > 0}
                            action={
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() => show('pickup')}
                                >
                                    {t('Add pickup')}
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
                        aria-label={t('Add method to :name', {
                            name: zone.name,
                        })}
                        onClick={() => show('way')}
                    >
                        {t('Add method')}
                    </Button>
                    <RowMenu
                        label={t('Actions for the zone :name', {
                            name: zone.name,
                        })}
                    >
                        <DropdownMenuItem onSelect={() => show('edit')}>
                            <Pencil aria-hidden="true" />
                            {t('Edit zone')}
                        </DropdownMenuItem>
                        <DropdownMenuItem
                            variant="destructive"
                            onSelect={() => show('delete')}
                        >
                            <Trash2 aria-hidden="true" />
                            {t('Delete zone')}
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
                        title={t('Delete the zone :name?', { name: zone.name })}
                        description={t(
                            'Its delivery methods go with it, and nobody there can order any more. The orders keep what they have.',
                        )}
                        confirmLabel={t('Delete zone')}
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
                    {t('No delivery method yet, so nobody there can order.')}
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
                { title: t(isPickup ? 'Pickup' : 'Method'), width: '36%' },
                ...(isPickup
                    ? []
                    : [
                          {
                              title: t('Price, :currency', {
                                  currency: others.currency,
                              }),
                              width: '16%',
                              numeric: true,
                          },
                          {
                              title: t('Free from, :currency', {
                                  currency: others.currency,
                              }),
                              width: '18%',
                              numeric: true,
                          },
                      ]),
                { title: t('Days'), width: '12%' },
                { title: t('State'), width: '12%' },
                { title: t('Actions'), width: '6%', hidden: true },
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
                    <DataCell numeric>{bare(way.price, currency)}</DataCell>
                    <DataCell numeric quiet={way.free_from === null}>
                        {way.free_from === null
                            ? t('Never')
                            : bare(way.free_from, currency)}
                    </DataCell>
                </>
            )}
            <DataCell quiet={way.days_max === null}>
                {way.days_max === null
                    ? t('Not said')
                    : (way.days_min ?? way.days_max) === way.days_max
                      ? way.days_max
                      : t(':from to :to', {
                            from: way.days_min!,
                            to: way.days_max,
                        })}
            </DataCell>
            <DataCell>
                <StatusBadge state={way.is_active ? 'done' : 'off'}>
                    {t(way.is_active ? 'On' : 'Off')}
                </StatusBadge>
            </DataCell>
            <DataCell className="px-2">
                <RowMenu label={t('Actions for :name', { name })}>
                    <DropdownMenuItem onSelect={() => show('edit')}>
                        <Pencil aria-hidden="true" />
                        {t('Edit')}
                    </DropdownMenuItem>
                    <DropdownMenuItem
                        variant="destructive"
                        onSelect={() => show('delete')}
                    >
                        <Trash2 aria-hidden="true" />
                        {t('Delete')}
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
                    title={t('Delete :name?', { name })}
                    description={t(
                        'Nobody can choose it any more. The orders keep what they have.',
                    )}
                    confirmLabel={t('Delete')}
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
            title={
                zone ? t('Edit :name', { name: zone.name }) : t('Add a zone')
            }
            description={t(
                'Countries to which the delivery costs the same. Each is in one zone at most.',
            )}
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
                            label={t('Name')}
                            hint={t('Only you see it.')}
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
                                {t('Countries')}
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
                            label={t(zone ? 'Save' : 'Add zone')}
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
                    ? t('Edit :name', { name: way.names[languages[0]] ?? '' })
                    : t(isPickup ? 'Add a pickup' : 'Add a delivery method')
            }
            description={
                way && t('An order that was placed keeps what it has.')
            }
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
                                            ? t('Name')
                                            : t('Name in :language', {
                                                  language:
                                                      languageName(language),
                                              })
                                    }
                                    hint={
                                        index > 0
                                            ? undefined
                                            : t(
                                                  isPickup
                                                      ? 'Such as: Collect it at the shop.'
                                                      : 'Such as: Courier.',
                                              )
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
                                    label={t('Address and hours')}
                                    hint={t(
                                        'As visitors read them, in every language.',
                                    )}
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
                                            t('Price in :currency, with VAT', {
                                                currency,
                                            }),
                                            way
                                                ? written(way.price, digits)
                                                : '',
                                        )}
                                        {field(
                                            'free_from',
                                            t('Free from'),
                                            written(
                                                way?.free_from ?? null,
                                                digits,
                                            ),
                                            t(
                                                'What the products cost after a discount. Empty for never.',
                                            ),
                                        )}
                                    </div>
                                    <div className="grid items-start gap-5 sm:grid-cols-2">
                                        {field(
                                            'days_min',
                                            t('Days until it arrives, from'),
                                            String(way?.days_min ?? ''),
                                        )}
                                        {field(
                                            'days_max',
                                            t('to', {}, 'days'),
                                            String(way?.days_max ?? ''),
                                            t(
                                                'The law wants a date or a number of days: without one, 30 days.',
                                            ),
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
                                    {t('Visitors can choose it')}
                                </Label>
                            </div>
                            <Buttons
                                processing={processing}
                                label={t(
                                    way
                                        ? 'Save'
                                        : isPickup
                                          ? 'Add pickup'
                                          : 'Add method',
                                )}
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
                {t('Cancel')}
            </Button>
        </DialogClose>
        <Button disabled={processing}>{label}</Button>
    </DialogFooter>
);

Delivery.layout = () => ({
    breadcrumbs: [{ title: t('Delivery'), href: address }],
});
