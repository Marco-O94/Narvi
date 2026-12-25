<?php

namespace Narvi\Booking\Mails;

use App\Site;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Support\Facades\DB;
use LogicException;
use Narvi\Booking\Bookings;
use Narvi\Booking\Reservations\Booking;
use Narvi\Booking\Reservations\BookingStatus;
use Narvi\Booking\Site\Shown;
use Narvi\Booking\Words;
use Narvi\Core\Mails\PlainLetter;
use Narvi\Payments\Money;
use Narvi\Payments\Providers;
use Narvi\Payments\Seller;

/**
 * What each mail of the bookings says.
 */
class Letter extends PlainLetter
{
    public function __construct(private readonly Mail $mail)
    {
        $booking = $mail->booking;
        $kind = $mail->kind;
        $this->title = $this->word("subject.$kind", ['booking' => $booking === null ? '' : Shown::nameOf($booking, $mail->language)]);

        match ($kind) {
            'confirmation' => $this->confirm(),
            'pay' => $this->accepted()->hold('pay')->what()->link($this->word('pay_link'), $this->booking()->path())->contact(),
            'payment_failed' => $mail->canBePaid() ? $this->hold('payment_failed')->link($this->word('pay_link'), $this->booking()->path()) : $this->say($this->word('payment_failed_late'))->toBooking(),
            'moved' => $this->move(),
            'cancelled' => $this->cancel(),
            'refunded' => $this->say($this->word('refunded', ['amount' => $this->amount((int) $mail->data['amount'], (string) $mail->data['currency'])]))->toBooking(),
            'no_place' => $this->say($this->word('no_place'))->say($this->back())->what()->toBooking(),
            'withdrawal' => $this->say($this->word('withdrawal'))->withdrawn()->toBooking(),
            'bookings' => $this->list(),
            'requested' => $this->hold('requested')->say($this->word($this->booking()->due_now > 0 ? 'requested_pay' : 'requested_free'))->what()->toBooking()->contact(),
            'refused' => $this->say($this->word('refused'))->say($this->booking()->refusal)->what()->contact(),
            'unanswered', 'taken_back' => $this->say($this->word($kind))->what()->contact(),
            // Never that nothing was charged while nobody knows it.
            'unpaid' => $this->say($this->word(($mail->data['is_unsure'] ?? false) || $this->booking()->isMoneyUnsure() ? 'unpaid_unsure' : 'unpaid'))->what()->contact(),
            'own_request' => $this->hold('own_request')->what()->who()->panel(),
            'own_booking' => $this->what()->who()->panel(),
            'own_cancelled' => $this->say($this->word('own_cancelled'))->what()->panel(),
            'own_withdrawal' => $this->say($this->word('own_withdrawal'))->withdrawn()->panel(),
            'own_problem' => $this->say($this->word("problems.{$mail->data['problem']}"))->what()->panel(),
            default => throw new LogicException("Nothing is written for \"$kind\"."),
        };
    }

    protected function language(): string
    {
        return $this->mail->language;
    }

    protected function heads(): array
    {
        $seller = Seller::current()['seller'];

        return [
            'replyTo' => $this->isForOwner() || $seller['email'] === null ? null : new Address($seller['email'], (string) $seller['name']),
            'before' => $this->mail->booking?->is_test === true ? "[{$this->word('test')}] " : '',
        ];
    }

    protected function signature(): array
    {
        $seller = Seller::current()['seller'];

        return $this->isForOwner() ? [] : array_values(array_filter([
            $seller['name'], $seller['address'], $seller['email'], $seller['phone'],
            $seller['tax_number'] === null ? null : $this->word('tax_number', ['number' => $seller['tax_number']]),
            $seller['register'],
        ]));
    }

    /**
     * The conditions as they were when it was booked. The law wants them in a form that one can keep, and a link can change.
     *
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        $terms = $this->mail->kind === 'confirmation' ? DB::table('booking_terms')->where('hash', $this->mail->booking?->terms_hash)->value('text') : null;

        return $terms === null ? [] : [Attachment::fromData(fn (): string => $terms, $this->word('file'))->withMime('text/plain; charset=UTF-8')];
    }

    /**
     * The confirmation of the contract, with all that the law asks for in it.
     */
    private function confirm(): self
    {
        $booking = $this->booking();
        $language = $this->mail->language;
        $payment = $booking->paidBy();
        $this->accepted()->say($this->word('confirmation'))
            ->say($booking->is_test ? Words::word('reservation.test', $language) : null)
            ->what()
            ->say(Seller::current()['vat_note'])
            ->say($payment === null ? null : $this->word('paid_with', ['provider' => app(Providers::class)->paidWith($payment->provider, $language, $payment->method)]))
            ->toBooking()
            ->heading(Words::word('cancel.title', $language));

        foreach (Shown::cancellation($booking->cancellation, $booking->paid_total, $booking->timezone, $booking->currency, $language) as $rule) {
            $this->say($rule);
        }

        $this->say(Words::word($booking->withdrawal ? 'withdrawal.yes' : 'withdrawal.no', $language));

        if ($booking->withdrawal) {
            $this->link(Words::word('reservation.withdraw', $language), $booking->path());
        }

        return $this->contact()
            ->say($booking->terms_hash === null ? null : $this->word('attached', ['file' => $this->word('file')]))
            ->say($this->word('no_invoice'));
    }

    /**
     * That a person said yes, to whoever asked first.
     */
    private function accepted(): self
    {
        return $this->say($this->booking()->is_request ? $this->word('accepted') : null);
    }

    /**
     * That the place is held until a moment: the present one, which can be another than when the mail was queued.
     */
    private function hold(string $word): self
    {
        $booking = $this->booking();

        return $this->say($this->word($word, ['until' => Shown::moment($booking->hold_until ?? throw new LogicException('Nothing is held any more.'), $booking->timezone, $this->mail->language)]));
    }

    private function move(): self
    {
        $booking = $this->booking();
        $email = Seller::current()['seller']['email'];
        $this->say($this->word('moved'))
            ->rows([[$this->word('before'), Shown::moment((string) $this->mail->data['from'], $booking->timezone, $this->mail->language)]])
            ->what()
            ->say($email === null ? null : $this->word('moved_no', ['email' => $email]));

        return $this->toBooking();
    }

    private function cancel(): self
    {
        $booking = $this->booking();

        return $this->say($this->word('cancelled'))->say($booking->paid_total === 0 ? null : $this->back() ?? $this->word('back_nothing'))->what()->toBooking();
    }

    /**
     * What goes back, when something does.
     */
    private function back(): ?string
    {
        $booking = $this->booking();
        // As it was when it was cancelled: the money may be back before the mail goes.
        $back = (int) ($this->mail->data['back'] ?? $booking->to_give_back);

        return $back === 0 ? null : $this->word('back', ['amount' => $this->amount($back, $booking->currency)]);
    }

    /**
     * When it was received, and of which contract.
     */
    private function withdrawn(): self
    {
        $booking = $this->booking();

        return $this->rows([
            [$this->word('moment'), Shown::moment($booking->withdrawn_at ?? now(), $booking->timezone, $this->mail->language)." ($booking->timezone)"],
            [$this->word('number'), $booking->code() ?? $booking->title],
            ...$booking->name === null ? [] : [[$this->word('name'), $booking->name]],
        ])->what();
    }

    /**
     * The addresses of the bookings of an email, for whoever lost them.
     */
    private function list(): self
    {
        $language = $this->mail->language;
        $this->say($this->word('bookings'));

        foreach (Booking::query()->whereKey($this->mail->data['bookings'] ?? [])->orderByDesc('id')->get() as $booking) {
            $this->link(implode(', ', [...$booking->code() === null ? [] : [Shown::nameOf($booking, $language)], $booking->title, Shown::day($booking->first_date, $language)]), $booking->path());
        }

        return $this->say($this->word('not_you'));
    }

    /**
     * What was booked, for when and for how much.
     */
    private function what(): self
    {
        $booking = $this->booking();
        $language = $this->mail->language;
        $resource = $this->isForOwner() ? implode(', ', $booking->resource_names) : Shown::resourceOf($booking, $language);
        $isByNight = $booking->unit === 'night';
        $this->heading($booking->title)->say(implode("\n", [...Shown::when($booking->start(), $isByNight, $language), $booking->party()->text($language), ...in_array($resource, [null, ''], true) ? [] : [$resource]]));

        if ($booking->total === 0) {
            return $this;
        }

        $vat = Shown::vat($booking->vat_rate, $booking->vat_total, $booking->currency, $language);

        return $this->rows([
            ...array_map(fn (array $line): array => [$line['text'], $line['total']], Shown::lines($booking->lines, $isByNight, $booking->currency, $language)),
            [Words::word('checkout.total', $language), $this->amount($booking->total, $booking->currency)],
            ...$vat === null ? [] : [[$vat, '']],
            ...array_map(fn (array $row): array => [$row['name'], $row['amount']], Shown::money($booking, $language)),
        ]);
    }

    /**
     * Who comes, for who takes the bookings.
     */
    private function who(): self
    {
        $booking = $this->booking();

        return $this->say(implode("\n", array_filter([$booking->name, $booking->email, $booking->phone])))->say($booking->note);
    }

    private function contact(): self
    {
        $email = Seller::current()['seller']['email'];

        return $this->say($email === null ? null : $this->word('complaints', ['email' => $email]));
    }

    private function toBooking(): self
    {
        $booking = $this->booking();

        return $this->link($this->word($booking->status === BookingStatus::Confirmed && $booking->withdrawn_at === null ? 'see' : 'see_only'), $booking->path());
    }

    private function panel(): self
    {
        return $this->link($this->word('panel'), route('booking.bookings.show', $this->booking(), absolute: false));
    }

    private function booking(): Booking
    {
        return $this->mail->booking ?? throw new LogicException('The mail is about no booking.');
    }

    private function amount(int $amount, string $currency): string
    {
        return Money::shown($amount, $currency, $this->mail->language);
    }

    private function isForOwner(): bool
    {
        return str_starts_with($this->mail->kind, 'own_');
    }

    /**
     * @param  array<string, string|int>  $values
     */
    private function word(string $name, array $values = []): string
    {
        return Words::word("mail.$name", $this->mail->language, ['site' => Site::current()->name, ...$values]);
    }
}
