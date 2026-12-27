import { Head, Link } from '@inertiajs/react';
import {
    Ban,
    CalendarClock,
    CalendarDays,
    CalendarX,
    CreditCard,
    DoorOpen,
    HandCoins,
    History as HistoryIcon,
    Hourglass,
    KeyRound,
    Link2,
    Mail,
    OctagonAlert,
    Tag,
    Undo2,
    UserRound,
    UserX,
} from 'lucide-react';
import { Fragment, useRef, useState } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import {
    DataCell,
    DataTable,
    DataTableRow,
    NameCell,
} from '@/components/data-table';
import { useDialogs } from '@/components/form-dialog';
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
import { day, digitsOf, priced, written } from '@/lib/amounts';
import { languageName } from '@/lib/language';
import { language, t, tn } from '@/lib/t';
import {
    AcceptDialog,
    AssignDialog,
    CancelDialog,
    MoveDialog,
    PaidDialog,
    RefundDialog,
    RefuseDialog,
} from '@/pages/modules/booking/booking-dialogs';
import {
    dayText,
    momentAt,
    moneys,
    nameOf,
    StateOf,
    spanOf,
    whenOf,
} from '@/pages/modules/booking/parts';
import type { BookingRow, Clash } from '@/pages/modules/booking/parts';
import type { TrialOffer } from '@/pages/modules/booking/trial';

export type Booking = BookingRow & {
    email: string | null;
    phone: string | null;
    note: string | null;
    language: string;
    lines: {
        per: 'booking' | 'unit' | 'person' | 'person_unit';
        amount: number;
        people: number;
        units: number;
        dates: string[];
        total: number;
        /** Beside children who are counted apart. */
        adults?: true;
        /** The kind of children that it is for. */
        band?: string;
    }[];
    vat_rate: number | null;
    vat_total: number;
    payment: 'full' | 'deposit' | 'arrival';
    due_now: number;
    paid_total: number;
    paid_outside: number;
    refunded_total: number;
    to_give_back: number;
    /** Also when it is on its way, or no part of the booking. */
    has_money: boolean;
    left_to_pay: number;
    left_to_give_back: number;
    /** Of what was paid online for it. */
    refundable: number;
    /** What goes back by the conditions when the guest cancels now. */
    given_back_now: number;
    has_begun: boolean;
    cancellation: { until: string; percent: number }[];
    withdrawal: boolean;
    withdrawn_at: string | null;
    timezone: string;
    source: 'site' | 'panel';
    /** Whoever booked asked first. */
    is_request: boolean;
    /** Why it was refused. */
    refusal: string | null;
    is_anonymised: boolean;
    resource_ids: number[];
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
    /** What arrived and is no part of the booking. */
    extra: number;
};

type Refund = {
    id: string;
    status: 'created' | 'pending' | 'done' | 'failed';
    amount: number;
    currency: string;
    reason: string;
    is_outside: boolean;
    error: string | null;
    is_of_booking: boolean;
    created_at: string;
    done_at: string | null;
};

export type BookingProps = {
    booking: Booking;
    /** Null once it cannot be moved. */
    trial: TrialOffer | null;
    /** Where it can go. */
    resources: { id: number; name: string }[];
    takesPeople: boolean;
    payments: Payment[];
    refunds: Refund[];
    mails: {
        id: number;
        kind: string;
        status: 'waiting' | 'sent' | 'failed';
        error: string | null;
        at: string;
    }[];
    clashes: Clash[];
    history: {
        id: number;
        at: string;
        what: string;
        user: string | null;
        data: { amount?: number; currency?: string; problem?: string };
    }[];
    mayRefund: boolean;
    /** Whether the password was not typed for a while. */
    isLocked: boolean;
};

const list = '/admin/booking/bookings';

const problems = (): Record<string, [title: string, text: string]> => ({
    no_place: [
        t('Paid, and its place was gone'),
        t(
            'It is not confirmed. Give the money back, or agree on another day and make a new booking.',
        ),
    ],
    twice: [
        t('Paid twice'),
        t('Two payments arrived for this booking. Give one back.'),
    ],
    after_end: [
        t('Paid after it was cancelled'),
        t('Give the money back, or agree with the guest.'),
    ],
    amount: [
        t('Another amount arrived'),
        t(
            'It is not the amount or the currency that was asked, so the booking is not paid. Compare the payment with the provider, then give the money back or write to the guest.',
        ),
    ],
    refund: [
        t('A refund needs a look'),
        t(
            'It could not go back, or it is not known whether it did, or one that you recorded is here twice. Look at the refunds below.',
        ),
    ],
    dispute: [
        t('The guest, or their bank, wants the money back'),
        t('Answer on the site of the provider: it does not wait long.'),
    ],
    unreachable: [
        t('The provider does not answer'),
        t(
            'Somebody was paying, and for a day it did not say how that ended. Look at the connection under Integrations.',
        ),
    ],
    withdrawal: [
        t('The guest withdraws from the contract'),
        t('Cancel the booking, and give back what the law asks.'),
    ],
    clash: [
        t('The place is taken in another calendar too'),
        t(
            'Both were booked before one site read the other. Nothing was cancelled: move this booking, or cancel one of the two. If the other site only repeats what it read from here, it is settled.',
        ),
    ],
});

const paymentStates = (): Record<string, string> => ({
    created: t('Not started'),
    open: t('Page open'),
    processing: t('On its way'),
    paid: t('Paid'),
    failed: t('Failed'),
    expired: t('Not paid in time'),
    review: t('Another amount'),
});

const refundStates = () =>
    ({
        created: ['waits', t('No answer yet')],
        pending: ['waits', t('On its way')],
        done: ['done', t('Done')],
        failed: ['error', t('Failed')],
    }) as const;

const reasons = (): Record<string, string> => ({
    cancelled: t('Cancelled booking'),
    withdrawal: t('Withdrawal'),
    no_place: t('The place was gone'),
    agreement: t('Agreement'),
    outside: t('Made on the site of the provider'),
    other: t('Other reason'),
});

const mailKinds = (): Record<string, string> => ({
    requested: t('Receipt of the request'),
    refused: t('News that it was refused'),
    unanswered: t('News that nobody answered in time'),
    unpaid: t('News that it was not paid in time'),
    taken_back: t('Receipt of the request taken back'),
    own_request: t('To you: a request to answer'),
    confirmation: t('Confirmation'),
    pay: t('Where to pay'),
    payment_failed: t('News that the payment did not arrive'),
    moved: t('News that it was moved'),
    cancelled: t('News that it was cancelled'),
    refunded: t('Refund', {}, 'mail'),
    no_place: t('News that the place was gone'),
    withdrawal: t('Receipt of the withdrawal'),
    own_booking: t('To you: a new booking'),
    own_cancelled: t('To you: a cancelled booking'),
    own_withdrawal: t('To you: a withdrawal'),
    own_problem: t('To you: a problem'),
});

const story = (): Record<string, string> => ({
    accepted: t('The request was accepted'),
    pending: t('Waits for the payment'),
    refused: t('The request was refused'),
    confirmed: t('Confirmed', {}, 'booking'),
    completed: t('Its time is over'),
    cancelled: t('Cancelled', {}, 'booking'),
    expired: t('Ended by itself'),
    moved: t('Moved to another time'),
    assigned: t('Resource changed'),
    processing: t('The payment is on its way'),
    payment_failed: t('The payment did not arrive'),
    refunded: t('Money given back'),
    kept: t('Nothing more goes back'),
    paid_outside: t('Paid at the desk'),
    no_show: t('Marked as not come'),
    came: t('Came after all'),
    problem: t('A problem'),
    problem_ended: t('The problem was settled'),
    secret: t('The page of the booking got another address'),
});

const per = () => ({
    booking: t('For the booking'),
    unit: t('Each'),
    person: t('Each person'),
    person_unit: t('Each person'),
});

export default function BookingPage({
    booking,
    trial,
    resources,
    takesPeople,
    payments,
    refunds,
    mails,
    clashes,
    history,
    mayRefund,
    isLocked,
}: BookingProps) {
    const { url } = booking;
    // For one person and one time the sum says it already.
    const isCounted = ({ people, units }: Booking['lines'][number]) =>
        people * units !== 1;
    const hasAmounts = booking.lines.some(isCounted);
    const [events, moreEvents] = useLast(history, 'events');
    const [shownMails, moreMails] = useLast(
        mails,
        'mails',
        ({ status }) => status === 'failed',
    );
    const price = (amount: number) => priced(amount, booking.currency);
    const isOpen = ['pending', 'confirmed'].includes(booking.status);
    // Once its time is over nobody can answer, also before it says that it has ended.
    const isAsked = booking.status === 'requested' && !booking.is_unanswered;
    const isFirm = ['confirmed', 'completed'].includes(booking.status);
    const hasMoney = booking.has_money;
    const canPay = isFirm && booking.left_to_pay + booking.paid_outside > 0;
    const mayCancel = isOpen && (!hasMoney || (mayRefund && !isLocked));
    const mayRenew =
        mayRefund && booking.status !== 'pending' && !booking.is_anonymised;
    const mayMoveMoney =
        mayRefund &&
        (booking.refundable > 0 ||
            (isOpen && hasMoney) ||
            payments.some(({ extra }) => extra > 0));
    // The one that is due stands in the header, and the others in the menu.
    const mayGiveBack = mayRefund && !isLocked && booking.refundable > 0;
    const due =
        mayGiveBack && booking.left_to_give_back > 0
            ? 'refund'
            : canPay && booking.left_to_pay > 0
              ? 'paid'
              : null;
    const { show: open, dialog } = useDialogs<
        | 'accept'
        | 'refuse'
        | 'move'
        | 'assign'
        | 'paid'
        | 'cancel'
        | 'refund'
        | 'keep'
        | 'secret'
        | 'came'
    >();
    // What a dialog was opened on. Not the props: a refused form brings the booking as it is now, and a second click must not pass with it.
    const [opened, setOpened] = useState({
        times: 0,
        booking,
        seen: refunds.length,
    });
    const top = useRef<HTMLDivElement>(null);
    const show = (name: Parameters<typeof open>[0]) => {
        setOpened({
            times: opened.times + 1,
            booking,
            seen: refunds.length,
        });
        open(name);
    };

    return (
        <>
            <Head title={nameOf(booking)} />

            <Page>
                {/* It has the focus once the buttons that answered a request are gone. */}
                <div ref={top} tabIndex={-1} className="outline-none">
                    <PageHeader
                        title={
                            booking.name
                                ? `${booking.name}, ${nameOf(booking)}`
                                : nameOf(booking)
                        }
                        description={booking.title}
                        status={<StateOf booking={booking} />}
                        actions={
                            isAsked ? (
                                <>
                                    <Button
                                        variant="outline"
                                        onClick={() => show('refuse')}
                                    >
                                        {t('Refuse')}
                                    </Button>
                                    <Button onClick={() => show('accept')}>
                                        {t('Accept')}
                                    </Button>
                                </>
                            ) : (
                                <>
                                    <RowMenu
                                        label={t('More actions for :name', {
                                            name: nameOf(booking),
                                        })}
                                        boxed
                                    >
                                        {trial && (
                                            <DropdownMenuItem
                                                onSelect={() => show('move')}
                                            >
                                                <CalendarClock aria-hidden="true" />
                                                {t('Move to another time')}
                                            </DropdownMenuItem>
                                        )}
                                        {isOpen && resources.length > 0 && (
                                            <DropdownMenuItem
                                                onSelect={() => show('assign')}
                                            >
                                                <DoorOpen aria-hidden="true" />
                                                {t('Change resource')}
                                            </DropdownMenuItem>
                                        )}
                                        {canPay && due !== 'paid' && (
                                            <DropdownMenuItem
                                                onSelect={() => show('paid')}
                                            >
                                                <HandCoins aria-hidden="true" />
                                                {t(
                                                    booking.left_to_pay > 0
                                                        ? 'Mark as paid'
                                                        : 'Correct the amount paid',
                                                )}
                                            </DropdownMenuItem>
                                        )}
                                        {mayGiveBack && due !== 'refund' && (
                                            <DropdownMenuItem
                                                onSelect={() => show('refund')}
                                            >
                                                <Undo2 aria-hidden="true" />
                                                {t('Refund', {}, 'action')}{' '}
                                            </DropdownMenuItem>
                                        )}
                                        {isFirm && booking.has_begun && (
                                            <DropdownMenuItem
                                                onSelect={() => show('came')}
                                            >
                                                <UserX aria-hidden="true" />
                                                {booking.no_show
                                                    ? t('They came after all')
                                                    : t('They did not come')}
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
                                        {mayCancel ? (
                                            <DropdownMenuItem
                                                variant="destructive"
                                                onSelect={() => show('cancel')}
                                            >
                                                <Ban aria-hidden="true" />
                                                {t('Cancel booking')}
                                            </DropdownMenuItem>
                                        ) : isOpen && mayRefund ? (
                                            // The password first.
                                            <DropdownMenuItem
                                                variant="destructive"
                                                asChild
                                            >
                                                <Link href={`${url}/unlock`}>
                                                    <Ban aria-hidden="true" />
                                                    {t('Cancel booking')}
                                                </Link>
                                            </DropdownMenuItem>
                                        ) : (
                                            isOpen && (
                                                <DropdownMenuItem disabled>
                                                    <Ban aria-hidden="true" />
                                                    {t(
                                                        'Cancel: money came for it, so ask an administrator',
                                                    )}
                                                </DropdownMenuItem>
                                            )
                                        )}
                                    </RowMenu>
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
                                    {due === 'refund' && (
                                        <Button onClick={() => show('refund')}>
                                            {t('Refund', {}, 'action')}{' '}
                                        </Button>
                                    )}
                                    {due === 'paid' && (
                                        <Button onClick={() => show('paid')}>
                                            <HandCoins aria-hidden="true" />
                                            {t('Mark as paid')}
                                        </Button>
                                    )}
                                </>
                            )
                        }
                    />
                </div>
                <Fragment key={opened.times}>
                    <AcceptDialog
                        {...dialog('accept')}
                        booking={opened.booking}
                        fallbackFocus={top}
                    />
                    <RefuseDialog
                        {...dialog('refuse')}
                        booking={opened.booking}
                        fallbackFocus={top}
                    />
                    {trial && (
                        <MoveDialog
                            {...dialog('move')}
                            booking={opened.booking}
                            offer={trial}
                        />
                    )}
                    <AssignDialog
                        {...dialog('assign')}
                        booking={opened.booking}
                        resources={resources}
                        isOne={takesPeople}
                    />
                    <PaidDialog {...dialog('paid')} booking={opened.booking} />
                    <CancelDialog
                        {...dialog('cancel')}
                        booking={opened.booking}
                    />
                    <RefundDialog
                        {...dialog('refund')}
                        booking={opened.booking}
                        seen={opened.seen}
                    />
                </Fragment>
                <ConfirmDialog
                    {...dialog('came')}
                    title={
                        opened.booking.no_show
                            ? t('Remove the mark?')
                            : t('Mark that they did not come?')
                    }
                    description={t(
                        'Neither the place nor the money changes. Nobody gets a mail.',
                    )}
                    confirmLabel={
                        opened.booking.no_show
                            ? t('Remove the mark')
                            : t('Mark as not come')
                    }
                    tone="default"
                    data={{
                        no_show: !opened.booking.no_show,
                        revision: opened.booking.revision,
                    }}
                    conflictHint={t('Reload to see it as it is.')}
                    form={{ action: `${url}/no-show`, method: 'post' }}
                />
                <ConfirmDialog
                    {...dialog('secret')}
                    title={t('Give the page of the booking another address?')}
                    description={t(
                        'Whoever has the old one, the guest too, sees the booking no more. Do it when somebody else got it.',
                    )}
                    confirmLabel={t('Change address')}
                    form={{ action: `${url}/secret`, method: 'post' }}
                />
                <ConfirmDialog
                    {...dialog('keep')}
                    title={t('Keep the money?')}
                    description={t(
                        ':amount no longer waits to go back. Agree on it with the guest first.',
                        { amount: price(opened.booking.left_to_give_back) },
                    )}
                    confirmLabel={t('Keep the money')}
                    data={{ revision: opened.booking.revision }}
                    conflictHint={t('Reload to see it as it is.')}
                    form={{ action: `${url}/keep`, method: 'post' }}
                />

                {booking.is_test && (isOpen || isAsked) && (
                    <Alert role="note">
                        <AlertDescription>
                            {t(
                                'No money moved, but this test takes a real place until you cancel it.',
                            )}
                        </AlertDescription>
                    </Alert>
                )}

                {isAsked && booking.hold_until && (
                    <Alert>
                        <Hourglass aria-hidden="true" />
                        <AlertTitle>
                            {t('The guest waits for your answer until :day', {
                                day: momentAt(
                                    booking.hold_until,
                                    booking.timezone,
                                ),
                            })}
                        </AlertTitle>
                        <AlertDescription>
                            <p>
                                {t(
                                    'Without an answer it ends by itself, and the place is free.',
                                )}
                            </p>
                        </AlertDescription>
                    </Alert>
                )}

                {booking.refusal && (
                    <Alert>
                        <Ban aria-hidden="true" />
                        <AlertTitle>
                            {t('Refused. The guest read this')}
                        </AlertTitle>
                        <AlertDescription>
                            <p className="whitespace-pre-line">
                                {booking.refusal}
                            </p>
                        </AlertDescription>
                    </Alert>
                )}

                {booking.problem && (
                    <Alert variant="destructive">
                        <OctagonAlert aria-hidden="true" />
                        <AlertTitle>
                            {problems()[booking.problem]?.[0] ?? t('A problem')}
                        </AlertTitle>
                        <AlertDescription>
                            <p>
                                {problems()[booking.problem]?.[1] ??
                                    booking.problem}
                            </p>
                            {booking.problem === 'clash' && (
                                <ul className="list-disc pl-5">
                                    {clashes.map((clash) => (
                                        <li key={clash.place}>
                                            {clash.calendar}: {clash.resource},{' '}
                                            {spanOf(clash)}
                                        </li>
                                    ))}
                                </ul>
                            )}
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
                                    'Nothing else changes, and no money moves.',
                                )}
                                confirmLabel={t('Mark as settled')}
                                tone="default"
                                data={{ problem: booking.problem }}
                                form={{
                                    action: `${url}/problem/done`,
                                    method: 'post',
                                }}
                            />
                        </AlertDescription>
                    </Alert>
                )}

                {booking.left_to_give_back > 0 && (
                    <Alert variant="warning">
                        <HandCoins aria-hidden="true" />
                        <AlertTitle>
                            {t(':amount to give back', {
                                amount: price(booking.left_to_give_back),
                            })}
                        </AlertTitle>
                        <AlertDescription>
                            <p>
                                {mayRefund
                                    ? t(
                                          'Nothing goes back by itself. Use Refund, where the amount is filled in.',
                                      )
                                    : t('An administrator gives it back.')}
                            </p>
                            {mayRefund && !isLocked && (
                                <Button
                                    size="sm"
                                    variant="outline"
                                    className="mt-1 text-foreground"
                                    onClick={() => show('keep')}
                                >
                                    {t('Keep the money')}
                                </Button>
                            )}
                        </AlertDescription>
                    </Alert>
                )}

                <Columns
                    aside={
                        <>
                            <SectionCard icon={UserRound} title={t('Guest')}>
                                {booking.is_anonymised ? (
                                    <p className="text-sm/6">
                                        {t(
                                            'The name and the contacts are gone, because the years under Settings are over.',
                                        )}
                                    </p>
                                ) : (
                                    <div className="space-y-4 text-sm/6 wrap-anywhere">
                                        <p>
                                            {booking.name}
                                            {booking.phone && (
                                                <a
                                                    href={`tel:${booking.phone.replace(/[^+\d]/g, '')}`}
                                                    className="block underline-offset-4 hover:underline"
                                                >
                                                    {booking.phone}
                                                </a>
                                            )}
                                            {booking.email ? (
                                                <span className="block">
                                                    {booking.email}
                                                </span>
                                            ) : (
                                                <span className="block text-muted-foreground">
                                                    {t(
                                                        'Without an email, so no mail goes to them.',
                                                    )}
                                                </span>
                                            )}
                                            <span className="block text-muted-foreground">
                                                {t('Language: :language', {
                                                    language: languageName(
                                                        booking.language,
                                                    ),
                                                })}
                                            </span>
                                        </p>
                                        {booking.note && (
                                            <p className="whitespace-pre-line">
                                                {booking.note}
                                            </p>
                                        )}
                                    </div>
                                )}
                            </SectionCard>

                            <SectionCard
                                icon={CalendarX}
                                title={t('Cancellation')}
                            >
                                <ul className="space-y-1 text-sm/6">
                                    {booking.cancellation.map(
                                        ({ until, percent }) => (
                                            <li key={until}>
                                                {t(
                                                    ':percent% back until :day',
                                                    {
                                                        percent,
                                                        day: momentAt(
                                                            until,
                                                            booking.timezone,
                                                        ),
                                                    },
                                                )}
                                            </li>
                                        ),
                                    )}
                                    <li className="text-muted-foreground">
                                        {booking.cancellation.length > 0
                                            ? t('Nothing after that.')
                                            : t(
                                                  'Nothing goes back by its conditions.',
                                              )}
                                    </li>
                                </ul>
                            </SectionCard>
                        </>
                    }
                >
                    <SectionCard icon={CalendarDays} title={t('What and when')}>
                        <dl className="grid gap-x-6 gap-y-3 text-sm/6 sm:grid-cols-2 [&_dt]:text-muted-foreground">
                            <div>
                                <dt>{t('When')}</dt>
                                <dd className="font-medium tabular-nums">
                                    {whenOf(booking)}
                                    {booking.unit === 'night' && (
                                        <span className="block font-normal">
                                            {tn(
                                                ':count night, from :from until :until|:count nights, from :from until :until',
                                                booking.units,
                                                {
                                                    from: booking.starts,
                                                    until: booking.ends,
                                                },
                                            )}
                                        </span>
                                    )}
                                </dd>
                            </div>
                            <div>
                                <dt>{t('Resource')}</dt>
                                <dd className="font-medium">
                                    {booking.resources.join(', ') ||
                                        t('No resource')}
                                </dd>
                            </div>
                            <div>
                                <dt>{t('People')}</dt>
                                <dd className="tabular-nums">
                                    {booking.party ?? booking.people}
                                </dd>
                            </div>
                            {/* The normal one says nothing to who is there. */}
                            {booking.timezone !==
                                Intl.DateTimeFormat().resolvedOptions()
                                    .timeZone && (
                                <div>
                                    <dt>{t('Time zone')}</dt>
                                    <dd>{booking.timezone}</dd>
                                </div>
                            )}
                            {booking.status === 'pending' &&
                                booking.hold_until && (
                                    <div>
                                        <dt>{t('Held until')}</dt>
                                        <dd>
                                            {momentAt(
                                                booking.hold_until,
                                                booking.timezone,
                                            )}
                                        </dd>
                                    </div>
                                )}
                        </dl>
                    </SectionCard>

                    <SectionCard
                        icon={Tag}
                        title={t('Price')}
                        action={
                            <span className="text-sm text-muted-foreground">
                                {moneys()[booking.money]}
                            </span>
                        }
                        flush
                    >
                        <DataTable
                            className="min-w-0"
                            columns={[
                                { title: t('For'), width: '50%' },
                                ...(hasAmounts
                                    ? [{ title: t('Amount'), numeric: true }]
                                    : []),
                                { title: t('Sum'), numeric: true },
                            ]}
                        >
                            {booking.lines.map((line, index) => (
                                <DataTableRow key={index}>
                                    <NameCell
                                        title={[
                                            line.band ??
                                                (line.per === 'unit'
                                                    ? t(
                                                          booking.unit ===
                                                              'night'
                                                              ? 'Each night'
                                                              : 'Each time',
                                                      )
                                                    : line.adults
                                                      ? t('Each adult')
                                                      : per()[line.per]),
                                            line.people > 1 &&
                                                tn(
                                                    line.band
                                                        ? ':count child|:count children'
                                                        : line.adults
                                                          ? ':count adult|:count adults'
                                                          : ':count person|:count people',
                                                    line.people,
                                                ),
                                            line.units > 1 &&
                                                tn(
                                                    booking.unit === 'night'
                                                        ? ':count night|:count nights'
                                                        : ':count time|:count times',
                                                    line.units,
                                                ),
                                        ]
                                            .filter(Boolean)
                                            .join(', ')}
                                        meta={line.dates
                                            .map(dayText)
                                            .join('; ')}
                                    />
                                    {hasAmounts && (
                                        <DataCell numeric quiet>
                                            {isCounted(line) &&
                                                price(line.amount)}
                                        </DataCell>
                                    )}
                                    <DataCell numeric>
                                        {price(line.total)}
                                    </DataCell>
                                </DataTableRow>
                            ))}
                        </DataTable>
                        <dl className="border-t px-5 py-3 text-sm/6 tabular-nums md:px-6 [&>div]:ml-auto [&>div]:max-w-sm">
                            <Amount label={t('Total')} isStrong>
                                {price(booking.total)}
                            </Amount>
                            {booking.vat_rate !== null && (
                                <Amount
                                    label={t('of which VAT :rate%', {
                                        rate: Number(
                                            written(
                                                booking.vat_rate,
                                                digitsOf('EUR'),
                                            ),
                                        ).toLocaleString(language()),
                                    })}
                                >
                                    {price(booking.vat_total)}
                                </Amount>
                            )}
                            {booking.paid_total > 0 && (
                                <Amount label={t('Paid online')}>
                                    {price(booking.paid_total)}
                                </Amount>
                            )}
                            {booking.refunded_total > 0 && (
                                <Amount label={t('Given back')}>
                                    -{price(booking.refunded_total)}
                                </Amount>
                            )}
                            {booking.paid_outside > 0 && (
                                <Amount label={t('Paid at the desk')}>
                                    {price(booking.paid_outside)}
                                </Amount>
                            )}
                            {(booking.status === 'pending' ||
                                (isAsked && booking.due_now > 0)) && (
                                <Amount
                                    label={
                                        isAsked
                                            ? t('To pay online once you accept')
                                            : t('Asked online now')
                                    }
                                >
                                    {price(booking.due_now)}
                                </Amount>
                            )}
                            {isFirm && booking.left_to_pay > 0 && (
                                <Amount label={t('Still to pay')} isStrong>
                                    {price(booking.left_to_pay)}
                                </Amount>
                            )}
                        </dl>
                    </SectionCard>

                    {payments.length + refunds.length > 0 && (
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
                                                        payment.status ===
                                                        'paid'
                                                            ? 'done'
                                                            : payment.status ===
                                                                'review'
                                                              ? 'error'
                                                              : 'off'
                                                    }
                                                >
                                                    {paymentStates()[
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
                                                    {t('Arrived: :amount', {
                                                        amount: priced(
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
                                        <div className="mt-1 flex flex-wrap gap-2 empty:hidden">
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
                                                        of="booking"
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
                                        refundStates()[refund.status];

                                    return (
                                        <li key={refund.id} className="py-3">
                                            <Row
                                                badge={
                                                    <StatusBadge state={state}>
                                                        {text}
                                                    </StatusBadge>
                                                }
                                            >
                                                {t('Refund of :amount, :day', {
                                                    amount: priced(
                                                        refund.amount,
                                                        refund.currency,
                                                    ),
                                                    day: day(
                                                        refund.done_at ??
                                                            refund.created_at,
                                                    ),
                                                })}
                                            </Row>
                                            <p className="text-muted-foreground">
                                                {[
                                                    reasons()[refund.reason] ??
                                                        refund.reason,
                                                    refund.is_outside &&
                                                        refund.reason !==
                                                            'outside' &&
                                                        t(
                                                            'given back in another way',
                                                        ),
                                                    !refund.is_of_booking &&
                                                        t(
                                                            'of a payment that is no part of the booking',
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
                    )}

                    {mails.length > 0 && (
                        <SectionCard
                            icon={Mail}
                            title={t('Mails')}
                            action={moreMails}
                            flush
                        >
                            <ul className="divide-y text-sm/6">
                                {shownMails.map((mail) => {
                                    const title =
                                        mailKinds()[mail.kind] ?? mail.kind;

                                    return (
                                        <li key={mail.id} className="py-2">
                                            <Row
                                                badge={
                                                    <div className="flex min-h-8 flex-wrap items-center gap-x-3">
                                                        {mail.status !==
                                                            'sent' && (
                                                            <StatusBadge
                                                                state={
                                                                    mail.status ===
                                                                    'waiting'
                                                                        ? 'waits'
                                                                        : 'error'
                                                                }
                                                            >
                                                                {mail.status ===
                                                                'waiting'
                                                                    ? t(
                                                                          'Waiting',
                                                                          {},
                                                                          'mail',
                                                                      )
                                                                    : t(
                                                                          'Failed',
                                                                          {},
                                                                          'mail',
                                                                      )}
                                                            </StatusBadge>
                                                        )}
                                                        {mail.status !==
                                                            'waiting' && (
                                                            <SendAgain
                                                                action={`${url}/mails/${mail.id}/again`}
                                                                title={title}
                                                            />
                                                        )}
                                                    </div>
                                                }
                                            >
                                                {title}, {day(mail.at)}
                                            </Row>
                                            {mail.error && (
                                                <p className="text-danger">
                                                    {mail.error}
                                                </p>
                                            )}
                                        </li>
                                    );
                                })}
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
                                        {entry.what === 'placed'
                                            ? booking.source === 'panel'
                                                ? t('Booked here')
                                                : booking.is_request
                                                  ? t('Asked for on the site')
                                                  : t('Booked on the site')
                                            : (story()[entry.what] ??
                                              entry.what)}
                                        {entry.data.amount !== undefined &&
                                            `, ${priced(entry.data.amount, entry.data.currency ?? booking.currency)}`}
                                        {entry.data.problem &&
                                            `: ${(problems()[entry.data.problem]?.[0] ?? entry.data.problem).toLowerCase()}`}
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

BookingPage.layout = ({ booking }: BookingProps) => ({
    breadcrumbs: [
        { title: t('Bookings'), href: list },
        { title: nameOf(booking), href: booking.url },
    ],
});
