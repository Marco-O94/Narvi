import { Head, Link } from '@inertiajs/react';
import {
    CalendarArrowDown,
    CreditCard,
    FileText,
    ListChecks,
    MapPin,
    Store,
} from 'lucide-react';
import { FieldRow } from '@/components/field-row';
import { NoAdvice } from '@/components/no-advice';
import { Columns, Page, PageHeader } from '@/components/page';
import { SaveErrors } from '@/components/save-errors';
import { SectionCard } from '@/components/section-card';
import { Button } from '@/components/ui/button';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { useForm } from '@/hooks/use-form';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import { typed } from '@/lib/amounts';
import { Choice, grid, Line, textLink } from '@/pages/modules/booking/parts';
import { zones } from '@/pages/modules/booking/resource';

type SellerName =
    | 'name'
    | 'address'
    | 'email'
    | 'phone'
    | 'tax_number'
    | 'register';
type TextName =
    | 'country'
    | 'vat_note'
    | 'terms_page'
    | 'privacy_page'
    | 'withdrawal_page';

export type SettingsProps = {
    settings: Record<TextName, string | null> & {
        timezone: string;
        currency: string;
        emails_to: string | null;
        klarna: boolean;
        seller: Record<SellerName, string | null>;
        keep_years: number;
    };
    /** What stops visitors from booking, as Bookings::missing() has it. */
    missing: string[];
    /** The currency stays then. */
    hasPrices: boolean;
    /** Why Klarna cannot be offered. */
    noKlarna: 'not_connected' | 'not_chosen' | 'off' | null;
    currencies: string[];
    /** What is stored, in few characters: the server refuses the form when it is no longer that. */
    seen: { own: string; seller: string };
};

const address = '/admin/booking/settings';

const steps: Record<string, { text: string; href?: string; link?: string }> = {
    timezone: { text: 'Choose the time zone of the place, and save.' },
    seller: {
        text: 'Fill in the name, the address, the email and the country of who sells.',
    },
    pages: {
        text: 'Name the pages with the conditions and the privacy, and that on the withdrawal when an offer has it. Publish them.',
    },
    offer: {
        text: 'Publish an offer, with what serves it and a price.',
        href: '/admin/booking/offers',
        link: 'Offers',
    },
    payment: {
        text: 'An offer is paid online: connect Stripe or PayPal with live keys.',
        href: '/admin/integrations',
        link: 'Integrations',
    },
    mail: {
        text: 'Let the site send mails: until then nobody gets a confirmation. The guide of the installation says how.',
    },
    scheduler: {
        text: 'Let the schedule of the site run each minute: it sends the mails and frees the places that nobody paid. The guide of the installation says how.',
    },
};

const noKlarnaTexts = {
    not_connected: 'Connect Stripe under Integrations first.',
    not_chosen:
        'Say yes to Klarna in the settings of Stripe, under Integrations, first.',
    off: 'Klarna is off in your account of Stripe. Turn it on there first.',
};

const sellerNames: Record<SellerName, string> = {
    name: 'Name of the business',
    address: 'Address',
    email: 'Email',
    phone: 'Telephone',
    tax_number: 'VAT or tax number',
    register: 'Entry in the register',
};

export default function Settings({
    settings,
    missing,
    hasPrices,
    noKlarna,
    currencies,
    seen,
}: SettingsProps) {
    const form = useForm({
        timezone: settings.timezone,
        currency: settings.currency,
        emails_to: settings.emails_to ?? '',
        klarna: settings.klarna,
        seller: Object.fromEntries(
            Object.keys(sellerNames).map((name) => [
                name,
                settings.seller[name as SellerName] ?? '',
            ]),
        ) as Record<SellerName, string>,
        country: settings.country ?? '',
        vat_note: settings.vat_note ?? '',
        terms_page: settings.terms_page ?? '',
        privacy_page: settings.privacy_page ?? '',
        withdrawal_page: settings.withdrawal_page ?? '',
        keep_years: String(settings.keep_years),
        // What this form was opened on. A refused save must not bring a later one.
        seen,
    });
    const { data } = form;
    const errors = form.errors as Record<string, string>;
    const leaveDialog = useUnsavedChanges(form.isDirty);
    const currencyNames = new Intl.DisplayNames('en', { type: 'currency' });
    // One that is on can always be turned off.
    const isKlarnaStuck = noKlarna !== null && !data.klarna;

    const save = () => {
        form.transform((data) => ({
            ...data,
            country: data.country.trim().toUpperCase(),
            keep_years: typed(data.keep_years, 0),
        }));
        form.put(address, {
            preserveScroll: true,
            onSuccess: ({ props }) => {
                const next = {
                    ...data,
                    country: data.country.trim().toUpperCase(),
                    seen: (props as unknown as SettingsProps).seen,
                };
                form.setDefaults(next);
                form.setData(next);
            },
            onError: () => window.scrollTo({ top: 0 }),
        });
    };

    const line = (
        name: TextName | 'emails_to' | 'keep_years',
        label: string,
        hint?: string,
    ) => (
        <Line
            id={name}
            label={label}
            hint={hint}
            error={errors[name]}
            value={data[name]}
            onChange={(value) => form.setData({ ...data, [name]: value })}
        />
    );
    const ofSeller = (name: SellerName, hint?: string) => {
        const change = (value: string) =>
            form.setData('seller', { ...data.seller, [name]: value });

        return name === 'address' ? (
            <FieldRow
                id="seller-address"
                label={sellerNames.address}
                hint={hint}
                error={errors['seller.address']}
            >
                {(control) => (
                    <Textarea
                        {...control}
                        rows={3}
                        value={data.seller.address}
                        onChange={({ target }) => change(target.value)}
                    />
                )}
            </FieldRow>
        ) : (
            <Line
                id={`seller-${name}`}
                label={sellerNames[name]}
                hint={hint}
                error={errors[`seller.${name}`]}
                value={data.seller[name]}
                onChange={change}
            />
        );
    };

    return (
        <>
            <Head title="Booking settings" />
            {leaveDialog}

            <Page>
                <PageHeader
                    sticky
                    title="Booking settings"
                    description="What holds for all the bookings."
                    actions={
                        <Button form="booking" disabled={form.processing}>
                            Save
                        </Button>
                    }
                />
                <SaveErrors errors={errors} />

                <form
                    id="booking"
                    noValidate
                    onSubmit={(event) => {
                        event.preventDefault();
                        save();
                    }}
                >
                    <Columns
                        aside={
                            <>
                                <SectionCard
                                    icon={ListChecks}
                                    title={
                                        missing.length === 0
                                            ? 'Visitors can book'
                                            : 'Before visitors can book'
                                    }
                                    description={
                                        missing.length === 0
                                            ? 'Nothing is missing.'
                                            : 'You can write bookings by hand already.'
                                    }
                                >
                                    {missing.length > 0 && (
                                        <ol className="list-decimal space-y-3 pl-5 text-sm/6">
                                            {missing.map((step) => (
                                                <li key={step}>
                                                    {steps[step]?.text ?? step}{' '}
                                                    {steps[step]?.href && (
                                                        <Link
                                                            href={
                                                                steps[step].href
                                                            }
                                                            className={textLink}
                                                        >
                                                            {steps[step].link}
                                                        </Link>
                                                    )}
                                                </li>
                                            ))}
                                        </ol>
                                    )}
                                </SectionCard>
                                <SectionCard
                                    icon={CalendarArrowDown}
                                    title="Also sold elsewhere?"
                                >
                                    <p className="text-sm/6">
                                        Open the room under{' '}
                                        <Link
                                            href="/admin/booking/resources"
                                            className={textLink}
                                        >
                                            Resources
                                        </Link>
                                        , add the iCal address that the other
                                        site gives, and give that site the
                                        address of its calendar here. Both read
                                        each other with a delay, so a room can
                                        still be sold twice for some hours.
                                    </p>
                                </SectionCard>
                                <NoAdvice />
                            </>
                        }
                    >
                        <SectionCard icon={MapPin} title="The place">
                            <div className={grid.two}>
                                <Choice
                                    id="timezone"
                                    label="Time zone"
                                    hint="All hours and days are in the time of the place, wherever the visitor is. A resource somewhere else can have its own."
                                    error={errors.timezone}
                                    value={data.timezone}
                                    options={zones(data.timezone)}
                                    onChange={(timezone) =>
                                        form.setData({ ...data, timezone })
                                    }
                                />
                                <Choice
                                    id="currency"
                                    label="Currency"
                                    hint={
                                        hasPrices
                                            ? 'There are prices in it already, so it stays.'
                                            : 'It stays once there is a price.'
                                    }
                                    error={errors.currency}
                                    disabled={hasPrices}
                                    value={data.currency}
                                    options={currencies.map((currency) => [
                                        currency,
                                        `${currency}, ${currencyNames.of(currency)}`,
                                    ])}
                                    onChange={(currency) =>
                                        form.setData({ ...data, currency })
                                    }
                                />
                                {line(
                                    'emails_to',
                                    'Mails about bookings go to',
                                    'New ones, cancelled ones and problems. Empty, to the email of who sells.',
                                )}
                            </div>
                        </SectionCard>

                        <SectionCard
                            icon={Store}
                            title="Who sells"
                            description="One fact of the whole site: the shop, when it is on, shows the same. Visitors read it before they book, and in their mails."
                        >
                            <div className="space-y-5">
                                {ofSeller('name')}
                                {ofSeller('address')}
                                <div className={grid.two}>
                                    {ofSeller('email')}
                                    {ofSeller('phone')}
                                    {ofSeller('tax_number')}
                                    {ofSeller('register')}
                                    {line(
                                        'country',
                                        'Country',
                                        'Its code with two letters, such as IT.',
                                    )}
                                    {line(
                                        'vat_note',
                                        'Sentence about the VAT',
                                        'For the mails, such as the one that a small business without VAT must write.',
                                    )}
                                </div>
                            </div>
                        </SectionCard>

                        <SectionCard
                            icon={FileText}
                            title="Pages"
                            description="Narvi writes none of these texts. Each field takes the path of a page, such as /conditions. The shop, when it is on, uses the same."
                        >
                            <div className="space-y-5">
                                {line('terms_page', 'Conditions')}
                                {line('privacy_page', 'Privacy')}
                                {line(
                                    'withdrawal_page',
                                    'Right of withdrawal',
                                    'With the form for it. Needed when an offer has this right.',
                                )}
                                {line(
                                    'keep_years',
                                    'Years with the data of the guest',
                                    'Then a booking forgets the name, the contacts and the note, and the amounts stay. Ask whoever keeps your books.',
                                )}
                            </div>
                        </SectionCard>

                        <SectionCard icon={CreditCard} title="Klarna">
                            <div className="space-y-4">
                                <div className="flex items-start gap-3">
                                    <Switch
                                        id="klarna"
                                        aria-describedby="klarna-hint"
                                        aria-disabled={isKlarnaStuck}
                                        checked={data.klarna}
                                        onCheckedChange={(klarna) => {
                                            if (!isKlarnaStuck) {
                                                form.setData({
                                                    ...data,
                                                    klarna,
                                                });
                                            }
                                        }}
                                    />
                                    <div className="grid gap-1">
                                        <label
                                            htmlFor="klarna"
                                            className="text-sm font-medium"
                                        >
                                            Offer Klarna for bookings
                                        </label>
                                        <p
                                            id="klarna-hint"
                                            className="text-xs/5 text-muted-foreground"
                                        >
                                            {noKlarna === null
                                                ? 'Stripe has it on. The shop, when it is on, does not follow this switch.'
                                                : noKlarnaTexts[noKlarna]}
                                        </p>
                                        {errors.klarna && (
                                            <p
                                                role="alert"
                                                className="text-sm text-danger"
                                            >
                                                {errors.klarna}
                                            </p>
                                        )}
                                    </div>
                                </div>
                                <p className="max-w-[72ch] text-sm/6 text-muted-foreground">
                                    Before you turn it on, ask the support of
                                    Stripe in writing whether your business may.
                                    Klarna wants a separate approval for
                                    accommodation, tours, events, medical
                                    services and down payments. Its rules also
                                    say that a service is charged when it is
                                    done, and here it is charged when it is
                                    booked.
                                </p>
                            </div>
                        </SectionCard>
                    </Columns>
                </form>
            </Page>
        </>
    );
}

Settings.layout = {
    breadcrumbs: [{ title: 'Booking settings', href: address }],
};
