import { Head, Link } from '@inertiajs/react';
import {
    ClipboardList,
    FileText,
    ListChecks,
    Percent,
    Scale,
    Store,
} from 'lucide-react';
import { useState } from 'react';
import { FieldRow } from '@/components/field-row';
import { Columns, Page, PageHeader } from '@/components/page';
import { SaveErrors } from '@/components/save-errors';
import { SectionCard } from '@/components/section-card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useForm } from '@/hooks/use-form';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import { typed } from '@/pages/modules/shop/amounts';
import { NoAdvice } from '@/components/no-advice';
import { msg, t } from '@/lib/t';

type SellerName =
    | 'name'
    | 'address'
    | 'email'
    | 'phone'
    | 'tax_number'
    | 'register';
type TextName =
    | 'vat_note'
    | 'orders_email'
    | 'terms_page'
    | 'privacy_page'
    | 'withdrawal_page'
    | 'guarantee_page';

export type SellingProps = {
    settings: Record<TextName, string | null> & {
        /** Its code, such as "IT". */
        country: string | null;
        seller: Record<SellerName, string | null>;
        vat_mode: string;
        withdrawal_days: number;
        return_cost: string;
        keep_years: number;
    };
    /** All of them, by name. */
    countries: { code: string; name: string }[];
    /** What stops visitors from buying, as Shop::missing() has it. */
    missing: string[];
    /** What is still worth doing, as Shop::advice() has it. */
    advice: string[];
    /** What is stored, in few characters: the server refuses the form when it is no longer that. */
    seen: string;
};

const address = '/admin/shop/selling';

const steps: Record<string, { text: string; href?: string; link?: string }> = {
    seller: {
        text: msg(
            'Fill in the name, the address and the email of the seller, and the country of the shop.',
        ),
    },
    pages: {
        text: msg(
            'Name the pages with the conditions of sale, the privacy and the right of withdrawal, and publish them.',
        ),
    },
    delivery: {
        text: msg('Add a delivery method or a pickup.'),
        href: '/admin/shop/delivery',
        link: msg('Delivery'),
    },
    vat: {
        text: msg('Enter the VAT rates of a country to which you deliver.'),
        href: '/admin/shop/vat',
        link: msg('VAT abroad'),
    },
    currency: {
        text: msg('The payment services do not take the currency of the shop.'),
        href: '/admin/shop/settings',
        link: msg('Shop settings'),
    },
    payment: {
        text: msg('Connect a payment service with real keys.'),
        href: '/admin/integrations',
        link: msg('Integrations'),
    },
    mail: {
        text: msg(
            'The mails of this site go to its log and to nobody else. Set a mail server with MAIL_MAILER in the file .env: an order must be confirmed by mail.',
        ),
    },
    scheduler: {
        text: msg(
            'The schedule did not run in the last hour, and it sends the mails. Add the line of cron from docs/install.md, then wait a minute.',
        ),
    },
};

/** What a shop can sell without. */
const advised: Record<string, string> = {
    guarantee: msg('Name a page about the legal guarantee.'),
    phone: msg('Give a phone number of the seller.'),
    withdraw: msg(
        'Put a link to /shop/withdraw in the footer: there everybody can withdraw, also without the address of their order.',
    ),
    message: msg(
        'No signed message of a payment service has come with the real keys yet. Look at its page under Integrations.',
    ),
};

const link = 'font-medium text-foreground underline underline-offset-4';

export default function Selling({
    settings,
    countries,
    missing,
    advice,
    seen: loaded,
}: SellingProps) {
    // Of when the form was filled, and not of the answer that says that somebody else saved.
    const [seen, setSeen] = useState(loaded);
    const form = useForm({
        ...settings,
        withdrawal_days: String(settings.withdrawal_days),
        keep_years: String(settings.keep_years),
    });
    const leaveDialog = useUnsavedChanges(form.isDirty);
    const errors = form.errors as Record<string, string>;

    const save = () => {
        form.transform((data) => ({
            ...data,
            seen,
            withdrawal_days: typed(data.withdrawal_days, 0),
            keep_years: typed(data.keep_years, 0),
        }));
        form.put(address, {
            preserveScroll: true,
            onSuccess: ({ props }) => setSeen(props.seen as string),
        });
    };

    const seller = (
        name: SellerName,
        label: string,
        hint?: string,
        isLong = false,
    ) => (
        <FieldRow
            id={`seller-${name}`}
            label={label}
            hint={hint}
            error={errors[`seller.${name}`]}
        >
            {(control) => {
                const Control = isLong ? Textarea : Input;

                return (
                    <Control
                        {...control}
                        type={name === 'email' ? 'email' : undefined}
                        value={form.data.seller[name] ?? ''}
                        onChange={({ target }: { target: { value: string } }) =>
                            form.setData('seller', {
                                ...form.data.seller,
                                [name]: target.value,
                            })
                        }
                    />
                );
            }}
        </FieldRow>
    );
    const text = (
        name: TextName | 'withdrawal_days' | 'keep_years',
        label: string,
        hint?: string,
    ) => (
        <FieldRow id={name} label={label} hint={hint} error={errors[name]}>
            {(control) => (
                <Input
                    {...control}
                    value={form.data[name] ?? ''}
                    onChange={({ target }) => form.setData(name, target.value)}
                />
            )}
        </FieldRow>
    );
    const choice = (
        name: 'country' | 'vat_mode' | 'return_cost',
        label: string,
        choices: Record<string, string>,
        hint?: string,
    ) => (
        <FieldRow id={name} label={label} hint={hint} error={errors[name]}>
            {(control) => (
                <Select
                    value={form.data[name] ?? ''}
                    onValueChange={(value) => form.setData(name, value)}
                >
                    <SelectTrigger {...control} className="w-full">
                        <SelectValue placeholder={t('Not chosen')} />
                    </SelectTrigger>
                    <SelectContent>
                        {Object.entries(choices).map(([value, text]) => (
                            <SelectItem key={value} value={value}>
                                {text}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            )}
        </FieldRow>
    );

    return (
        <>
            <Head title={t('Selling')} />
            {leaveDialog}

            <Page>
                <PageHeader
                    title={t('Selling')}
                    sticky
                    actions={
                        <Button form="selling" disabled={form.processing}>
                            {t('Save')}
                        </Button>
                    }
                />
                <SaveErrors errors={errors} />

                {missing.length > 0 && (
                    <SectionCard
                        icon={ListChecks}
                        title={t('Visitors cannot buy yet')}
                        description={t(
                            'No product has a button to buy until this is done.',
                        )}
                    >
                        <ul className="list-disc space-y-1 pl-5 text-sm/6">
                            {missing.map((name) => {
                                const step = steps[name];

                                return (
                                    <li key={name}>
                                        {step ? t(step.text) : name}{' '}
                                        {step?.href && step.link && (
                                            <Link
                                                href={step.href}
                                                className={link}
                                            >
                                                {t(step.link)}
                                            </Link>
                                        )}
                                    </li>
                                );
                            })}
                        </ul>
                    </SectionCard>
                )}

                <form
                    id="selling"
                    noValidate
                    onSubmit={(event) => {
                        event.preventDefault();
                        save();
                    }}
                >
                    <Columns
                        aside={
                            <>
                                {advice.length > 0 && (
                                    <SectionCard
                                        icon={ClipboardList}
                                        title={t('Do this too')}
                                    >
                                        <ul className="list-disc space-y-1 pl-5 text-sm/6">
                                            {advice.map((name) => (
                                                <li key={name}>
                                                    {advised[name]
                                                        ? t(advised[name])
                                                        : name}
                                                </li>
                                            ))}
                                        </ul>
                                    </SectionCard>
                                )}
                                <NoAdvice />
                            </>
                        }
                    >
                        <SectionCard
                            icon={Store}
                            title={t('Seller')}
                            description={t('Buyers must be told all of it.')}
                        >
                            <div className="space-y-5">
                                {seller(
                                    'name',
                                    t('Name'),
                                    t('As in the company register.'),
                                )}
                                {seller(
                                    'address',
                                    t('Address', {}, 'postal'),
                                    undefined,
                                    true,
                                )}
                                {choice(
                                    'country',
                                    t('Country'),
                                    Object.fromEntries(
                                        countries.map(({ code, name }) => [
                                            code,
                                            name,
                                        ]),
                                    ),
                                    t(
                                        'A shop in the European Union can send to all of it, any other only to its own country.',
                                    ),
                                )}
                                {seller('email', t('Email'))}
                                {seller(
                                    'phone',
                                    t('Telephone'),
                                    t(
                                        'The law asks for one where buyers can reach you.',
                                    ),
                                )}
                                {seller('tax_number', t('VAT number'))}
                                {seller(
                                    'register',
                                    t('Company register'),
                                    t(
                                        'Its place and the number, when there is one.',
                                    ),
                                )}
                                {text(
                                    'orders_email',
                                    t('Email for the orders'),
                                    t(
                                        'Where you hear of a new order. Empty for that of the seller.',
                                    ),
                                )}
                            </div>
                        </SectionCard>

                        <SectionCard icon={Percent} title={t('VAT')}>
                            <div className="space-y-5">
                                {choice(
                                    'vat_mode',
                                    t(
                                        'For buyers in other countries of the European Union',
                                    ),
                                    {
                                        destination: t(
                                            'The VAT of the country where it goes',
                                        ),
                                        home: t(
                                            'The VAT of the shop, everywhere',
                                        ),
                                    },
                                    t(
                                        'The second one is for a shop below 10,000 EUR a year of such sales, all countries together, that did not choose the One Stop Shop.',
                                    ),
                                )}
                                {text(
                                    'vat_note',
                                    t('Sentence about the VAT'),
                                    t(
                                        'For the mails, such as the one that a small business without VAT must write.',
                                    ),
                                )}
                            </div>
                        </SectionCard>

                        <SectionCard
                            icon={FileText}
                            title={t('Pages')}
                            description={t(
                                'The path of each page, such as /conditions. Narvi does not write these texts. An order keeps a copy of the conditions, the withdrawal and the guarantee as they were.',
                            )}
                        >
                            <div className="space-y-5">
                                {text('terms_page', t('Conditions of sale'))}
                                {text('privacy_page', t('Privacy'))}
                                {text(
                                    'withdrawal_page',
                                    t('Right of withdrawal'),
                                    t('With the form for it.'),
                                )}
                                {text(
                                    'guarantee_page',
                                    t('Legal guarantee'),
                                    t(
                                        'You can sell without it here. Since 27 September 2026 the law asks for a notice on it.',
                                    ),
                                )}
                            </div>
                        </SectionCard>

                        <SectionCard
                            icon={Scale}
                            title={t('Withdrawal and records')}
                        >
                            <div className="space-y-5">
                                {text(
                                    'withdrawal_days',
                                    t('Days to withdraw'),
                                    t('At least 14 in the European Union.'),
                                )}
                                {choice(
                                    'return_cost',
                                    t('Who pays to send a product back'),
                                    {
                                        customer: t('The buyer'),
                                        shop: t('The shop'),
                                    },
                                )}
                                {text(
                                    'keep_years',
                                    t('Years with the data of the buyer'),
                                    t(
                                        'Then an order forgets the name, the addresses and the email, and the amounts stay. Ask whoever keeps your books.',
                                    ),
                                )}
                            </div>
                        </SectionCard>
                    </Columns>
                </form>
            </Page>
        </>
    );
}

Selling.layout = () => ({
    breadcrumbs: [{ title: t('Selling'), href: address }],
});
