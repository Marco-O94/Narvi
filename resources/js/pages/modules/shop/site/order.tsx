import { Form, usePage, usePoll } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import { safeUrl } from '@/lib/safe-url';
import {
    AmountList,
    FieldError,
    fill,
    LineList,
    link,
    ProviderChoice,
    Sheet,
    WayText,
} from './parts';
import type { Amounts, Line, Way } from './parts';

type Words = Record<
    | 'title'
    | 'number'
    | 'test'
    | 'day'
    | 'pay'
    | 'choose'
    | 'give_up'
    | 'articles'
    | 'quantity'
    | 'discount'
    | 'shipping'
    | 'total'
    | 'how'
    | 'address'
    | 'email'
    | 'refunded'
    | 'withdraw'
    | 'keep',
    string
>;

export default function Order({
    order,
    providers,
    pay,
    giveUp,
    withdraw,
    words,
}: {
    order: {
        number: number | null;
        isTest: boolean;
        day: string;
        email: string | null;
        lines: Line[];
        amounts: Amounts;
        /** What went back to the buyer. */
        refunded: string | null;
        /** Null for an order from before the shop had ways. */
        way: Way | null;
        address: string[];
        state: string;
        stateText: string;
        /** The answer of the payment service is on its way. */
        isWaiting: boolean;
    };
    providers: { name: string; label: string }[];
    /** Null when it cannot be paid. */
    pay: string | null;
    giveUp: string | null;
    /** Null when there is nothing to withdraw from, or no longer. */
    withdraw: string | null;
    words: Words;
}) {
    const { errors } = usePage().props;
    const [provider, setProvider] = useState(providers[0]?.name ?? '');

    return (
        <Sheet
            title={
                order.number === null
                    ? words.title
                    : fill(words.number, { number: order.number })
            }
        >
            {order.isTest && <p className="mt-3 font-medium">{words.test}</p>}
            <p className="mt-2 text-sm/6 text-current/80">
                {fill(words.day, { day: order.day })}
            </p>
            <p role="status" className="mt-6 text-lg/7 font-medium">
                {order.stateText}
            </p>
            {order.isWaiting && <Waiting />}

            <FieldError id="order-error" message={errors.form} />
            {(pay || giveUp) && (
                <div className="mt-5 flex flex-wrap items-end gap-3">
                    {pay && (
                        <Form action={pay} method="post" className="space-y-4">
                            {({ processing }) => (
                                <>
                                    <ProviderChoice
                                        providers={providers}
                                        label={words.choose}
                                        chosen={
                                            provider ||
                                            (providers[0]?.name ?? '')
                                        }
                                        onChoose={setProvider}
                                    />
                                    <Button
                                        disabled={processing}
                                        className="h-12 px-8 text-base font-semibold"
                                    >
                                        {words.pay}
                                    </Button>
                                </>
                            )}
                        </Form>
                    )}
                    {giveUp && (
                        <Form action={giveUp} method="post">
                            {({ processing }) => (
                                <Button
                                    variant="outline"
                                    disabled={processing}
                                    className="h-12 px-5 text-base"
                                >
                                    {words.give_up}
                                </Button>
                            )}
                        </Form>
                    )}
                </div>
            )}

            <section className="mt-10">
                <h2 className="mb-3 text-xl/8 font-semibold">
                    {words.articles}
                </h2>
                <LineList lines={order.lines} count={words.quantity} />
                <AmountList amounts={order.amounts} words={words} />
                {order.refunded && (
                    <p className="mt-2 flex justify-between gap-6 text-base/7">
                        <span>{words.refunded}</span>
                        <span>{order.refunded}</span>
                    </p>
                )}
            </section>

            <dl className="mt-10 grid gap-8 text-base/7 @2xl:grid-cols-2">
                {order.way && (
                    <div>
                        <dt className="font-semibold">{words.how}</dt>
                        <dd>
                            {order.way.name}
                            <WayText way={order.way} />
                        </dd>
                    </div>
                )}
                {order.address.length > 0 && (
                    <div>
                        <dt className="font-semibold">{words.address}</dt>
                        <dd className="whitespace-pre-line">
                            {order.address.join('\n')}
                        </dd>
                    </div>
                )}
                {order.email && (
                    <div>
                        <dt className="font-semibold">{words.email}</dt>
                        <dd>{order.email}</dd>
                    </div>
                )}
            </dl>
            {withdraw && (
                <p className="mt-10 text-base/7">
                    <a href={safeUrl(withdraw)} className={link}>
                        {words.withdraw}
                    </a>
                </p>
            )}
            <p className="mt-10 text-sm/6 text-current/80">{words.keep}</p>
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
