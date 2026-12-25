import { Form, usePage, usePoll } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import { safeUrl } from '@/lib/safe-url';
import {
    AmountList,
    Aside,
    FieldError,
    fill,
    LineList,
    link,
    main,
    other,
    Part,
    ProviderChoice,
    Sheet,
    signOf,
    Status,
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
    | 'paid_with'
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
        /** Null while it is not paid. */
        paidWith: string | null;
        /** What went back to the buyer. */
        refunded: string | null;
        /** Null for an order from before the shop had ways. */
        way: Way | null;
        address: string[];
        state: keyof typeof signOf;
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
            <Status sign={signOf[order.state]}>{order.stateText}</Status>
            {order.isWaiting && <Waiting />}

            <FieldError id="order-error" message={errors.form} />
            {(pay || giveUp) && (
                <div className="mt-5 flex flex-wrap items-end gap-3">
                    {pay && (
                        // Its button stands in the row of the other one.
                        <Form action={pay} method="post" className="contents">
                            {({ processing }) => (
                                <>
                                    <div className="mb-1 w-full *:max-w-md">
                                        <ProviderChoice
                                            providers={providers}
                                            label={words.choose}
                                            chosen={
                                                provider ||
                                                (providers[0]?.name ?? '')
                                            }
                                            onChoose={setProvider}
                                        />
                                    </div>
                                    <Button
                                        disabled={processing}
                                        className={main}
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
                                    className={`${other} h-12`}
                                >
                                    {words.give_up}
                                </Button>
                            )}
                        </Form>
                    )}
                </div>
            )}

            <div className="mt-10 grid items-start gap-x-14 gap-y-8 @4xl:grid-cols-[minmax(0,1fr)_22rem]">
                <Part title={words.articles} className="mt-0">
                    <LineList lines={order.lines} count={words.quantity} />
                </Part>
                <Aside>
                    <AmountList amounts={order.amounts} words={words} />
                    {order.refunded && (
                        <p className="mt-2 flex justify-between gap-6 text-base/7 tabular-nums">
                            <span>{words.refunded}</span>
                            <span>{order.refunded}</span>
                        </p>
                    )}
                    <dl className="mt-5 space-y-4 border-t pt-5 text-sm/6 empty:hidden">
                        {order.paidWith && (
                            <div>
                                <dt className="text-current/80">
                                    {words.paid_with}
                                </dt>
                                <dd>{order.paidWith}</dd>
                            </div>
                        )}
                        {order.way && (
                            <div>
                                <dt className="text-current/80">{words.how}</dt>
                                <dd>
                                    {order.way.name}
                                    <WayText way={order.way} />
                                </dd>
                            </div>
                        )}
                        {order.address.length > 0 && (
                            <div>
                                <dt className="text-current/80">
                                    {words.address}
                                </dt>
                                <dd className="whitespace-pre-line">
                                    {order.address.join('\n')}
                                </dd>
                            </div>
                        )}
                        {order.email && (
                            <div>
                                <dt className="text-current/80">
                                    {words.email}
                                </dt>
                                <dd>{order.email}</dd>
                            </div>
                        )}
                    </dl>
                </Aside>
            </div>
            {withdraw && (
                <p className="mt-10 text-base/7">
                    <a href={safeUrl(withdraw)} className={link}>
                        {words.withdraw}
                    </a>
                </p>
            )}
            <p className="mt-6 text-sm/6 text-current/80">{words.keep}</p>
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
