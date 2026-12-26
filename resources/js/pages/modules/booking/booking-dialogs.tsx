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

const conflictHint = 'Reload to see it as it is.';

/** What a person typed as an amount, for a button: null when it is none. */
const amountOf = (text: string, currency: string) => {
    const amount = typed(text, digitsOf(currency));

    return typeof amount === 'number' ? amount : null;
};

const reasons = {
    cancelled: 'The booking was cancelled',
    withdrawal: 'The guest withdraws',
    no_place: 'The place was gone',
    agreement: 'Agreed with the guest',
    other: 'Another reason',
};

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
            title="Accept the request?"
            description={
                due > 0
                    ? `The guest gets a mail with the page to pay ${priced(due, currency)}. The place is held until then, and booked once the money is there.`
                    : 'It is booked at once, and the guest gets a mail that confirms it.'
            }
            confirmLabel="Accept"
            tone="default"
            data={{
                revision: booking.revision,
                ...(due > 0 ? { pay_until: until } : {}),
            }}
            disabled={due > 0 && until === ''}
            conflictHint={conflictHint}
            form={{ action: `${booking.url}/accept`, method: 'post' }}
        >
            {due > 0 && (
                <Line
                    id="pay_until"
                    label="They pay until the end of"
                    type="date"
                    required
                    hint="Without the money by then it ends, and the place is free."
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
            title="Refuse the request?"
            description="The place is free at once, and the guest gets a mail with your reason. This cannot be undone."
            confirmLabel="Refuse"
            data={{ revision: booking.revision, reason }}
            disabled={reason.trim() === ''}
            conflictHint={conflictHint}
            form={{ action: `${booking.url}/refuse`, method: 'post' }}
        >
            <FieldRow
                id="reason"
                label="Why"
                hint={`The guest reads it as you write it. Their language is ${languageName(booking.language)}.`}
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
            title="Cancel the booking?"
            description={
                paid > 0
                    ? 'The place is free at once. The money does not go back by itself: you confirm the refund after this. This cannot be undone.'
                    : 'The place is free at once. This cannot be undone.'
            }
            confirmLabel="Cancel booking"
            data={{
                revision: booking.revision,
                give_back: paid > 0 ? back : null,
            }}
            disabled={paid > 0 && (back === null || back > paid)}
            conflictHint={conflictHint}
            form={{ action: `${booking.url}/cancel`, method: 'post' }}
        >
            {paid > 0 && (
                <Line
                    id="give_back"
                    label={`To give back, ${currency}`}
                    inputMode="decimal"
                    hint={`${priced(paid, currency)} was paid online. By the conditions of the booking a guest who cancels now gets ${priced(booking.given_back_now, currency)}${booking.refunded_total > 0 ? `, with the ${priced(booking.refunded_total, currency)} that went back already` : ''}.`}
                    value={amount}
                    onChange={setAmount}
                />
            )}
            {booking.paid_outside > 0 && (
                <p className="text-sm/6">
                    {priced(booking.paid_outside, currency)} was paid at the
                    desk. Give it back there, and write it down first.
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
            title="Give money back"
            description="It goes back the way it was paid. This cannot be undone. The booking itself does not change."
            confirmLabel={
                back === null
                    ? 'Give back'
                    : `${elsewhere ? 'Write down' : 'Give back'} ${priced(back, currency)}`
            }
            data={{ seen, amount: back, reason, elsewhere }}
            disabled={back === null || back < 1 || back > refundable}
            form={{ action: `${booking.url}/refunds`, method: 'post' }}
        >
            <Line
                id="refund-amount"
                label={`Amount, ${currency}`}
                inputMode="decimal"
                hint={`Left of what was paid online: ${priced(refundable, currency)}.`}
                value={amount}
                onChange={setAmount}
            />
            <Choice
                id="refund-reason"
                label="Why"
                value={reason}
                options={Object.entries(reasons)}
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

    return (
        <ConfirmDialog
            {...opened}
            title="Paid at the desk"
            description="It only writes it down. An online payment counts by itself, once its provider has it."
            confirmLabel="Write down"
            tone="default"
            data={{ amount: paid, revision: booking.revision }}
            disabled={paid === null || paid > most}
            conflictHint={conflictHint}
            form={{ action: `${booking.url}/paid`, method: 'post' }}
        >
            <Line
                id="paid-amount"
                label={`All that was paid there, ${currency}`}
                inputMode="decimal"
                hint={`At most ${priced(most, currency)}.${booking.paid_outside > 0 ? ` Written down until now: ${priced(booking.paid_outside, currency)}.` : ''}`}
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
            title="Give it another place"
            description={
                isOne
                    ? 'It must have room at that time. The price stays.'
                    : 'Such as another room, or two tables for one party. All must be free at that time. The price stays.'
            }
            confirmLabel="Save"
            tone="default"
            data={{ resources: chosen, revision: booking.revision }}
            disabled={chosen.length === 0}
            conflictHint={conflictHint}
            form={{ action: `${booking.url}/assign`, method: 'post' }}
        >
            <fieldset className="max-h-72 space-y-1 overflow-y-auto px-1">
                <legend className="sr-only">Resources</legend>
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
            title="Move the booking"
            description={`Now: ${whenOf(booking)}. The price and the length stay, and the last days to cancel move with it.`}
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
                        Cancel
                    </Button>
                </DialogClose>
                <Button disabled={form.processing || start === null}>
                    {start
                        ? `Move to ${dateText(asked.date)}${booking.unit === 'slot' ? `, ${start.time}` : ''}`
                        : 'Move'}
                </Button>
            </DialogFooter>
        </form>
    );
}
