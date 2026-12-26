import { Head, Link, useForm } from '@inertiajs/react';
import { CalendarDays, CreditCard, UserRound } from 'lucide-react';
import { useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import { FieldRow } from '@/components/field-row';
import InputError from '@/components/input-error';
import { Page, PageHeader } from '@/components/page';
import { SaveErrors } from '@/components/save-errors';
import { SectionCard } from '@/components/section-card';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { useFreshErrors } from '@/hooks/use-form';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import { priced } from '@/lib/amounts';
import { languageName } from '@/lib/language';
import { t, tx } from '@/lib/t';
import {
    Choice,
    grid,
    Line,
    textLink,
    Tick,
} from '@/pages/modules/booking/parts';
import {
    askedOf,
    Beyond,
    childrenOf,
    Trial,
} from '@/pages/modules/booking/trial';
import type { Tried, TrialOffer } from '@/pages/modules/booking/trial';

export type NewBookingProps = {
    /** The published ones. */
    offers: TrialOffer[];
    /** From the calendar. */
    preset: Record<'offer' | 'resource' | 'date' | 'time', string | null>;
    languages: string[];
    canAskToPay: boolean;
    /** Nobody said yet where the place is, so nothing can be booked. */
    needsTimeZone: boolean;
    /** The same form sent twice makes one booking. */
    formKey: string;
};

const address = '/admin/booking/bookings';

export default function NewBooking({
    offers,
    preset,
    languages,
    canAskToPay,
    needsTimeZone,
    formKey,
}: NewBookingProps) {
    const serves = ({ resources }: TrialOffer) =>
        resources.some(({ id }) => String(id) === preset.resource);
    const [offer, setOffer] = useState(
        () =>
            offers.find(({ id }) => String(id) === preset.offer) ??
            offers.find(serves) ??
            offers[0],
    );
    const presetOf = (offer: TrialOffer) =>
        askedOf(offer, {
            date: preset.date ?? '',
            time: offer.unit === 'slot' ? (preset.time ?? '') : '',
            resource: serves(offer) ? (preset.resource ?? '') : '',
        });
    const [asked, setAsked] = useState(() => offer && presetOf(offer));
    const [start, setStart] = useState<Tried | null>(null);
    const [asksToPay, setAsksToPay] = useState(false);
    const form = useForm({
        name: '',
        email: '',
        phone: '',
        note: '',
        language: languages[0],
        pay_until: '',
    });
    const { data } = form;
    const errors = useFreshErrors(form.errors, {
        ...data,
        ...asked,
        offer: offer?.id,
        when: start,
    });
    const leaveDialog = useUnsavedChanges(form.isDirty);

    if (!offer || !asked) {
        return (
            <>
                <Head title={t('New booking')} />
                <Page>
                    <PageHeader title={t('New booking')} />
                    <EmptyState
                        icon={CalendarDays}
                        title={t('Nothing can be booked yet')}
                        action={
                            <Button variant="outline" asChild>
                                <Link href="/admin/booking/offers">
                                    {t('Offers')}
                                </Link>
                            </Button>
                        }
                    >
                        {t(
                            'Publish an offer first, with a resource and a price.',
                        )}
                    </EmptyState>
                </Page>
            </>
        );
    }

    const save = () => {
        form.transform((data) => ({
            ...data,
            form_key: formKey,
            offer: offer.id,
            when: start?.key ?? '',
            people: Number(asked.people),
            children: childrenOf(asked),
            units: Number(asked.units),
            resource: asked.resource ? Number(asked.resource) : null,
            beyond: start?.beyond ?? false,
            asks_to_pay: asksToPay,
            pay_until: asksToPay ? data.pay_until : null,
        }));
        form.post(address, { onError: () => window.scrollTo({ top: 0 }) });
    };
    const line = (
        name: 'name' | 'email' | 'phone',
        label: string,
        hint?: string,
    ) => (
        <Line
            id={name}
            label={label}
            hint={hint}
            type={name === 'email' ? 'email' : undefined}
            required={name === 'name' || (name === 'email' && asksToPay)}
            autoComplete="off"
            error={errors[name]}
            value={data[name]}
            onChange={(value) => form.setData({ ...data, [name]: value })}
        />
    );
    const price = start?.price;

    return (
        <>
            <Head title={t('New booking')} />
            {leaveDialog}

            <Page>
                <PageHeader
                    sticky
                    title={t('New booking')}
                    actions={
                        <Button
                            form="booking"
                            disabled={form.processing || start === null}
                        >
                            {asksToPay ? t('Hold the place') : t('Book')}
                        </Button>
                    }
                />
                <SaveErrors
                    errors={errors}
                    fields={{
                        offer: t('what'),
                        'try-date': t('when'),
                        name: t('the name'),
                        email: t('the email'),
                        phone: t('the telephone'),
                        pay_until: t('the day of the payment'),
                    }}
                />

                {needsTimeZone && (
                    <Alert variant="warning">
                        <AlertTitle>
                            {t('Choose the time zone first')}
                        </AlertTitle>
                        <AlertDescription>
                            <p>
                                {tx(
                                    'Nothing can be booked until an administrator saves it in the <a>booking settings</a>.',
                                    {
                                        a: (words) => (
                                            <Link
                                                href="/admin/booking/settings"
                                                className="underline underline-offset-4"
                                            >
                                                {' '}
                                                {words}{' '}
                                            </Link>
                                        ),
                                    },
                                )}
                            </p>
                        </AlertDescription>
                    </Alert>
                )}

                <form
                    id="booking"
                    noValidate
                    className="grid items-start gap-6 xl:grid-cols-2"
                    onSubmit={(event) => {
                        event.preventDefault();

                        // Enter in a field before a time is chosen.
                        if (start) {
                            save();
                        }
                    }}
                >
                    <SectionCard icon={CalendarDays} title={t('What and when')}>
                        <div className="space-y-5">
                            <Choice
                                id="offer"
                                label={t('What')}
                                error={errors.offer}
                                value={String(offer.id)}
                                options={offers.map(({ id, title }) => [
                                    String(id),
                                    title,
                                ])}
                                onChange={(id) => {
                                    const other = offers.find(
                                        (one) => String(one.id) === id,
                                    )!;
                                    setOffer(other);
                                    setStart(null);
                                    setAsked({
                                        ...askedOf(other),
                                        date: asked.date,
                                    });
                                }}
                            />
                            <Trial
                                key={offer.id}
                                offer={offer}
                                asked={asked}
                                onAsk={setAsked}
                                chosen={start}
                                onChoose={setStart}
                            />
                            <InputError message={errors.when} />
                            <Beyond start={start} />
                        </div>
                    </SectionCard>

                    <div className="space-y-6">
                        <SectionCard icon={UserRound} title={t('Who')}>
                            <div className="space-y-5">
                                {line('name', t('Name'))}
                                <div className={grid.two}>
                                    {line('phone', t('Telephone'))}
                                    {line(
                                        'email',
                                        t('Email'),
                                        t(
                                            'With it they get a confirmation, and the page of their booking.',
                                        ),
                                    )}
                                </div>
                                <FieldRow
                                    id="note"
                                    label={t('Note')}
                                    hint={t(
                                        'Nothing about health or other private matters.',
                                    )}
                                    error={errors.note}
                                >
                                    {(control) => (
                                        <Textarea
                                            {...control}
                                            rows={3}
                                            maxLength={2000}
                                            value={data.note}
                                            onChange={({ target }) =>
                                                form.setData(
                                                    'note',
                                                    target.value,
                                                )
                                            }
                                        />
                                    )}
                                </FieldRow>
                                {languages.length > 1 && (
                                    <Choice
                                        id="language"
                                        label={t('Language of their mails')}
                                        error={errors.language}
                                        value={data.language}
                                        options={languages.map((tag) => [
                                            tag,
                                            languageName(tag),
                                        ])}
                                        onChange={(language) =>
                                            form.setData({ ...data, language })
                                        }
                                    />
                                )}
                            </div>
                        </SectionCard>

                        <SectionCard
                            icon={CreditCard}
                            title={t('Payment')}
                            description={
                                price
                                    ? price.total === 0
                                        ? t('There is nothing to pay.')
                                        : asksToPay
                                          ? undefined
                                          : t(
                                                'Confirmed at once, and paid on arrival.',
                                            )
                                    : undefined
                            }
                        >
                            <div className="space-y-4">
                                {price?.total !== 0 &&
                                    (canAskToPay ? (
                                        <Tick
                                            checked={asksToPay}
                                            onChange={setAsksToPay}
                                        >
                                            {t(
                                                'Ask for the payment online first',
                                            )}
                                            <span className="block text-xs/5 text-muted-foreground">
                                                {t(
                                                    'The place is held until then, and confirmed when the money is there.',
                                                )}
                                            </span>
                                        </Tick>
                                    ) : (
                                        <p className="text-sm/6 text-muted-foreground">
                                            {tx(
                                                'To ask for a payment online, connect Stripe or PayPal under <a>Integrations</a>.',
                                                {
                                                    a: (words) => (
                                                        <Link
                                                            href="/admin/integrations"
                                                            className={textLink}
                                                        >
                                                            {' '}
                                                            {words}{' '}
                                                        </Link>
                                                    ),
                                                },
                                            )}
                                        </p>
                                    ))}
                                {asksToPay && price?.total !== 0 && (
                                    <Line
                                        id="pay_until"
                                        label={t('Hold it until the end of')}
                                        type="date"
                                        required
                                        hint={
                                            price
                                                ? t('They pay :amount.', {
                                                      amount: priced(
                                                          price.due ||
                                                              price.total,
                                                          price.currency,
                                                      ),
                                                  })
                                                : undefined
                                        }
                                        error={errors.pay_until}
                                        value={data.pay_until}
                                        onChange={(pay_until) =>
                                            form.setData({ ...data, pay_until })
                                        }
                                    />
                                )}
                            </div>
                        </SectionCard>
                    </div>
                </form>
            </Page>
        </>
    );
}

NewBooking.layout = () => ({
    breadcrumbs: [
        { title: t('Bookings'), href: address },
        { title: t('New booking'), href: `${address}/create` },
    ],
});
