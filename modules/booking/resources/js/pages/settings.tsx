import { Head, Link } from '@inertiajs/react';
import {
    Archive,
    CreditCard,
    FileText,
    ListChecks,
    MapPin,
    Store,
} from 'lucide-react';
import type { ReactNode } from 'react';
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
import { language, t, tx } from '@/lib/t';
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

const steps = (): Record<
    string,
    { text: string; href?: string; link?: string }
> => ({
    timezone: { text: t('Choose the time zone of the place, and save.') },
    seller: {
        text: t(
            'Fill in the name, the address, the email and the country of the seller.',
        ),
    },
    pages: {
        text: t(
            'Name the pages with the conditions and the privacy, and that on the withdrawal when an offer has it. Publish them.',
        ),
    },
    offer: {
        text: t('Publish an offer, with a resource and a price.'),
        href: '/admin/booking/offers',
        link: t('Offers'),
    },
    payment: {
        text: t(
            'An offer is paid online: connect Stripe or PayPal with live keys.',
        ),
        href: '/admin/integrations',
        link: t('Integrations'),
    },
    mail: {
        text: t(
            'Let the site send mails: until then nobody gets a confirmation. The guide of the installation says how.',
        ),
    },
    scheduler: {
        text: t(
            'Let the schedule of the site run each minute: it sends the mails and frees the places that nobody paid. The guide of the installation says how.',
        ),
    },
});

const integrations = {
    a: (words: ReactNode) => (
        <Link href="/admin/integrations" className={textLink}>
            {words}
        </Link>
    ),
};

const noKlarnaTexts = () => ({
    not_connected: tx(
        'Connect Stripe under <a>Integrations</a> first.',
        integrations,
    ),
    not_chosen: tx(
        'Say yes to Klarna in the settings of Stripe, under <a>Integrations</a>, first.',
        integrations,
    ),
    off: t('Klarna is off in your account of Stripe. Turn it on there first.'),
});

const sellerNames = (): Record<SellerName, string> => ({
    name: t('Name of the business'),
    address: t('Address'),
    email: t('Email'),
    phone: t('Telephone'),
    tax_number: t('VAT or tax number'),
    register: t('Entry in the register'),
});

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
            Object.keys(sellerNames()).map((name) => [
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
    const currencyNames = new Intl.DisplayNames(language(), {
        type: 'currency',
    });
    // One that is on can always be turned off.
    const isKlarnaStuck = noKlarna !== null && !data.klarna;
    const stepsToDo = steps();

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
                label={sellerNames().address}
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
                label={sellerNames()[name]}
                hint={hint}
                error={errors[`seller.${name}`]}
                value={data.seller[name]}
                onChange={change}
            />
        );
    };

    return (
        <>
            <Head title={t('Booking settings')} />
            {leaveDialog}

            <Page>
                <PageHeader
                    sticky
                    title={t('Booking settings')}
                    actions={
                        <Button form="booking" disabled={form.processing}>
                            {t('Save')}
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
                                            ? t('Visitors can book')
                                            : t('Before visitors can book')
                                    }
                                    description={
                                        missing.length > 0 &&
                                        t(
                                            'You can write bookings by hand already.',
                                        )
                                    }
                                >
                                    {missing.length > 0 && (
                                        <ol className="list-decimal space-y-3 pl-5 text-sm/6">
                                            {missing.map((step) => (
                                                <li key={step}>
                                                    {stepsToDo[step]?.text ??
                                                        step}{' '}
                                                    {stepsToDo[step]?.href && (
                                                        <Link
                                                            href={
                                                                stepsToDo[step]
                                                                    .href
                                                            }
                                                            className={textLink}
                                                        >
                                                            {
                                                                stepsToDo[step]
                                                                    .link
                                                            }
                                                        </Link>
                                                    )}
                                                </li>
                                            ))}
                                        </ol>
                                    )}
                                </SectionCard>
                                <NoAdvice />
                            </>
                        }
                    >
                        <SectionCard icon={MapPin} title={t('The place')}>
                            <div className={grid.two}>
                                <Choice
                                    id="timezone"
                                    label={t('Time zone')}
                                    hint={t(
                                        'All hours and days are in it, wherever the visitor is. A resource can have its own.',
                                    )}
                                    error={errors.timezone}
                                    value={data.timezone}
                                    options={zones(data.timezone)}
                                    onChange={(timezone) =>
                                        form.setData({ ...data, timezone })
                                    }
                                />
                                <Choice
                                    id="currency"
                                    label={t('Currency')}
                                    hint={
                                        hasPrices
                                            ? t(
                                                  'There are prices in it already, so it stays.',
                                              )
                                            : t(
                                                  'It stays once there is a price.',
                                              )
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
                                    t('Mails about bookings go to'),
                                    t(
                                        'New ones, cancelled ones and problems. Empty, to the email of the seller.',
                                    ),
                                )}
                            </div>
                        </SectionCard>

                        <SectionCard
                            icon={Store}
                            title={t('Seller')}
                            description={t(
                                'Visitors read it before they book and in their mails. The shop uses the same.',
                            )}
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
                                        t('Country'),
                                        t(
                                            'Its code with two letters, such as IT.',
                                        ),
                                    )}
                                    {line(
                                        'vat_note',
                                        t('Sentence about the VAT'),
                                        t(
                                            'For the mails, such as the one that a small business without VAT must write.',
                                        ),
                                    )}
                                </div>
                            </div>
                        </SectionCard>

                        <SectionCard
                            icon={FileText}
                            title={t('Pages')}
                            description={t(
                                'The path of a page that you wrote, such as /conditions. The shop uses the same.',
                            )}
                        >
                            <div className="space-y-5">
                                {line('terms_page', t('Conditions'))}
                                {line('privacy_page', t('Privacy'))}
                                {line(
                                    'withdrawal_page',
                                    t('Right of withdrawal'),
                                    t(
                                        'With the form for it. Needed when an offer has this right.',
                                    ),
                                )}
                            </div>
                        </SectionCard>

                        <SectionCard icon={Archive} title={t('Records')}>
                            {line(
                                'keep_years',
                                t('Years with the data of the guest'),
                                t(
                                    'Then a booking forgets the name, the contacts and the note, and the amounts stay. Ask whoever keeps your books.',
                                ),
                            )}
                        </SectionCard>

                        <SectionCard icon={CreditCard} title={t('Klarna')}>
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
                                            {t('Offer Klarna for bookings')}
                                        </label>
                                        <p
                                            id="klarna-hint"
                                            className="text-xs/5 text-muted-foreground"
                                        >
                                            {noKlarna === null
                                                ? t(
                                                      'The shop has its own switch.',
                                                  )
                                                : noKlarnaTexts()[noKlarna]}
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
                                {!isKlarnaStuck && (
                                    <p className="max-w-[72ch] text-sm/6 text-muted-foreground">
                                        {t(
                                            'First ask Stripe in writing whether your business may. Klarna approves accommodation, tours, events, medical services and down payments separately, and wants a service charged when it is done. Here it is charged when it is booked.',
                                        )}
                                    </p>
                                )}
                            </div>
                        </SectionCard>
                    </Columns>
                </form>
            </Page>
        </>
    );
}

Settings.layout = () => ({
    breadcrumbs: [{ title: t('Booking settings'), href: address }],
});
