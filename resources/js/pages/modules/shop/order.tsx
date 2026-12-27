import { Head, Link } from '@inertiajs/react';
import {
    Ban,
    CreditCard,
    History as HistoryIcon,
    KeyRound,
    Link2,
    Mail,
    OctagonAlert,
    Package,
    Store,
    Truck,
    Undo2,
    UserRound,
} from 'lucide-react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import {
    DataCell,
    DataTable,
    DataTableRow,
    NameCell,
} from '@/components/data-table';
import { FieldRow } from '@/components/field-row';
import { Form } from '@/components/form';
import {
    Amount,
    AskAgain,
    GiveBack,
    Row,
    SendAgain,
    useLast,
} from '@/components/money-parts';
import { Columns, Page, PageHeader } from '@/components/page';
import { RowMenu } from '@/components/row-menu';
import { SectionCard } from '@/components/section-card';
import { StatusBadge } from '@/components/status-badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Violations } from '@/components/violations';
import { languageName } from '@/lib/language';
import { dateOf, day, priced, rateOf } from '@/pages/modules/shop/amounts';
import { nameOf, State } from '@/pages/modules/shop/order-parts';
import type { OrderRow } from '@/pages/modules/shop/order-parts';
import { useDialogs } from '@/components/form-dialog';
import { Handled, WithdrawalText } from '@/pages/modules/shop/withdrawal-parts';
import type { WithdrawalRow } from '@/pages/modules/shop/withdrawal-parts';
import { RefundDialog } from '@/pages/modules/shop/refund-dialog';
import { msg, t } from '@/lib/t';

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
    amount: msg(
        'Another amount or currency arrived than was asked, so the order is not paid. Compare the payment with the provider, then give the money back or write to the buyer.',
    ),
    stock: msg(
        'It was paid late, and in the meantime some pieces were sold. Send what is there, or find the rest, or give the money back.',
    ),
    twice: msg('Two payments arrived for this order. Give one back.'),
    after_end: msg(
        'Money arrived after the order was cancelled. Give it back, or agree with the buyer.',
    ),
    refund: msg(
        'Money could not go back, or it is not known whether it did, or one that you wrote down is here twice. Look at the refunds below.',
    ),
    dispute: msg(
        'The buyer, or their bank, wants the money back. Answer on the site of the provider: it does not wait long.',
    ),
    unreachable: msg(
        'The provider did not answer for a day while somebody was paying. Look at the connection under Integrations.',
    ),
};

/** The same, for the history. */
const problemNames: Record<string, string> = {
    amount: msg('another amount arrived'),
    stock: msg('some pieces were sold meanwhile'),
    twice: msg('paid twice'),
    after_end: msg('paid after the end'),
    refund: msg('a refund failed'),
    dispute: msg('the buyer disputes it'),
    unreachable: msg('the provider did not answer'),
};

const paymentStates: Record<string, string> = {
    created: msg('Not started', 'payment'),
    open: msg('Page open', 'payment'),
    processing: msg('On its way', 'payment'),
    paid: msg('Paid', 'payment'),
    failed: msg('Failed', 'payment'),
    expired: msg('Not paid in time', 'payment'),
    review: msg('Another amount', 'payment'),
};

const refundStates = {
    created: ['waits', msg('No answer yet', 'refund')],
    pending: ['waits', msg('On its way', 'refund')],
    done: ['done', msg('Done', 'refund')],
    failed: ['error', msg('Failed', 'refund')],
} as const;

const reasons: Record<string, string> = {
    withdrawal: msg('Withdrawal'),
    defect: msg('Defect'),
    agreement: msg('Agreement'),
    cancelled: msg('Cancelled order'),
    outside: msg('Made on the site of the provider'),
    other: msg('Other reason'),
};

const mailKinds: Record<string, string> = {
    processing: msg('The payment is on its way'),
    payment_failed: msg('News that the payment did not arrive'),
    confirmation: msg('Confirmation'),
    shipped: msg('News that it was sent'),
    cancelled: msg('News that it was cancelled', 'order'),
    refunded: msg('Refund'),
    withdrawal: msg('Receipt of the withdrawal'),
    shop_order: msg('To the shop: a new order'),
    shop_problem: msg('To the shop: a problem'),
    shop_withdrawal: msg('To the shop: a withdrawal'),
};

const mailStates = {
    waiting: ['waits', msg('Waiting', 'mail')],
    failed: ['error', msg('Failed', 'mail')],
} as const;

const story: Record<string, string> = {
    placed: msg('Ordered'),
    processing: msg('The payment is on its way'),
    payment_failed: msg('The payment did not arrive'),
    paid: msg('Paid', 'order'),
    shipped: msg('Marked as sent'),
    cancelled: msg('Cancelled', 'order'),
    expired: msg('Ended without a payment'),
    refunded: msg('Money given back'),
    problem: msg('A problem'),
    problem_ended: msg('The problem was settled'),
    secret: msg('The page of the order got another address'),
};

/** The English of a code of the server, or the code itself when there is none. */
const wordFor = (texts: Record<string, string>, code: string) =>
    texts[code] ?? code;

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
    const [events, moreEvents] = useLast(history, 'events');
    const [shownMails, moreMails] = useLast(
        mails,
        'mails',
        ({ status }) => status === 'failed',
    );
    const price = (amount: number) => priced(amount, order.currency);
    const isPickup = order.shipping?.kind === 'pickup';
    const unship = t(isPickup ? 'Mark as not handed over' : 'Mark as not sent');
    const isLeft =
        refunds
            .filter(
                ({ is_of_order, status }) => is_of_order && status !== 'failed',
            )
            .reduce((sum, { amount }) => sum + amount, 0) < order.total;
    const mayCancel = ['pending', 'paid'].includes(order.status);
    const mayRenew =
        mayRefund && order.status !== 'pending' && !order.is_anonymised;
    const mayUnship = order.status === 'shipped';
    const mayMoveMoney =
        mayRefund &&
        ((isPaid && isLeft) ||
            mayCancel ||
            payments.some(({ extra }) => extra > 0));
    const { show, dialog } = useDialogs<'cancel' | 'secret' | 'unship'>();

    return (
        <>
            <Head title={nameOf(order)} />

            <Page>
                <PageHeader
                    title={nameOf(order)}
                    description={t(
                        order.is_test
                            ? 'Ordered on :date, with test keys: nothing was sold and no money moved.'
                            : 'Ordered on :date.',
                        { date: day(order.placed_at) },
                    )}
                    status={<State order={order} />}
                    actions={
                        <>
                            {(mayUnship ||
                                mayRenew ||
                                (mayMoveMoney && mayCancel && !isLocked)) && (
                                <RowMenu
                                    label={t('More actions for :name', {
                                        name: nameOf(order),
                                    })}
                                    boxed
                                >
                                    {mayUnship && (
                                        <DropdownMenuItem
                                            onSelect={() => show('unship')}
                                        >
                                            <Undo2 aria-hidden="true" />
                                            {unship}
                                        </DropdownMenuItem>
                                    )}
                                    {mayRenew && (
                                        <DropdownMenuItem
                                            onSelect={() => show('secret')}
                                        >
                                            <Link2 aria-hidden="true" />
                                            {t(
                                                'Change the address of its page',
                                            )}
                                        </DropdownMenuItem>
                                    )}
                                    {mayRefund && mayCancel && !isLocked && (
                                        <DropdownMenuItem
                                            variant="destructive"
                                            onSelect={() => show('cancel')}
                                        >
                                            <Ban aria-hidden="true" />
                                            {t('Cancel order')}
                                        </DropdownMenuItem>
                                    )}
                                </RowMenu>
                            )}
                            {mayMoveMoney && isLocked && (
                                <Button variant="outline" asChild>
                                    <Link href={`${url}/unlock`}>
                                        <KeyRound aria-hidden="true" />
                                        {t(
                                            'Type your password to refund or cancel',
                                        )}
                                    </Link>
                                </Button>
                            )}
                            {mayRefund && isPaid && isLeft && !isLocked && (
                                <RefundDialog
                                    order={order}
                                    refunds={refunds}
                                    url={url}
                                />
                            )}
                        </>
                    }
                />
                <ConfirmDialog
                    {...dialog('cancel')}
                    title={t('Cancel the order?')}
                    description={t(
                        isPaid
                            ? 'All that was paid and not given back yet goes back to the buyer, and the pieces go back into the stock. This cannot be undone.'
                            : 'Nobody can pay it any more. This cannot be undone.',
                    )}
                    confirmLabel={t('Cancel order')}
                    dismissLabel={t('Back')}
                    form={{ action: `${url}/cancel`, method: 'post' }}
                />
                <ConfirmDialog
                    {...dialog('secret')}
                    title={t('Give the page of the order another address?')}
                    description={t(
                        'Whoever has the old one, the buyer too, sees the order no more. Do it when somebody else got it.',
                    )}
                    confirmLabel={t('Change address')}
                    form={{ action: `${url}/secret`, method: 'post' }}
                />
                <ConfirmDialog
                    {...dialog('unship')}
                    title={t(
                        isPickup
                            ? 'Mark as not handed over?'
                            : 'Mark as not sent?',
                    )}
                    description={t(
                        'The order is again among those to send. The buyer is not told.',
                    )}
                    confirmLabel={unship}
                    tone="default"
                    form={{ action: `${url}/unship`, method: 'post' }}
                />

                {order.problem && (
                    <Alert variant="destructive">
                        <OctagonAlert aria-hidden="true" />
                        <AlertTitle>{t('A person must look at it')}</AlertTitle>
                        <AlertDescription>
                            <p>
                                {problems[order.problem]
                                    ? t(problems[order.problem])
                                    : order.problem}
                            </p>
                            <ConfirmDialog
                                trigger={
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        className="mt-1 text-foreground"
                                    >
                                        {t('Mark as settled')}
                                    </Button>
                                }
                                title={t('Is the problem settled?')}
                                description={t(
                                    'The order leaves the list of those with a problem. Nothing else changes, and no money moves.',
                                )}
                                confirmLabel={t('Mark as settled')}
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
                        icon={Undo2}
                        title={t(
                            withdrawal.is_handled
                                ? 'Withdrawal'
                                : 'Withdrawal to settle',
                        )}
                        description={
                            !withdrawal.is_handled &&
                            t(
                                'The money is due within 14 days, and you may wait until the products are back or the buyer shows that they were sent. Nothing goes back by itself.',
                            )
                        }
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

                <Columns
                    aside={
                        <>
                            <SectionCard
                                icon={isPickup ? Store : Truck}
                                title={t(isPickup ? 'Pickup' : 'Delivery')}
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
                                        <ShipForm
                                            url={url}
                                            isPickup={isPickup}
                                        />
                                    )}
                                    {order.shipped_at && (
                                        <div>
                                            <p>
                                                {t(
                                                    isPickup
                                                        ? 'Handed over on :date'
                                                        : 'Sent on :date',
                                                    {
                                                        date: day(
                                                            order.shipped_at,
                                                        ),
                                                    },
                                                )}
                                                {order.carrier &&
                                                    `, ${order.carrier}`}
                                            </p>
                                            {order.tracking && (
                                                <p className="wrap-anywhere">
                                                    {/^https:\/\/\S+$/.test(
                                                        order.tracking,
                                                    ) ? (
                                                        <a
                                                            href={
                                                                order.tracking
                                                            }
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

                            <SectionCard icon={UserRound} title={t('Buyer')}>
                                {order.is_anonymised ? (
                                    <p className="text-sm/6">
                                        {t(
                                            'The name, the addresses and the email are gone, because the years under Selling are over.',
                                        )}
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
                                                {t('Language: :language', {
                                                    language: languageName(
                                                        order.language,
                                                    ),
                                                })}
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
                        </>
                    }
                >
                    <SectionCard icon={Package} title={t('Products')} flush>
                        <DataTable
                            className="min-w-130"
                            columns={[
                                { title: t('Product'), width: '55%' },
                                { title: t('Quantity'), numeric: true },
                                { title: t('Price'), numeric: true },
                                { title: t('Total'), numeric: true },
                            ]}
                        >
                            {order.lines.map((line) => (
                                <DataTableRow key={line.id}>
                                    <NameCell
                                        title={line.title}
                                        meta={
                                            <>
                                                {[
                                                    line.sku,
                                                    ...line.options.map(
                                                        ({ name, value }) =>
                                                            `${name}: ${value}`,
                                                    ),
                                                    // With one rate the totals say it.
                                                    order.vat.length > 1 &&
                                                        t('VAT :rate%', {
                                                            rate: rateOf(
                                                                line.vat_rate,
                                                            ),
                                                        }),
                                                    !line.withdrawal &&
                                                        t(
                                                            'no right of withdrawal',
                                                        ),
                                                ]
                                                    .filter(Boolean)
                                                    .join(', ')}
                                                {line.available_on && (
                                                    <span className="block">
                                                        {t(
                                                            'Announced for :date, :taken of :quantity in stock when ordered',
                                                            {
                                                                date: dateOf(
                                                                    `${line.available_on}T00:00`,
                                                                ),
                                                                taken: line.taken,
                                                                quantity:
                                                                    line.quantity,
                                                            },
                                                        )}
                                                    </span>
                                                )}
                                            </>
                                        }
                                    />
                                    <DataCell numeric>{line.quantity}</DataCell>
                                    <DataCell numeric quiet>
                                        {price(line.unit_price)}
                                    </DataCell>
                                    <DataCell numeric>
                                        {price(line.total)}
                                    </DataCell>
                                </DataTableRow>
                            ))}
                        </DataTable>
                        <dl className="border-t px-5 py-3 text-sm/6 tabular-nums md:px-6 [&>div]:ml-auto [&>div]:max-w-sm">
                            {order.discount_total > 0 && (
                                <Amount
                                    label={
                                        order.discount_code
                                            ? t('Discount :code', {
                                                  code: order.discount_code,
                                              })
                                            : t('Discount')
                                    }
                                >
                                    -{price(order.discount_total)}
                                </Amount>
                            )}
                            <Amount
                                label={order.shipping?.name ?? t('Delivery')}
                            >
                                {price(order.shipping_total)}
                            </Amount>
                            <Amount label={t('Total')} isStrong>
                                {price(order.total)}
                            </Amount>
                            {order.vat.map((row) => (
                                <Amount
                                    key={row.rate}
                                    label={t('of which VAT :rate%', {
                                        rate: rateOf(row.rate),
                                    })}
                                >
                                    {price(row.vat)}
                                </Amount>
                            ))}
                            {order.refunded_total > 0 && (
                                <Amount label={t('Given back')} isStrong>
                                    -{price(order.refunded_total)}
                                </Amount>
                            )}
                        </dl>
                    </SectionCard>

                    <SectionCard
                        icon={CreditCard}
                        title={t('Payments and refunds')}
                        flush
                    >
                        <ul className="divide-y text-sm/6">
                            {payments.map((payment) => (
                                <li key={payment.id} className="py-3">
                                    <Row
                                        badge={
                                            <StatusBadge
                                                state={
                                                    payment.status === 'paid'
                                                        ? 'done'
                                                        : payment.status ===
                                                            'review'
                                                          ? 'error'
                                                          : 'off'
                                                }
                                            >
                                                {t(
                                                    wordFor(
                                                        paymentStates,
                                                        payment.status,
                                                    ),
                                                    {},
                                                    'payment',
                                                )}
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
                                                {t('Arrived: :price', {
                                                    price: priced(
                                                        payment.received,
                                                        payment.received_currency ??
                                                            payment.currency,
                                                    ),
                                                })}
                                            </p>
                                        )}
                                    {payment.charge && (
                                        <p className="wrap-anywhere text-muted-foreground">
                                            {t('At the provider: :charge', {
                                                charge: payment.charge,
                                            })}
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
                                                    of="order"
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
                                const [state, text] =
                                    refundStates[refund.status];

                                return (
                                    <li key={refund.id} className="py-3">
                                        <Row
                                            badge={
                                                <StatusBadge state={state}>
                                                    {' '}
                                                    {t(text, {}, 'refund')}
                                                </StatusBadge>
                                            }
                                        >
                                            {t('Refund of :price, :date', {
                                                price: priced(
                                                    refund.amount,
                                                    refund.currency,
                                                ),
                                                date: day(
                                                    refund.done_at ??
                                                        refund.created_at,
                                                ),
                                            })}
                                        </Row>
                                        <p className="text-muted-foreground">
                                            {[
                                                t(
                                                    wordFor(
                                                        reasons,
                                                        refund.reason,
                                                    ),
                                                ),
                                                ...refund.lines.map(
                                                    ({ line, quantity }) =>
                                                        `${quantity} × ${order.lines.find(({ id }) => id === line)?.sku ?? line}`,
                                                ),
                                                refund.shipping > 0 &&
                                                    t('delivery :price', {
                                                        price: price(
                                                            refund.shipping,
                                                        ),
                                                    }),
                                                refund.is_outside &&
                                                    refund.reason !==
                                                        'outside' &&
                                                    t(
                                                        'given back in another way',
                                                    ),
                                                !refund.is_of_order &&
                                                    t(
                                                        'of a payment that is no part of the order',
                                                    ),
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
                        <SectionCard
                            icon={Mail}
                            title={t('Mails')}
                            action={moreMails}
                            flush
                        >
                            <ul className="divide-y text-sm/6">
                                {shownMails.map((mail) => (
                                    <li key={mail.id} className="py-2">
                                        <Row
                                            badge={
                                                <div className="flex min-h-8 flex-wrap items-center gap-x-3">
                                                    {mail.status !== 'sent' && (
                                                        <StatusBadge
                                                            state={
                                                                mailStates[
                                                                    mail.status
                                                                ][0]
                                                            }
                                                        >
                                                            {t(
                                                                mailStates[
                                                                    mail.status
                                                                ][1],
                                                                {},
                                                                'mail',
                                                            )}
                                                        </StatusBadge>
                                                    )}
                                                    {mail.status !==
                                                        'waiting' && (
                                                        <SendAgain
                                                            action={`${url}/mails/${mail.id}/again`}
                                                            title={t(
                                                                wordFor(
                                                                    mailKinds,
                                                                    mail.kind,
                                                                ),
                                                                {},
                                                                'order',
                                                            )}
                                                        />
                                                    )}
                                                </div>
                                            }
                                        >
                                            {t(
                                                wordFor(mailKinds, mail.kind),
                                                {},
                                                'order',
                                            )}
                                            , {day(mail.at)}
                                        </Row>
                                        {mail.error && (
                                            <p className="text-danger">
                                                {mail.error}
                                            </p>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        </SectionCard>
                    )}

                    <SectionCard
                        icon={HistoryIcon}
                        title={t('What happened')}
                        action={moreEvents}
                    >
                        <ol className="space-y-2 text-sm/6">
                            {events.map((entry) => (
                                <li
                                    key={entry.id}
                                    className="flex flex-wrap justify-between gap-x-6"
                                >
                                    <span>
                                        {entry.data.undone === true
                                            ? t('Marked as not sent')
                                            : t(
                                                  wordFor(story, entry.what),
                                                  {},
                                                  'order',
                                              )}
                                        {entry.what === 'problem' &&
                                            `: ${t(wordFor(problemNames, String(entry.data.problem)))}`}
                                        {entry.user && `, ${entry.user}`}
                                    </span>
                                    <span className="text-muted-foreground">
                                        {day(entry.at)}
                                    </span>
                                </li>
                            ))}
                        </ol>
                    </SectionCard>
                </Columns>
            </Page>
        </>
    );
}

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
                                label={t(
                                    name === 'carrier'
                                        ? 'Carrier'
                                        : 'Tracking code or address',
                                )}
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
                        {t('The buyer gets a mail about it.')}
                    </p>
                    <Button disabled={processing}>
                        {t(isPickup ? 'Mark as handed over' : 'Mark as sent')}
                    </Button>
                </>
            )}
        </Form>
    );
}

OrderPage.layout = ({ order }: OrderProps) => ({
    breadcrumbs: [
        { title: t('Orders'), href: list },
        { title: nameOf(order), href: `${list}/${order.id}` },
    ],
});
