import { Form, Head, Link } from '@inertiajs/react';
import { Truck } from 'lucide-react';
import { useRef, useState } from 'react';
import type { ReactNode, RefObject } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { DataList, DataRow } from '@/components/data-list';
import { EmptyState } from '@/components/empty-state';
import { FieldRow } from '@/components/field-row';
import InputError from '@/components/input-error';
import { Page, PageHeader } from '@/components/page';
import { SectionCard } from '@/components/section-card';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { languageName } from '@/lib/language';
import { digitsOf, priced, typed, written } from '@/pages/modules/shop/amounts';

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
    const rows = (ways: Way[]) => (
        <WayRows
            ways={ways}
            languages={languages}
            currency={currency}
            focus={add}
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
                            <ZoneDialog
                                countries={countries}
                                trigger={<Button ref={add}>Add zone</Button>}
                            />
                        )
                    }
                />

                {countries.length === 0 ? (
                    <EmptyState
                        icon={Truck}
                        title="Say first in which country the shop is"
                        action={
                            <Button variant="outline" asChild>
                                <Link href="/admin/shop/selling">Selling</Link>
                            </Button>
                        }
                    />
                ) : (
                    <div className="space-y-6">
                        {zones.map((zone) => (
                            <SectionCard
                                key={zone.id}
                                title={zone.name}
                                description={zone.countries
                                    .map((code) => names[code] ?? code)
                                    .join(', ')}
                                flush={zone.ways.length > 0}
                                action={
                                    <div className="flex flex-wrap gap-2">
                                        <WayDialog
                                            kind="delivery"
                                            zone={zone.id}
                                            languages={languages}
                                            currency={currency}
                                            trigger={
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    aria-label={`Add a way to ${zone.name}`}
                                                >
                                                    Add way
                                                </Button>
                                            }
                                        />
                                        <ZoneDialog
                                            zone={zone}
                                            countries={countries}
                                            trigger={
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    aria-label={`Edit the zone ${zone.name}`}
                                                >
                                                    Edit
                                                </Button>
                                            }
                                        />
                                        <Remove
                                            name={`the zone ${zone.name}`}
                                            description="Its ways go with it, and nobody there can order any more. The orders keep what they have."
                                            url={zone.url}
                                            focus={add}
                                        />
                                    </div>
                                }
                            >
                                {zone.ways.length > 0 ? (
                                    rows(zone.ways)
                                ) : (
                                    <p className="text-sm/6 text-muted-foreground">
                                        No way yet, so nobody there can order.
                                    </p>
                                )}
                            </SectionCard>
                        ))}

                        <SectionCard
                            title="Pickup at the shop"
                            description="Free, and with the VAT of your country, also for who lives elsewhere."
                            flush={pickups.length > 0}
                            action={
                                <WayDialog
                                    kind="pickup"
                                    languages={languages}
                                    currency={currency}
                                    trigger={
                                        <Button size="sm" variant="outline">
                                            Add pickup
                                        </Button>
                                    }
                                />
                            }
                        >
                            {pickups.length > 0 && rows(pickups)}
                        </SectionCard>
                    </div>
                )}
            </Page>
        </>
    );
}

function WayRows({
    ways,
    languages,
    currency,
    focus,
}: {
    ways: Way[];
    languages: string[];
    currency: string;
    focus: RefObject<HTMLButtonElement | null>;
}) {
    return (
        <DataList>
            {ways.map((way) => {
                const name = way.names[languages[0]] ?? '';

                return (
                    <DataRow
                        key={way.id}
                        title={name}
                        meta={[
                            way.kind === 'pickup'
                                ? way.place?.replaceAll('\n', ', ')
                                : priced(way.price, currency),
                            way.free_from !== null &&
                                `free from ${priced(way.free_from, currency)}`,
                            way.days_max !== null &&
                                `${[...new Set([way.days_min ?? way.days_max, way.days_max])].join('–')} days`,
                        ]
                            .filter(Boolean)
                            .join(', ')}
                        actions={
                            <>
                                {!way.is_active && (
                                    <StatusBadge tone="neutral">
                                        Off
                                    </StatusBadge>
                                )}
                                <WayDialog
                                    way={way}
                                    kind={way.kind}
                                    languages={languages}
                                    currency={currency}
                                    trigger={
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            aria-label={`Edit ${name}`}
                                        >
                                            Edit
                                        </Button>
                                    }
                                />
                                <Remove
                                    name={name}
                                    description="Nobody can choose it any more. The orders keep what they have."
                                    url={way.url}
                                    focus={focus}
                                />
                            </>
                        }
                    />
                );
            })}
        </DataList>
    );
}

const Remove = ({
    name,
    description,
    url,
    focus,
}: {
    name: string;
    description: string;
    url: string;
    focus: RefObject<HTMLButtonElement | null>;
}) => (
    <ConfirmDialog
        trigger={
            <Button
                size="sm"
                variant="ghost"
                className="text-danger hover:bg-danger-soft hover:text-danger"
                aria-label={`Delete ${name}`}
            >
                Delete
            </Button>
        }
        title={`Delete ${name}?`}
        description={description}
        confirmLabel="Delete"
        form={{ action: url, method: 'delete' }}
        fallbackFocus={focus}
    />
);

function ZoneDialog({
    zone,
    countries,
    trigger,
}: {
    zone?: Zone;
    countries: Country[];
    trigger: ReactNode;
}) {
    const [open, setOpen] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>{trigger}</DialogTrigger>
            <DialogContent>
                <DialogTitle>
                    {zone ? `Edit ${zone.name}` : 'Add a zone'}
                </DialogTitle>
                <DialogDescription>
                    Countries to which the delivery costs the same. Each is in
                    one zone at most.
                </DialogDescription>
                <Form
                    action={zone?.url ?? '/admin/shop/zones'}
                    method={zone ? 'put' : 'post'}
                    options={{ preserveScroll: true }}
                    transform={(data) => ({ countries: [], ...data })}
                    onSuccess={() => setOpen(false)}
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
                                    errors.countries
                                        ? 'countries-error'
                                        : undefined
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
            </DialogContent>
        </Dialog>
    );
}

function WayDialog({
    way,
    kind,
    zone,
    languages,
    currency,
    trigger,
}: {
    way?: Way;
    kind: Way['kind'];
    zone?: number;
    languages: string[];
    currency: string;
    trigger: ReactNode;
}) {
    const [open, setOpen] = useState(false);
    const digits = digitsOf(currency);
    const isPickup = kind === 'pickup';

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>{trigger}</DialogTrigger>
            <DialogContent>
                <DialogTitle>
                    {way
                        ? `Edit ${way.names[languages[0]] ?? ''}`
                        : isPickup
                          ? 'Add a pickup'
                          : 'Add a way to deliver'}
                </DialogTitle>
                <DialogDescription>
                    Visitors choose it at the checkout. An order that was placed
                    keeps what it has.
                </DialogDescription>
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
                    onSuccess={() => setOpen(false)}
                    noValidate
                    className="space-y-5"
                >
                    {({ processing, errors }) => {
                        const field = (
                            name:
                                | 'price'
                                | 'free_from'
                                | 'days_min'
                                | 'days_max',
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
                                                defaultValue={
                                                    way?.names[language]
                                                }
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
            </DialogContent>
        </Dialog>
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
