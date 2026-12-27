import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { ComponentProps } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { Elsewhere } from '@/components/money-parts';
import { FormDialog } from '@/components/form-dialog';
import { FieldRow } from '@/components/field-row';
import { Button } from '@/components/ui/button';
import { DialogClose, DialogFooter } from '@/components/ui/dialog';
import { Textarea } from '@/components/ui/textarea';
import { Violations } from '@/components/violations';
import { useFreshErrors } from '@/hooks/use-form';
import { digitsOf, priced, typed, written } from '@/lib/amounts';
import { languageName } from '@/lib/language';
import { t } from '@/lib/t';
import type { Booking } from '@/pages/modules/booking/booking';
import {
    Choice,
    dateText,
    Line,
    Tick,
    whenOf,
} from '@/pages/modules/booking/parts';
import { askedOf, Beyond, Trial } from '@/pages/modules/booking/trial';
import type { Tried, TrialOffer } from '@/pages/modules/booking/trial';

type Opened = { open: boolean; onOpenChange: (open: boolean) => void };
type Own = Opened & { booking: Booking };
/** The buttons that answer a request go away with the answer. */
type Answer = Own & Pick<ComponentProps<typeof ConfirmDialog>, 'fallbackFocus'>;

const conflictHint = () => t('Reload to see it as it is.');

/** What a person typed as an amount, for a button: null when it is none. */
const amountOf = (text: string, currency: string) => {
    const amount = typed(text, digitsOf(currency));

    return typeof amount === 'number' ? amount : null;
};

const reasons = () => ({
    cancelled: t('The booking was cancelled'),
    withdrawal: t('The guest withdraws'),
    no_place: t('The place was gone'),
    agreement: t('Agreed with the guest'),
    other: t('Another reason'),
});

/** Two days from now where the place is, and never after it begins. */
const payDay = ({ timezone, first_date }: Booking) => {
    const day = new Date(Date.now() + 2 * 86_400_000).toLocaleDateString('sv', {
        timeZone: timezone,
    });

    return day < first_date ? day : first_date;
};

export function AcceptDialog({ booking, ...opened }: Answer) {
    const { currency, due_now: due } = booking;
    const [until, setUntil] = useState(() => payDay(booking));

    return (
        <ConfirmDialog
            {...opened}
            title={t('Accept the request?')}
            description={
                due > 0
                    ? t(
                          'The guest gets a mail with the page to pay :amount. The place is held until then, and booked once the money is there.',
                          { amount: priced(due, currency) },
                      )
                    : t(
                          'It is booked at once, and the guest gets a mail that confirms it.',
                      )
            }
            confirmLabel={t('Accept')}
            tone="default"
            data={{
                revision: booking.revision,
                ...(due > 0 ? { pay_until: until } : {}),
            }}
            disabled={due > 0 && until === ''}
            conflictHint={conflictHint()}
            form={{ action: `${booking.url}/accept`, method: 'post' }}
        >
            {due > 0 && (
                <Line
                    id="pay_until"
                    label={t('They pay until the end of')}
                    type="date"
                    required
                    hint={t(
                        'Without the money by then it ends, and the place is free.',
                    )}
                    value={until}
                    onChange={setUntil}
                />
            )}
        </ConfirmDialog>
    );
}

export function RefuseDialog({ booking, ...opened }: Answer) {
    const [reason, setReason] = useState('');

    return (
        <ConfirmDialog
            {...opened}
            title={t('Refuse the request?')}
            description={t(
                'The place is free at once, and the guest gets a mail with your reason. This cannot be undone.',
            )}
            confirmLabel={t('Refuse')}
            data={{ revision: booking.revision, reason }}
            disabled={reason.trim() === ''}
            conflictHint={conflictHint()}
            form={{ action: `${booking.url}/refuse`, method: 'post' }}
        >
            <FieldRow
                id="reason"
                label={t('Why')}
                hint={t(
                    'The guest reads it as you write it. Their language is :language.',
                    { language: languageName(booking.language) },
                )}
                required
            >
                {(control) => (
                    <Textarea
                        {...control}
                        rows={3}
                        maxLength={500}
                        value={reason}
                        onChange={({ target }) => setReason(target.value)}
                    />
                )}
            </FieldRow>
        </ConfirmDialog>
    );
}

export function CancelDialog({ booking, ...opened }: Own) {
    const { currency, paid_total: paid } = booking;
    const [amount, setAmount] = useState(() =>
        written(paid, digitsOf(currency)),
    );
    const back = amountOf(amount, currency);

    return (
        <ConfirmDialog
            {...opened}
            title={t('Cancel the booking?')}
            description={
                paid > 0
                    ? t(
                          'The place is free at once. The money does not go back by itself: you confirm the refund after this. This cannot be undone.',
                      )
                    : t('The place is free at once. This cannot be undone.')
            }
            confirmLabel={t('Cancel booking')}
            dismissLabel={t('Back')}
            data={{
                revision: booking.revision,
                give_back: paid > 0 ? back : null,
            }}
            disabled={paid > 0 && (back === null || back > paid)}
            conflictHint={conflictHint()}
            form={{ action: `${booking.url}/cancel`, method: 'post' }}
        >
            {paid > 0 && (
                <Line
                    id="give_back"
                    label={t('To give back, :currency', { currency })}
                    inputMode="decimal"
                    hint={t(
                        booking.refunded_total > 0
                            ? ':paid was paid online. By the conditions of the booking a guest who cancels now gets :back, with the :refunded that went back already.'
                            : ':paid was paid online. By the conditions of the booking a guest who cancels now gets :back.',
                        {
                            paid: priced(paid, currency),
                            back: priced(booking.given_back_now, currency),
                            refunded: priced(booking.refunded_total, currency),
                        },
                    )}
                    value={amount}
                    onChange={setAmount}
                />
            )}
            {booking.paid_outside > 0 && (
                <p className="text-sm/6">
                    {t(
                        ':amount was paid at the desk. Give it back there, and record it first.',
                        { amount: priced(booking.paid_outside, currency) },
                    )}
                </p>
            )}
        </ConfirmDialog>
    );
}

export function RefundDialog({
    booking,
    seen,
    ...opened
}: Own & {
    /** How many refunds are on the screen. */
    seen: number;
}) {
    const { currency, refundable } = booking;
    const [amount, setAmount] = useState(() =>
        written(
            Math.min(refundable, booking.left_to_give_back || refundable),
            digitsOf(currency),
        ),
    );
    const [reason, setReason] = useState(
        booking.withdrawn_at
            ? 'withdrawal'
            : booking.problem === 'no_place' || booking.status === 'expired'
              ? 'no_place'
              : booking.status === 'cancelled'
                ? 'cancelled'
                : 'agreement',
    );
    const [elsewhere, setElsewhere] = useState(false);
    const back = amountOf(amount, currency);

    return (
        <ConfirmDialog
            {...opened}
            title={t('Give money back')}
            description={t(
                'It goes back the way it was paid. This cannot be undone. The booking itself does not change.',
            )}
            confirmLabel={
                back === null
                    ? t('Give back')
                    : t(elsewhere ? 'Record :amount' : 'Give back :amount', {
                          amount: priced(back, currency),
                      })
            }
            data={{ seen, amount: back, reason, elsewhere }}
            disabled={back === null || back < 1 || back > refundable}
            form={{ action: `${booking.url}/refunds`, method: 'post' }}
        >
            <Line
                id="refund-amount"
                label={t('Amount, :currency', { currency })}
                inputMode="decimal"
                hint={t('Left of what was paid online: :amount.', {
                    amount: priced(refundable, currency),
                })}
                value={amount}
                onChange={setAmount}
            />
            <Choice
                id="refund-reason"
                label={t('Why')}
                value={reason}
                options={Object.entries(reasons())}
                onChange={setReason}
            />
            <Elsewhere checked={elsewhere} onChange={setElsewhere} />
        </ConfirmDialog>
    );
}

export function PaidDialog({ booking, ...opened }: Own) {
    const { currency } = booking;
    const most = booking.left_to_pay + booking.paid_outside;
    const [amount, setAmount] = useState(() =>
        written(most, digitsOf(currency)),
    );
    const paid = amountOf(amount, currency);
    const title = t(
        booking.left_to_pay > 0 ? 'Mark as paid' : 'Correct the amount paid',
    );

    return (
        <ConfirmDialog
            {...opened}
            title={title}
            description={t(
                'It only records it. An online payment counts by itself, once its provider has it.',
            )}
            confirmLabel={title}
            tone="default"
            data={{ amount: paid, revision: booking.revision }}
            disabled={paid === null || paid > most}
            conflictHint={conflictHint()}
            form={{ action: `${booking.url}/paid`, method: 'post' }}
        >
            <Line
                id="paid-amount"
                label={t('All that was paid there, :currency', { currency })}
                inputMode="decimal"
                hint={t(
                    booking.paid_outside > 0
                        ? 'At most :most. Recorded until now: :recorded.'
                        : 'At most :most.',
                    {
                        most: priced(most, currency),
                        recorded: priced(booking.paid_outside, currency),
                    },
                )}
                value={amount}
                onChange={setAmount}
            />
        </ConfirmDialog>
    );
}

export function AssignDialog({
    booking,
    resources,
    isOne,
    ...opened
}: Own & {
    resources: { id: number; name: string }[];
    /** With a place for each person nobody knows who sits where, so it stays with one. */
    isOne: boolean;
}) {
    const [chosen, setChosen] = useState(booking.resource_ids);
    // Where it is now stands first.
    const isNow = ({ id }: { id: number }) => booking.resource_ids.includes(id);
    const places = [
        ...resources.filter(isNow),
        ...resources.filter((resource) => !isNow(resource)),
    ];

    return (
        <ConfirmDialog
            {...opened}
            title={t('Change resource')}
            description={
                isOne
                    ? t('It must have room at that time. The price stays.')
                    : t(
                          'Such as another room, or two tables for one party. All must be free at that time. The price stays.',
                      )
            }
            confirmLabel={t('Change resource')}
            tone="default"
            data={{ resources: chosen, revision: booking.revision }}
            disabled={chosen.length === 0}
            conflictHint={conflictHint()}
            form={{ action: `${booking.url}/assign`, method: 'post' }}
        >
            <fieldset className="max-h-72 space-y-1 overflow-y-auto px-1">
                <legend className="sr-only">{t('Resources')}</legend>
                {places.map(({ id, name }) => (
                    <Tick
                        key={id}
                        checked={chosen.includes(id)}
                        onChange={(checked) =>
                            setChosen(
                                isOne
                                    ? [id]
                                    : checked
                                      ? [...chosen, id]
                                      : chosen.filter((other) => other !== id),
                            )
                        }
                    >
                        {name}
                    </Tick>
                ))}
            </fieldset>
        </ConfirmDialog>
    );
}

export function MoveDialog({
    booking,
    offer,
    ...opened
}: Own & { offer: TrialOffer }) {
    return (
        <FormDialog
            {...opened}
            title={t('Move the booking')}
            description={t(
                'Now: :when. The price and the length stay, and the last days to cancel move with it.',
                { when: whenOf(booking) },
            )}
        >
            <MoveForm
                booking={booking}
                offer={offer}
                onDone={() => opened.onOpenChange(false)}
            />
        </FormDialog>
    );
}

function MoveForm({
    booking,
    offer,
    onDone,
}: {
    booking: Booking;
    offer: TrialOffer;
    onDone: () => void;
}) {
    const [asked, setAsked] = useState(() =>
        askedOf(offer, {
            date: booking.first_date,
            people: String(booking.people),
            units: String(booking.units),
        }),
    );
    const [start, setStart] = useState<Tried | null>(null);
    const form = useForm({});
    const errors = useFreshErrors(form.errors, { asked, start });

    return (
        <form
            noValidate
            className="space-y-5"
            onSubmit={(event) => {
                event.preventDefault();

                if (start) {
                    form.transform(() => ({
                        when: start.key,
                        resource: asked.resource
                            ? Number(asked.resource)
                            : null,
                        beyond: start.beyond,
                        revision: booking.revision,
                    }));
                    form.post(`${booking.url}/move`, {
                        preserveScroll: true,
                        onSuccess: onDone,
                    });
                }
            }}
        >
            <Trial
                offer={offer}
                asked={asked}
                onAsk={setAsked}
                isFixed
                without={booking.id}
                chosen={start}
                onChoose={setStart}
            />
            <Beyond start={start} />
            <Violations errors={errors} />
            <DialogFooter>
                <DialogClose asChild>
                    <Button type="button" variant="outline">
                        {t('Cancel')}
                    </Button>
                </DialogClose>
                <Button disabled={form.processing || start === null}>
                    {start
                        ? t(
                              booking.unit === 'slot'
                                  ? 'Move to :day, :time'
                                  : 'Move to :day',
                              { day: dateText(asked.date), time: start.time },
                          )
                        : t('Move')}
                </Button>
            </DialogFooter>
        </form>
    );
}
