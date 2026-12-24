import { Form, Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { FieldRow } from '@/components/field-row';
import { Page, PageHeader } from '@/components/page';
import { SectionCard } from '@/components/section-card';
import { StatusBadge } from '@/components/status-badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Violations } from '@/components/violations';
import { digitsOf, priced, written } from '@/pages/modules/shop/amounts';
import {
    day,
    Elsewhere,
    nameOf,
    State,
} from '@/pages/modules/shop/order-parts';
import type { OrderRow } from '@/pages/modules/shop/order-parts';
import { Handled, WithdrawalText } from '@/pages/modules/shop/withdrawal-parts';
import type { WithdrawalRow } from '@/pages/modules/shop/withdrawal-parts';
import { RefundDialog } from '@/pages/modules/shop/refund-dialog';

type Address = {
    name: string;
    company: string | null;
    line1: string;
    line2: string | null;
    postcode: string;
    city: string;
    region: string | null;
    country: string;
};

export type OrderLine = {
    id: number;
    sku: string;
    title: string;
    options: { name: string; value: string }[];
    quantity: number;
    unit_price: number;
    total: number;
    discount: number;
    /** What was paid for all of its pieces. */
    paid: number;
    vat_rate: number;
    withdrawal: boolean;
    available_on: string | null;
    /** Pieces that left the stock for it. */
    taken: number;
    restocked: number;
};

export type Order = OrderRow & {
    email: string | null;
    phone: string | null;
    note: string | null;
    language: string;
    items_total: number;
    discount_total: number;
    discount_code: string | null;
    shipping_total: number;
    /** The cheapest delivery that was offered. */
    standard_shipping: number;
    vat_total: number;
    vat: { rate: number; gross: number; vat: number }[];
    shipping: { kind: string; name: string; place: string | null } | null;
    carrier: string | null;
    tracking: string | null;
    shipped_at: string | null;
    is_anonymised: boolean;
    addresses: { billing?: Address; shipping?: Address };
    lines: OrderLine[];
};

type Payment = {
    id: string;
    title: string;
    status: string;
    amount: number;
    currency: string;
    received: number | null;
    received_currency: string | null;
    charge: string | null;
    error: string | null;
    created_at: string;
    paid_at: string | null;
    /** What arrived and is no part of the order. */
    extra: number;
};

export type Refund = {
    id: string;
    status: 'created' | 'pending' | 'done' | 'failed';
    amount: number;
    currency: string;
    shipping: number;
    lines: { line: number; quantity: number }[];
    free_amount: number;
    reason: string;
    is_outside: boolean;
    error: string | null;
    /** False when it gives back a payment that is no part of the order. */
    is_of_order: boolean;
    created_at: string;
    done_at: string | null;
};

export type OrderProps = {
    /** To the buyer, and to the shop when the kind begins with "shop_". */
    mails: {
        id: number;
        kind: string;
        status: 'waiting' | 'sent' | 'failed';
        error: string | null;
        at: string;
    }[];
    withdrawals: WithdrawalRow[];
    order: Order;
    payments: Payment[];
    refunds: Refund[];
    history: {
        id: number;
        at: string;
        what: string;
        user: string | null;
        data: Record<string, unknown>;
    }[];
    isPaid: boolean;
    mayRefund: boolean;
    /** Whether the password was not typed for a while. */
    isLocked: boolean;
};

const list = '/admin/shop/orders';

const problems: Record<string, string> = {
    amount: 'Another amount or currency arrived than was asked, so the order is not paid. Compare the payment with the provider, then give the money back or write to the buyer.',
    stock: 'It was paid late, and in the meantime some pieces were sold. Send what is there, or find the rest, or give the money back.',
    twice: 'Two payments arrived for this order. Give one back.',
    after_end:
        'Money arrived after the order was cancelled. Give it back, or agree with the buyer.',
    refund: 'Money could not go back, or it is not known whether it did, or one that you wrote down is here twice. Look at the refunds below.',
    dispute:
        'The buyer, or their bank, wants the money back. Answer on the site of the provider: it does not wait long.',
    unreachable:
        'The provider did not answer for a day while somebody was paying. Look at the connection under Integrations.',
};

const paymentStates: Record<string, string> = {
    created: 'Not started',
    open: 'Page open',
    processing: 'On its way',
    paid: 'Paid',
    failed: 'Failed',
    expired: 'Not paid in time',
    review: 'Another amount',
};

const refundStates = {
    created: ['warning', 'No answer yet'],
    pending: ['warning', 'On its way'],
    done: ['positive', 'Done'],
    failed: ['danger', 'Failed'],
} as const;

const reasons: Record<string, string> = {
    withdrawal: 'Withdrawal',
    defect: 'Defect',
    agreement: 'Agreement',
    cancelled: 'Cancelled order',
    outside: 'Made on the site of the provider',
    other: 'Other reason',
};

const mailKinds: Record<string, string> = {
    processing: 'The payment is on its way',
    payment_failed: 'News that the payment did not arrive',
    confirmation: 'Confirmation',
    shipped: 'News that it was sent',
    cancelled: 'News that it was cancelled',
    refunded: 'Refund',
    withdrawal: 'Receipt of the withdrawal',
    shop_order: 'To the shop: a new order',
    shop_problem: 'To the shop: a problem',
    shop_withdrawal: 'To the shop: a withdrawal',
};

const mailStates = {
    waiting: ['warning', 'Waiting'],
    sent: ['positive', 'Sent'],
    failed: ['danger', 'Failed'],
} as const;

const story: Record<string, string> = {
    placed: 'Ordered',
    processing: 'The payment is on its way',
    payment_failed: 'The payment did not arrive',
    paid: 'Paid',
    shipped: 'Marked as sent',
    cancelled: 'Cancelled',
    expired: 'Ended without a payment',
    refunded: 'Money given back',
    problem: 'A problem',
    problem_ended: 'The problem was settled',
    secret: 'The page of the order got another address',
};

export default function OrderPage({
    order,
    payments,
    refunds,
    history,
    mails,
    withdrawals,
    isPaid,
    mayRefund,
    isLocked,
}: OrderProps) {
    const url = `${list}/${order.id}`;
    const price = (amount: number) => priced(amount, order.currency);
    const isPickup = order.shipping?.kind === 'pickup';
    const isLeft =
        refunds
            .filter(
                ({ is_of_order, status }) => is_of_order && status !== 'failed',
            )
            .reduce((sum, { amount }) => sum + amount, 0) < order.total;
    const mayCancel = ['pending', 'paid'].includes(order.status);

    return (
        <>
            <Head title={nameOf(order)} />

            <Page>
                <PageHeader
                    title={nameOf(order)}
                    description={`Ordered on ${day(order.placed_at)}${order.is_test ? ', with test keys: nothing was sold and no money moved' : ''}.`}
                    actions={
                        <div className="flex flex-wrap items-center gap-2">
                            <State order={order} />
                        </div>
                    }
                />

                {order.problem && (
                    <Alert variant="destructive">
                        <AlertTitle>A person must look at it</AlertTitle>
                        <AlertDescription>
                            <p>{problems[order.problem] ?? order.problem}</p>
                            <ConfirmDialog
                                trigger={
                                    <Button size="sm" variant="outline">
                                        It is settled
                                    </Button>
                                }
                                title="Is the problem settled?"
                                description="The order leaves the list of those with a problem. Nothing else changes, and no money moves."
                                confirmLabel="It is settled"
                                tone="default"
                                data={{ problem: order.problem }}
                                form={{
                                    action: `${url}/problem/done`,
                                    method: 'post',
                                }}
                            />
                        </AlertDescription>
                    </Alert>
                )}

                {withdrawals.map((withdrawal) => (
                    <SectionCard
                        key={withdrawal.id}
                        title={
                            withdrawal.is_handled
                                ? 'The buyer withdrew'
                                : 'The buyer withdrew: a person must act'
                        }
                        description="The money is due within 14 days, and you may wait until the articles are back or the buyer shows that they were sent. Nothing goes back by itself."
                        action={
                            !withdrawal.is_handled && (
                                <div className="flex flex-wrap gap-2">
                                    {mayRefund &&
                                        !isLocked &&
                                        isPaid &&
                                        isLeft && (
                                            <RefundDialog
                                                order={order}
                                                refunds={refunds}
                                                url={url}
                                                given={withdrawal.lines ?? []}
                                            />
                                        )}
                                    <Handled url={withdrawal.url} />
                                </div>
                            )
                        }
                    >
                        <WithdrawalText withdrawal={withdrawal} />
                    </SectionCard>
                ))}

                <div className="grid items-start gap-6 lg:grid-cols-[2fr_1fr]">
                    <div className="space-y-6">
                        <SectionCard title="Articles">
                            <ul className="divide-y text-sm/6">
                                {order.lines.map((line) => (
                                    <li
                                        key={line.id}
                                        className="flex justify-between gap-6 py-3 first:pt-0"
                                    >
                                        <div className="min-w-0">
                                            <p className="font-medium wrap-anywhere">
                                                {line.quantity} × {line.title}
                                            </p>
                                            <p className="wrap-anywhere text-muted-foreground">
                                                {[
                                                    line.sku,
                                                    ...line.options.map(
                                                        ({ name, value }) =>
                                                            `${name}: ${value}`,
                                                    ),
                                                    `VAT ${rate(line.vat_rate)}%`,
                                                ].join(', ')}
                                            </p>
                                            {line.available_on && (
                                                <p>
                                                    Announced for{' '}
                                                    {line.available_on}.{' '}
                                                    {line.taken} of{' '}
                                                    {line.quantity} were there.
                                                </p>
                                            )}
                                            {!line.withdrawal && (
                                                <p>No right of withdrawal.</p>
                                            )}
                                        </div>
                                        <p className="shrink-0 tabular-nums">
                                            {price(line.total)}
                                        </p>
                                    </li>
                                ))}
                            </ul>
                            <dl className="border-t pt-3 text-sm/6 tabular-nums">
                                {order.discount_total > 0 && (
                                    <Amount
                                        label={`Discount${order.discount_code ? ` ${order.discount_code}` : ''}`}
                                    >
                                        -{price(order.discount_total)}
                                    </Amount>
                                )}
                                <Amount
                                    label={order.shipping?.name ?? 'Delivery'}
                                >
                                    {price(order.shipping_total)}
                                </Amount>
                                <Amount label="Total" isStrong>
                                    {price(order.total)}
                                </Amount>
                                {order.vat.map((row) => (
                                    <Amount
                                        key={row.rate}
                                        label={`of which VAT ${rate(row.rate)}%`}
                                    >
                                        {price(row.vat)}
                                    </Amount>
                                ))}
                                {order.refunded_total > 0 && (
                                    <Amount label="Given back" isStrong>
                                        -{price(order.refunded_total)}
                                    </Amount>
                                )}
                            </dl>
                        </SectionCard>

                        <SectionCard
                            title="Payments and refunds"
                            action={
                                mayRefund &&
                                (isPaid ||
                                    mayCancel ||
                                    payments.some(({ extra }) => extra > 0)) &&
                                (isLocked ? (
                                    <Button size="sm" variant="outline" asChild>
                                        <Link href={`${url}/unlock`}>
                                            Type your password to refund or
                                            cancel
                                        </Link>
                                    </Button>
                                ) : (
                                    <div className="flex flex-wrap gap-2">
                                        {isPaid && isLeft && (
                                            <RefundDialog
                                                order={order}
                                                refunds={refunds}
                                                url={url}
                                            />
                                        )}
                                        {mayCancel && (
                                            <ConfirmDialog
                                                trigger={
                                                    <Button
                                                        size="sm"
                                                        variant="ghost"
                                                        className="text-danger hover:bg-danger-soft hover:text-danger"
                                                    >
                                                        Cancel order
                                                    </Button>
                                                }
                                                title="Cancel the order?"
                                                description={
                                                    isPaid
                                                        ? 'All that was paid and not given back yet goes back to the buyer, and the pieces go back into the stock. This cannot be undone.'
                                                        : 'Nobody can pay it any more. This cannot be undone.'
                                                }
                                                confirmLabel="Cancel order"
                                                form={{
                                                    action: `${url}/cancel`,
                                                    method: 'post',
                                                }}
                                            />
                                        )}
                                    </div>
                                ))
                            }
                        >
                            <ul className="divide-y text-sm/6">
                                {payments.map((payment) => (
                                    <li key={payment.id} className="py-3">
                                        <Row
                                            badge={
                                                <StatusBadge
                                                    tone={
                                                        payment.status ===
                                                        'paid'
                                                            ? 'positive'
                                                            : payment.status ===
                                                                'review'
                                                              ? 'danger'
                                                              : 'neutral'
                                                    }
                                                >
                                                    {paymentStates[
                                                        payment.status
                                                    ] ?? payment.status}
                                                </StatusBadge>
                                            }
                                        >
                                            {payment.title},{' '}
                                            {priced(
                                                payment.amount,
                                                payment.currency,
                                            )}
                                            ,{' '}
                                            {day(
                                                payment.paid_at ??
                                                    payment.created_at,
                                            )}
                                        </Row>
                                        {payment.status === 'review' &&
                                            payment.received !== null && (
                                                <p>
                                                    Arrived:{' '}
                                                    {priced(
                                                        payment.received,
                                                        payment.received_currency ??
                                                            payment.currency,
                                                    )}
                                                </p>
                                            )}
                                        {payment.charge && (
                                            <p className="wrap-anywhere text-muted-foreground">
                                                At the provider:{' '}
                                                {payment.charge}
                                            </p>
                                        )}
                                        {payment.error && (
                                            <p className="text-danger">
                                                {payment.error}
                                            </p>
                                        )}
                                        <div className="mt-1 flex flex-wrap gap-2">
                                            {mayRefund &&
                                                ![
                                                    'created',
                                                    'paid',
                                                    'review',
                                                ].includes(payment.status) && (
                                                    <AskAgain
                                                        action={`${url}/payments/${payment.id}/ask`}
                                                    />
                                                )}
                                            {mayRefund &&
                                                !isLocked &&
                                                payment.extra > 0 && (
                                                    <GiveBack
                                                        url={`${url}/payments/${payment.id}/refund`}
                                                        amount={priced(
                                                            payment.extra,
                                                            payment.received_currency ??
                                                                payment.currency,
                                                        )}
                                                        seen={refunds.length}
                                                    />
                                                )}
                                        </div>
                                    </li>
                                ))}
                                {refunds.map((refund) => {
                                    const [tone, text] =
                                        refundStates[refund.status];

                                    return (
                                        <li key={refund.id} className="py-3">
                                            <Row
                                                badge={
                                                    <StatusBadge tone={tone}>
                                                        {text}
                                                    </StatusBadge>
                                                }
                                            >
                                                Refund of{' '}
                                                {priced(
                                                    refund.amount,
                                                    refund.currency,
                                                )}
                                                ,{' '}
                                                {day(
                                                    refund.done_at ??
                                                        refund.created_at,
                                                )}
                                            </Row>
                                            <p className="text-muted-foreground">
                                                {[
                                                    reasons[refund.reason] ??
                                                        refund.reason,
                                                    ...refund.lines.map(
                                                        ({ line, quantity }) =>
                                                            `${quantity} × ${order.lines.find(({ id }) => id === line)?.sku ?? line}`,
                                                    ),
                                                    refund.shipping > 0 &&
                                                        `delivery ${price(refund.shipping)}`,
                                                    refund.is_outside &&
                                                        refund.reason !==
                                                            'outside' &&
                                                        'given back in another way',
                                                    !refund.is_of_order &&
                                                        'of a payment that is no part of the order',
                                                ]
                                                    .filter(Boolean)
                                                    .join(', ')}
                                            </p>
                                            {refund.error && (
                                                <p className="text-danger">
                                                    {refund.error}
                                                </p>
                                            )}
                                            {mayRefund &&
                                                ['created', 'pending'].includes(
                                                    refund.status,
                                                ) && (
                                                    <AskAgain
                                                        action={`${url}/refunds/${refund.id}/ask`}
                                                    />
                                                )}
                                        </li>
                                    );
                                })}
                            </ul>
                        </SectionCard>

                        {mails.length > 0 && (
                            <SectionCard title="Mails">
                                <ul className="divide-y text-sm/6">
                                    {mails.map((mail) => (
                                        <li key={mail.id} className="py-3">
                                            <Row
                                                badge={
                                                    <StatusBadge
                                                        tone={
                                                            mailStates[
                                                                mail.status
                                                            ][0]
                                                        }
                                                    >
                                                        {
                                                            mailStates[
                                                                mail.status
                                                            ][1]
                                                        }
                                                    </StatusBadge>
                                                }
                                            >
                                                {mailKinds[mail.kind] ??
                                                    mail.kind}
                                                , {day(mail.at)}
                                            </Row>
                                            {mail.error && (
                                                <p className="text-danger">
                                                    {mail.error}
                                                </p>
                                            )}
                                            {mail.status !== 'waiting' && (
                                                <AskAgain
                                                    action={`${url}/mails/${mail.id}/again`}
                                                    label="Send again"
                                                />
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            </SectionCard>
                        )}

                        <SectionCard title="What happened">
                            <ol className="space-y-2 text-sm/6">
                                {history.map((entry) => (
                                    <li
                                        key={entry.id}
                                        className="flex flex-wrap justify-between gap-x-6"
                                    >
                                        <span>
                                            {entry.data.undone === true
                                                ? 'Marked as not sent'
                                                : (story[entry.what] ??
                                                  entry.what)}
                                            {entry.what === 'problem' &&
                                                `: ${String(entry.data.problem)}`}
                                            {entry.user && `, ${entry.user}`}
                                        </span>
                                        <span className="text-muted-foreground">
                                            {day(entry.at)}
                                        </span>
                                    </li>
                                ))}
                            </ol>
                        </SectionCard>
                    </div>

                    <div className="space-y-6">
                        <SectionCard
                            title={isPickup ? 'Pickup' : 'Delivery'}
                            footer={
                                order.status === 'shipped' && (
                                    <ConfirmDialog
                                        trigger={
                                            <Button size="sm" variant="outline">
                                                {isPickup
                                                    ? 'It was not handed over'
                                                    : 'It was not sent'}
                                            </Button>
                                        }
                                        title="Take the mark back?"
                                        description="The order is again among those to send. The buyer is not told."
                                        confirmLabel="Take it back"
                                        tone="default"
                                        form={{
                                            action: `${url}/unship`,
                                            method: 'post',
                                        }}
                                    />
                                )
                            }
                        >
                            <div className="space-y-4 text-sm/6">
                                {isPickup ? (
                                    <p className="whitespace-pre-line">
                                        {order.shipping?.place}
                                    </p>
                                ) : (
                                    <AddressText
                                        address={order.addresses.shipping}
                                    />
                                )}
                                {order.status === 'paid' && (
                                    <ShipForm url={url} isPickup={isPickup} />
                                )}
                                {order.shipped_at && (
                                    <div>
                                        <p>
                                            {isPickup ? 'Handed over' : 'Sent'}{' '}
                                            on {day(order.shipped_at)}
                                            {order.carrier &&
                                                `, ${order.carrier}`}
                                        </p>
                                        {order.tracking && (
                                            <p className="wrap-anywhere">
                                                {/^https:\/\/\S+$/.test(
                                                    order.tracking,
                                                ) ? (
                                                    <a
                                                        href={order.tracking}
                                                        target="_blank"
                                                        rel="noreferrer noopener"
                                                        className="font-medium underline underline-offset-4"
                                                    >
                                                        {order.tracking}
                                                    </a>
                                                ) : (
                                                    order.tracking
                                                )}
                                            </p>
                                        )}
                                    </div>
                                )}
                            </div>
                        </SectionCard>

                        <SectionCard
                            title="Buyer"
                            footer={
                                mayRefund &&
                                order.status !== 'pending' &&
                                !order.is_anonymised && (
                                    <ConfirmDialog
                                        trigger={
                                            <Button size="sm" variant="ghost">
                                                Change the address of its page
                                            </Button>
                                        }
                                        title="Give the page of the order another address?"
                                        description="Whoever has the old one, the buyer too, sees the order no more. Do it when somebody else got it."
                                        confirmLabel="Change it"
                                        form={{
                                            action: `${url}/secret`,
                                            method: 'post',
                                        }}
                                    />
                                )
                            }
                        >
                            {order.is_anonymised ? (
                                <p className="text-sm/6">
                                    The name, the addresses and the email are
                                    gone, because the years under Selling are
                                    over.
                                </p>
                            ) : (
                                <div className="space-y-4 text-sm/6 wrap-anywhere">
                                    <AddressText
                                        address={order.addresses.billing}
                                    />
                                    <p>
                                        {order.email}
                                        {order.phone && (
                                            <span className="block">
                                                {order.phone}
                                            </span>
                                        )}
                                        <span className="block text-muted-foreground">
                                            Language: {order.language}
                                        </span>
                                    </p>
                                    {order.note && (
                                        <p className="whitespace-pre-line">
                                            {order.note}
                                        </p>
                                    )}
                                </div>
                            )}
                        </SectionCard>
                    </div>
                </div>
            </Page>
        </>
    );
}

const rate = (value: number) => String(Number(written(value, digitsOf('EUR'))));

const Row = ({
    badge,
    children,
}: {
    badge: ReactNode;
    children: ReactNode;
}) => (
    <div className="flex flex-wrap items-center justify-between gap-x-6 gap-y-1">
        <p className="tabular-nums">{children}</p>
        {badge}
    </div>
);

const Amount = ({
    label,
    isStrong,
    children,
}: {
    label: string;
    isStrong?: boolean;
    children: ReactNode;
}) => (
    <div
        className={`flex justify-between gap-6 ${isStrong ? 'font-semibold' : ''}`}
    >
        <dt>{label}</dt>
        <dd>{children}</dd>
    </div>
);

const AddressText = ({ address }: { address?: Address }) =>
    address ? (
        <address className="wrap-anywhere not-italic">
            {[
                address.name,
                address.company,
                address.line1,
                address.line2,
                `${address.postcode} ${address.city}${address.region ? ` (${address.region})` : ''}`,
                address.country,
            ]
                .filter(Boolean)
                .map((line, index) => (
                    <span key={index} className="block">
                        {line}
                    </span>
                ))}
        </address>
    ) : null;

function AskAgain({
    action,
    label = 'Ask the provider again',
}: {
    action: string;
    label?: string;
}) {
    return (
        <Form action={action} method="post" options={{ preserveScroll: true }}>
            {({ processing, errors }) => (
                <>
                    <Button size="sm" variant="outline" disabled={processing}>
                        {label}
                    </Button>
                    <Violations errors={errors} />
                </>
            )}
        </Form>
    );
}

function GiveBack({
    url,
    amount,
    seen,
}: {
    url: string;
    amount: string;
    seen: number;
}) {
    const [elsewhere, setElsewhere] = useState(false);

    return (
        <ConfirmDialog
            trigger={
                <Button size="sm" variant="outline">
                    Give {amount} back
                </Button>
            }
            title={`Give ${amount} back?`}
            description="This payment is no part of the order, so all of it goes back. The order does not change."
            confirmLabel="Give it back"
            data={{ seen, elsewhere }}
            form={{ action: url, method: 'post' }}
        >
            <Elsewhere checked={elsewhere} onChange={setElsewhere} />
        </ConfirmDialog>
    );
}

function ShipForm({ url, isPickup }: { url: string; isPickup: boolean }) {
    return (
        <Form
            action={`${url}/ship`}
            method="post"
            options={{ preserveScroll: true }}
            className="space-y-4"
        >
            {({ processing, errors }) => (
                <>
                    {!isPickup &&
                        (['carrier', 'tracking'] as const).map((name) => (
                            <FieldRow
                                key={name}
                                id={name}
                                label={
                                    name === 'carrier'
                                        ? 'Carrier'
                                        : 'Tracking code or address'
                                }
                                error={errors[name]}
                            >
                                {(control) => (
                                    <Input
                                        {...control}
                                        name={name}
                                        maxLength={
                                            name === 'carrier' ? 100 : 300
                                        }
                                    />
                                )}
                            </FieldRow>
                        ))}
                    <Violations
                        errors={errors.status ? { status: errors.status } : {}}
                    />
                    <p className="text-muted-foreground">
                        The buyer gets a mail about it.
                    </p>
                    <Button disabled={processing}>
                        {isPickup ? 'Mark as handed over' : 'Mark as sent'}
                    </Button>
                </>
            )}
        </Form>
    );
}

OrderPage.layout = {
    breadcrumbs: [
        { title: 'Orders', href: list },
        { title: 'Order', href: list },
    ],
};
