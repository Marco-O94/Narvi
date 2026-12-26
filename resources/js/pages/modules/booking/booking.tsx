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
    count,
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

const problems: Record<string, [title: string, text: string]> = {
    no_place: [
        'Paid, and its place was gone',
        'It is not confirmed. Give the money back, or agree on another day and make a new booking.',
    ],
    twice: [
        'Paid twice',
        'Two payments arrived for this booking. Give one back.',
    ],
    after_end: [
        'Paid after it was cancelled',
        'Give the money back, or agree with the guest.',
    ],
    amount: [
        'Another amount arrived',
        'It is not the amount or the currency that was asked, so the booking is not paid. Compare the payment with the provider, then give the money back or write to the guest.',
    ],
    refund: [
        'A refund needs a look',
        'It could not go back, or it is not known whether it did, or one that you recorded is here twice. Look at the refunds below.',
    ],
    dispute: [
        'The guest, or their bank, wants the money back',
        'Answer on the site of the provider: it does not wait long.',
    ],
    unreachable: [
        'The provider does not answer',
        'Somebody was paying, and for a day it did not say how that ended. Look at the connection under Integrations.',
    ],
    withdrawal: [
        'The guest withdraws from the contract',
        'Cancel the booking, and give back what the law asks.',
    ],
    clash: [
        'The place is taken in another calendar too',
        'Both were booked before one site read the other. Nothing was cancelled: move this booking, or cancel one of the two. If the other site only repeats what it read from here, it is settled.',
    ],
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
    created: ['waits', 'No answer yet'],
    pending: ['waits', 'On its way'],
    done: ['done', 'Done'],
    failed: ['error', 'Failed'],
} as const;

const reasons: Record<string, string> = {
    cancelled: 'Cancelled booking',
    withdrawal: 'Withdrawal',
    no_place: 'The place was gone',
    agreement: 'Agreement',
    outside: 'Made on the site of the provider',
    other: 'Other reason',
};

const mailKinds: Record<string, string> = {
    requested: 'Receipt of the request',
    refused: 'News that it was refused',
    unanswered: 'News that nobody answered in time',
    unpaid: 'News that it was not paid in time',
    taken_back: 'Receipt of the request taken back',
    own_request: 'To you: a request to answer',
    confirmation: 'Confirmation',
    pay: 'Where to pay',
    payment_failed: 'News that the payment did not arrive',
    moved: 'News that it was moved',
    cancelled: 'News that it was cancelled',
    refunded: 'Refund',
    no_place: 'News that the place was gone',
    withdrawal: 'Receipt of the withdrawal',
    own_booking: 'To you: a new booking',
    own_cancelled: 'To you: a cancelled booking',
    own_withdrawal: 'To you: a withdrawal',
    own_problem: 'To you: a problem',
};

const story: Record<string, string> = {
    accepted: 'The request was accepted',
    pending: 'Waits for the payment',
    refused: 'The request was refused',
    confirmed: 'Confirmed',
    completed: 'Its time is over',
    cancelled: 'Cancelled',
    expired: 'Ended by itself',
    moved: 'Moved to another time',
    assigned: 'Resource changed',
    processing: 'The payment is on its way',
    payment_failed: 'The payment did not arrive',
    refunded: 'Money given back',
    kept: 'Nothing more goes back',
    paid_outside: 'Paid at the desk',
    no_show: 'Marked as not come',
    came: 'Came after all',
    problem: 'A problem',
    problem_ended: 'The problem was settled',
    secret: 'The page of the booking got another address',
};

const per = {
    booking: 'For the booking',
    unit: 'Each',
    person: 'Each person',
    person_unit: 'Each person',
};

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
                                        Refuse
                                    </Button>
                                    <Button onClick={() => show('accept')}>
                                        Accept
                                    </Button>
                                </>
                            ) : (
                                <>
                                    <RowMenu
                                        label={`More actions for ${nameOf(booking)}`}
                                        boxed
                                    >
                                        {trial && (
                                            <DropdownMenuItem
                                                onSelect={() => show('move')}
                                            >
                                                <CalendarClock aria-hidden="true" />
                                                Move to another time
                                            </DropdownMenuItem>
                                        )}
                                        {isOpen && resources.length > 0 && (
                                            <DropdownMenuItem
                                                onSelect={() => show('assign')}
                                            >
                                                <DoorOpen aria-hidden="true" />
                                                Change resource
                                            </DropdownMenuItem>
                                        )}
                                        {canPay && due !== 'paid' && (
                                            <DropdownMenuItem
                                                onSelect={() => show('paid')}
                                            >
                                                <HandCoins aria-hidden="true" />
                                                Paid at the desk
                                            </DropdownMenuItem>
                                        )}
                                        {mayGiveBack && due !== 'refund' && (
                                            <DropdownMenuItem
                                                onSelect={() => show('refund')}
                                            >
                                                <Undo2 aria-hidden="true" />
                                                Refund
                                            </DropdownMenuItem>
                                        )}
                                        {isFirm && booking.has_begun && (
                                            <DropdownMenuItem
                                                onSelect={() => show('came')}
                                            >
                                                <UserX aria-hidden="true" />
                                                {booking.no_show
                                                    ? 'They came after all'
                                                    : 'They did not come'}
                                            </DropdownMenuItem>
                                        )}
                                        {mayRenew && (
                                            <DropdownMenuItem
                                                onSelect={() => show('secret')}
                                            >
                                                <Link2 aria-hidden="true" />
                                                Change the address of its page
                                            </DropdownMenuItem>
                                        )}
                                        {mayCancel ? (
                                            <DropdownMenuItem
                                                variant="destructive"
                                                onSelect={() => show('cancel')}
                                            >
                                                <Ban aria-hidden="true" />
                                                Cancel booking
                                            </DropdownMenuItem>
                                        ) : isOpen && mayRefund ? (
                                            // The password first.
                                            <DropdownMenuItem
                                                variant="destructive"
                                                asChild
                                            >
                                                <Link href={`${url}/unlock`}>
                                                    <Ban aria-hidden="true" />
                                                    Cancel booking
                                                </Link>
                                            </DropdownMenuItem>
                                        ) : (
                                            isOpen && (
                                                <DropdownMenuItem disabled>
                                                    <Ban aria-hidden="true" />
                                                    Cancel: money came for it,
                                                    so ask an administrator
                                                </DropdownMenuItem>
                                            )
                                        )}
                                    </RowMenu>
                                    {mayMoveMoney && isLocked && (
                                        <Button variant="outline" asChild>
                                            <Link href={`${url}/unlock`}>
                                                <KeyRound aria-hidden="true" />
                                                Type your password to refund or
                                                cancel
                                            </Link>
                                        </Button>
                                    )}
                                    {due === 'refund' && (
                                        <Button onClick={() => show('refund')}>
                                            Refund
                                        </Button>
                                    )}
                                    {due === 'paid' && (
                                        <Button onClick={() => show('paid')}>
                                            <HandCoins aria-hidden="true" />
                                            Paid at the desk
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
                            ? 'Remove the mark?'
                            : 'Mark that they did not come?'
                    }
                    description="Neither the place nor the money changes. Nobody gets a mail."
                    confirmLabel={
                        opened.booking.no_show
                            ? 'Remove the mark'
                            : 'Mark as not come'
                    }
                    tone="default"
                    data={{
                        no_show: !opened.booking.no_show,
                        revision: opened.booking.revision,
                    }}
                    conflictHint="Reload to see it as it is."
                    form={{ action: `${url}/no-show`, method: 'post' }}
                />
                <ConfirmDialog
                    {...dialog('secret')}
                    title="Give the page of the booking another address?"
                    description="Whoever has the old one, the guest too, sees the booking no more. Do it when somebody else got it."
                    confirmLabel="Change address"
                    form={{ action: `${url}/secret`, method: 'post' }}
                />
                <ConfirmDialog
                    {...dialog('keep')}
                    title="Keep the money?"
                    description={`${price(opened.booking.left_to_give_back)} no longer waits to go back. Agree on it with the guest first.`}
                    confirmLabel="Keep the money"
                    data={{ revision: opened.booking.revision }}
                    conflictHint="Reload to see it as it is."
                    form={{ action: `${url}/keep`, method: 'post' }}
                />

                {booking.is_test && (isOpen || isAsked) && (
                    <Alert role="note">
                        <AlertDescription>
                            No money moved, but this test takes a real place
                            until you cancel it.
                        </AlertDescription>
                    </Alert>
                )}

                {isAsked && booking.hold_until && (
                    <Alert>
                        <Hourglass aria-hidden="true" />
                        <AlertTitle>
                            The guest waits for your answer until{' '}
                            {momentAt(booking.hold_until, booking.timezone)}
                        </AlertTitle>
                        <AlertDescription>
                            <p>
                                Without an answer it ends by itself, and the
                                place is free.
                            </p>
                        </AlertDescription>
                    </Alert>
                )}

                {booking.refusal && (
                    <Alert>
                        <Ban aria-hidden="true" />
                        <AlertTitle>Refused. The guest read this</AlertTitle>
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
                            {problems[booking.problem]?.[0] ?? 'A problem'}
                        </AlertTitle>
                        <AlertDescription>
                            <p>
                                {problems[booking.problem]?.[1] ??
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
                                        Mark as settled
                                    </Button>
                                }
                                title="Is the problem settled?"
                                description="Nothing else changes, and no money moves."
                                confirmLabel="Mark as settled"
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
                            {price(booking.left_to_give_back)} to give back
                        </AlertTitle>
                        <AlertDescription>
                            <p>
                                {mayRefund
                                    ? 'Nothing goes back by itself. Use Refund, where the amount is filled in.'
                                    : 'An administrator gives it back.'}
                            </p>
                            {mayRefund && !isLocked && (
                                <Button
                                    size="sm"
                                    variant="outline"
                                    className="mt-1 text-foreground"
                                    onClick={() => show('keep')}
                                >
                                    Keep the money
                                </Button>
                            )}
                        </AlertDescription>
                    </Alert>
                )}

                <Columns
                    aside={
                        <>
                            <SectionCard icon={UserRound} title="Guest">
                                {booking.is_anonymised ? (
                                    <p className="text-sm/6">
                                        The name and the contacts are gone,
                                        because the years under Settings are
                                        over.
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
                                                    Without an email, so no mail
                                                    goes to them.
                                                </span>
                                            )}
                                            <span className="block text-muted-foreground">
                                                Language:{' '}
                                                {languageName(booking.language)}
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

                            <SectionCard icon={CalendarX} title="Cancellation">
                                <ul className="space-y-1 text-sm/6">
                                    {booking.cancellation.map(
                                        ({ until, percent }) => (
                                            <li key={until}>
                                                {percent}% back until{' '}
                                                {momentAt(
                                                    until,
                                                    booking.timezone,
                                                )}
                                            </li>
                                        ),
                                    )}
                                    <li className="text-muted-foreground">
                                        {booking.cancellation.length > 0
                                            ? 'Nothing after that.'
                                            : 'Nothing goes back by its conditions.'}
                                    </li>
                                </ul>
                            </SectionCard>
                        </>
                    }
                >
                    <SectionCard icon={CalendarDays} title="What and when">
                        <dl className="grid gap-x-6 gap-y-3 text-sm/6 sm:grid-cols-2 [&_dt]:text-muted-foreground">
                            <div>
                                <dt>When</dt>
                                <dd className="font-medium tabular-nums">
                                    {whenOf(booking)}
                                    {booking.unit === 'night' && (
                                        <span className="block font-normal">
                                            {count(booking.units, 'night')},
                                            from {booking.starts} until{' '}
                                            {booking.ends}
                                        </span>
                                    )}
                                </dd>
                            </div>
                            <div>
                                <dt>Resource</dt>
                                <dd className="font-medium">
                                    {booking.resources.join(', ') ||
                                        'No resource'}
                                </dd>
                            </div>
                            <div>
                                <dt>People</dt>
                                <dd className="tabular-nums">
                                    {booking.party ?? booking.people}
                                </dd>
                            </div>
                            {/* The normal one says nothing to who is there. */}
                            {booking.timezone !==
                                Intl.DateTimeFormat().resolvedOptions()
                                    .timeZone && (
                                <div>
                                    <dt>Time zone</dt>
                                    <dd>{booking.timezone}</dd>
                                </div>
                            )}
                            {booking.status === 'pending' &&
                                booking.hold_until && (
                                    <div>
                                        <dt>Held until</dt>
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
                        title="Price"
                        action={
                            <span className="text-sm text-muted-foreground">
                                {moneys[booking.money]}
                            </span>
                        }
                        flush
                    >
                        <DataTable
                            className="min-w-0"
                            columns={[
                                { title: 'For', width: '50%' },
                                ...(hasAmounts
                                    ? [{ title: 'Amount', numeric: true }]
                                    : []),
                                { title: 'Sum', numeric: true },
                            ]}
                        >
                            {booking.lines.map((line, index) => (
                                <DataTableRow key={index}>
                                    <NameCell
                                        title={[
                                            line.band ??
                                                (line.per === 'unit'
                                                    ? `Each ${booking.unit === 'night' ? 'night' : 'time'}`
                                                    : line.adults
                                                      ? 'Each adult'
                                                      : per[line.per]),
                                            line.people > 1 &&
                                                `${line.people} ${line.band ? 'children' : line.adults ? 'adults' : 'people'}`,
                                            line.units > 1 &&
                                                (booking.unit === 'night'
                                                    ? `${line.units} nights`
                                                    : `${line.units} times`),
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
                            <Amount label="Total" isStrong>
                                {price(booking.total)}
                            </Amount>
                            {booking.vat_rate !== null && (
                                <Amount
                                    label={`of which VAT ${Number(written(booking.vat_rate, digitsOf('EUR')))}%`}
                                >
                                    {price(booking.vat_total)}
                                </Amount>
                            )}
                            {booking.paid_total > 0 && (
                                <Amount label="Paid online">
                                    {price(booking.paid_total)}
                                </Amount>
                            )}
                            {booking.refunded_total > 0 && (
                                <Amount label="Given back">
                                    -{price(booking.refunded_total)}
                                </Amount>
                            )}
                            {booking.paid_outside > 0 && (
                                <Amount label="Paid at the desk">
                                    {price(booking.paid_outside)}
                                </Amount>
                            )}
                            {(booking.status === 'pending' ||
                                (isAsked && booking.due_now > 0)) && (
                                <Amount
                                    label={
                                        isAsked
                                            ? 'To pay online once you accept'
                                            : 'Asked online now'
                                    }
                                >
                                    {price(booking.due_now)}
                                </Amount>
                            )}
                            {isFirm && booking.left_to_pay > 0 && (
                                <Amount label="Still to pay" isStrong>
                                    {price(booking.left_to_pay)}
                                </Amount>
                            )}
                        </dl>
                    </SectionCard>

                    {payments.length + refunds.length > 0 && (
                        <SectionCard
                            icon={CreditCard}
                            title="Payments and refunds"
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
                                        refundStates[refund.status];

                                    return (
                                        <li key={refund.id} className="py-3">
                                            <Row
                                                badge={
                                                    <StatusBadge state={state}>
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
                                                    refund.is_outside &&
                                                        refund.reason !==
                                                            'outside' &&
                                                        'given back in another way',
                                                    !refund.is_of_booking &&
                                                        'of a payment that is no part of the booking',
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
                            title="Mails"
                            action={moreMails}
                            flush
                        >
                            <ul className="divide-y text-sm/6">
                                {shownMails.map((mail) => {
                                    const title =
                                        mailKinds[mail.kind] ?? mail.kind;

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
                                                                    ? 'Waiting'
                                                                    : 'Failed'}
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
                        title="What happened"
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
                                                ? 'Booked here'
                                                : booking.is_request
                                                  ? 'Asked for on the site'
                                                  : 'Booked on the site'
                                            : (story[entry.what] ?? entry.what)}
                                        {entry.data.amount !== undefined &&
                                            `, ${priced(entry.data.amount, entry.data.currency ?? booking.currency)}`}
                                        {entry.data.problem &&
                                            `: ${(problems[entry.data.problem]?.[0] ?? entry.data.problem).toLowerCase()}`}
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
        { title: 'Bookings', href: list },
        { title: nameOf(booking), href: booking.url },
    ],
});
