import { Form, usePage, usePoll } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import { safeUrl } from '@/lib/safe-url';
import {
    Aside,
    FieldError,
    fill,
    link,
    main,
    other,
    Part,
    ProviderChoice,
    Sheet,
    Status,
} from '@/lib/site-parts';
import { AmountList, Rules, signOf, What } from './parts';
import type { Amounts } from './parts';

type Words = Record<
    | 'title'
    | 'test'
    | 'day'
    | 'details'
    | 'name'
    | 'email'
    | 'paid_with'
    | 'pay'
    | 'choose'
    | 'total'
    | 'cancel'
    | 'cancel_sure'
    | 'withdraw'
    | 'withdraw_check'
    | 'withdraw_receipt'
    | 'withdraw_confirm'
    | 'withdraw_change'
    | 'keep',
    string
>;

/** The page of a booking for who made it: pay, cancel, withdraw. */
export default function Reservation({
    booking,
    rules,
    providers,
    pay,
    cancel,
    withdraw,
    words,
}: {
    booking: {
        number: string;
        isTest: boolean;
        title: string;
        when: string[];
        people: string;
        resource: string | null;
        day: string;
        name: string | null;
        email: string | null;
        /** Null while nothing was paid online. */
        paidWith: string | null;
        state: keyof typeof signOf;
        stateText: string;
        /** Why a person refused it, or null. */
        refusal: string | null;
        /** The answer of the payment service is on its way. */
        isWaiting: boolean;
        amounts: Amounts | null;
    };
    rules: { title: string; lines: string[] } | null;
    providers: { name: string; label: string }[];
    /** Null when it cannot be paid. */
    pay: string | null;
    /** Null when it is too late. "back" is what comes back now, in cents. */
    cancel: { action: string; back: number; text: string } | null;
    /** Null when there is nothing to withdraw from. */
    withdraw: {
        action: string;
        confirm: string | null;
        address: string;
    } | null;
    words: Words;
}) {
    const { errors } = usePage().props;
    const [provider, setProvider] = useState(providers[0]?.name ?? '');

    return (
        <Sheet title={booking.number}>
            {booking.isTest && <p className="mt-3 font-medium">{words.test}</p>}
            <p className="mt-2 text-sm/6 text-current/80">
                {fill(words.day, { day: booking.day })}
            </p>
            <Status sign={signOf[booking.state]}>{booking.stateText}</Status>
            {booking.refusal && (
                <p className="mt-3 max-w-prose text-base/7 whitespace-pre-line">
                    {booking.refusal}
                </p>
            )}
            {booking.isWaiting && <Waiting />}
            <div className="mt-3">
                <FieldError id="booking-error" message={errors.form} />
            </div>

            {withdraw?.confirm && (
                <section
                    aria-labelledby="withdraw-title"
                    className="mt-6 max-w-3xl rounded-lg border bg-card p-5 text-base/7 text-card-foreground"
                >
                    <h2 id="withdraw-title" className="text-lg/7 font-semibold">
                        {words.withdraw}
                    </h2>
                    <p role="status" className="mt-2">
                        {words.withdraw_check}
                    </p>
                    <p className="mt-2 font-medium">
                        {booking.number}, {booking.title}
                        {booking.name && <>, {booking.name}</>}
                    </p>
                    {booking.email && (
                        <p className="mt-2">
                            {fill(words.withdraw_receipt, {
                                email: booking.email,
                            })}
                        </p>
                    )}
                    <div className="mt-4 flex flex-wrap items-center gap-x-6 gap-y-3">
                        <Form action={withdraw.confirm} method="post">
                            {({ processing }) => (
                                <Button disabled={processing} className={main}>
                                    {words.withdraw_confirm}
                                </Button>
                            )}
                        </Form>
                        <a href={safeUrl(withdraw.address)} className={link}>
                            {words.withdraw_change}
                        </a>
                    </div>
                </section>
            )}

            {pay && (
                <Form
                    action={pay}
                    method="post"
                    className="mt-5 max-w-md space-y-4"
                >
                    {({ processing }) => (
                        <>
                            <ProviderChoice
                                providers={providers}
                                label={words.choose}
                                chosen={provider || (providers[0]?.name ?? '')}
                                onChoose={setProvider}
                            />
                            <Button disabled={processing} className={main}>
                                {words.pay}
                            </Button>
                        </>
                    )}
                </Form>
            )}

            <div className="mt-10 grid items-start gap-x-14 gap-y-8 @4xl:grid-cols-[minmax(0,1fr)_22rem]">
                <Part title={words.details} className="mt-0">
                    <What booking={booking} />
                    {rules && <Rules {...rules} />}
                </Part>
                <Aside>
                    {booking.amounts && (
                        <AmountList
                            amounts={booking.amounts}
                            total={words.total}
                        />
                    )}
                    <dl className="space-y-4 text-sm/6 not-first:mt-5 not-first:border-t not-first:pt-5 empty:hidden">
                        {[
                            [words.name, booking.name],
                            [words.email, booking.email],
                            [words.paid_with, booking.paidWith],
                        ].map(
                            ([name, value]) =>
                                value && (
                                    <div key={name}>
                                        <dt className="text-current/80">
                                            {name}
                                        </dt>
                                        <dd>{value}</dd>
                                    </div>
                                ),
                        )}
                    </dl>
                </Aside>
            </div>

            {cancel && (
                // It opens without JavaScript too.
                <details className="mt-10 max-w-3xl text-base/7">
                    <summary className={`${link} w-fit cursor-pointer`}>
                        {words.cancel}
                    </summary>
                    <p className="mt-3">{cancel.text}</p>
                    <Form action={cancel.action} method="post" className="mt-3">
                        {({ processing }) => (
                            <>
                                <input
                                    type="hidden"
                                    name="back"
                                    value={cancel.back}
                                />
                                <Button
                                    variant="outline"
                                    disabled={processing}
                                    className={other}
                                >
                                    {words.cancel_sure}
                                </Button>
                            </>
                        )}
                    </Form>
                </details>
            )}
            {withdraw && !withdraw.confirm && (
                <Form action={withdraw.action} method="post" className="mt-6">
                    {({ processing }) => (
                        <button
                            disabled={processing}
                            className={`${link} min-h-11 cursor-pointer text-base/7`}
                        >
                            {words.withdraw}
                        </button>
                    )}
                </Form>
            )}
            <p className="mt-8 text-sm/6 text-current/80">{words.keep}</p>
        </Sheet>
    );
}

/** Asks again every 4 seconds, for 2 minutes. The server then leads to the thanks, or says what happened. */
function Waiting() {
    const { stop } = usePoll(4000);

    useEffect(() => {
        const end = setTimeout(stop, 120_000);

        return () => clearTimeout(end);
        // Once: "stop" is another function on each render.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    return null;
}
