<?php

namespace Narvi\Booking\Reservations;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use Narvi\Booking\Availability\Quote;
use Narvi\Booking\Availability\Start;
use Narvi\Booking\Bookings;
use Narvi\Booking\Offers\Offer;
use Narvi\Booking\Offers\Party;
use Narvi\Booking\Payments\Payment;
use Narvi\Booking\Payments\Refund;
use Narvi\Payments\PaymentStatus;
use Narvi\Payments\RefundStatus;

/**
 * What somebody booked. Reservations::take() writes it, with a copy of what was promised, and nothing of that is read from the offer again. Amounts are in whole cents, with
 * VAT. Whoever changes one has it locked().
 *
 * @phpstan-import-type Line from Quote
 * @phpstan-import-type Children from Party
 *
 * @property int $id
 * @property int|null $number from the moment it is confirmed, shown by code(). A test has none
 * @property BookingStatus $status only move() changes it
 * @property bool $is_test paid with the test keys of a provider
 * @property string $secret_hash
 * @property string $secret whoever knows it sees the booking: it is in the address of its page
 * @property string|null $form_key
 * @property string|null $print
 * @property string $source "site" or "panel"
 * @property int|null $created_by
 * @property string|null $problem what a person must look at, one of PROBLEMS
 * @property list<array{int, int, int}>|null $clashes those of which a person was told: see Clashes
 * @property int $revision it grows with each line of the history
 * @property int|null $offer_id
 * @property string $title
 * @property array<int, string> $resource_names by the id of the resource. It stays when the place is free again
 * @property int|null $resource_id the one that was chosen, null when any would do
 * @property int $people who takes a place: see Party
 * @property list<Children>|null $children with the names and the prices that they had. Null when the offer counted nobody apart
 * @property int $units nights, or slots in a row
 * @property string $unit "night" or "slot"
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 * @property string $timezone
 * @property string $first_date local, as the next ones
 * @property string $last_date for nights the day of departure
 * @property string $starts_local "HH:MM"
 * @property string $ends_local
 * @property string|null $name
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $note
 * @property string|null $email_hash see emailHash()
 * @property string $language
 * @property string $currency
 * @property list<Line> $lines
 * @property int $total
 * @property int|null $vat_rate
 * @property int $vat_total
 * @property string $payment "full", "deposit" or "arrival"
 * @property int $due_now what is asked online
 * @property int $paid_total what came online for it. A second payment, or one after it was cancelled, is no part of it
 * @property int $paid_outside what a person wrote down as paid at the desk
 * @property int $refunded_total of paid_total
 * @property int $to_give_back of paid_total, all in all: what is not given back yet is leftToGiveBack()
 * @property list<array{until: string, percent: int}> $cancellation the instants until which a part comes back, the earliest first
 * @property bool $withdrawal
 * @property Carbon|null $withdrawn_at
 * @property string|null $terms_hash
 * @property Carbon|null $accepted_at when the visitor accepted the conditions
 * @property bool $is_request a visitor asked for it, and a person answers first
 * @property Carbon|null $answered_at when a person accepted or refused it
 * @property string|null $refusal why it was refused, as the visitor reads it
 * @property Carbon|null $hold_until while it is requested or pending
 * @property Carbon $placed_at
 * @property Carbon|null $confirmed_at
 * @property Carbon|null $ended_at when it expired or was cancelled
 * @property bool $no_show
 * @property array{tools: list<string>, address: string, ip: string|null, agent: string, cookies: array<string, string>}|null $visit from Measurement::visit(), until the money came or it ends
 * @property Carbon|null $anonymised_at
 * @property-read Offer|null $offer
 * @property-read Collection<int, Occupancy> $occupancies
 * @property-read Collection<int, Entry> $history
 * @property-read Collection<int, Payment> $payments the newest first
 * @property-read Collection<int, Refund> $refunds the newest first
 */
#[Table('booking_bookings')]
#[Unguarded]
#[Hidden(['secret', 'secret_hash', 'form_key', 'visit', 'email_hash'])]
class Booking extends Model
{
    /**
     * "no_place": it was paid when its place was gone, so it is not confirmed. "twice": two payments arrived. "after_end": money for a cancelled one arrived. "amount": the
     * provider received another amount. "refund": money could not go back. "dispute": who paid, or their bank, wants it back. "unreachable": the provider did not answer for a
     * day while a payment was open. "withdrawal": who booked withdraws from the contract. "clash": the place is busy in the calendar of another place too, see Clashes. It
     * never hides one about money.
     */
    public const array PROBLEMS = ['no_place', 'twice', 'after_end', 'amount', 'refund', 'dispute', 'unreachable', 'withdrawal', 'clash'];

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => BookingStatus::class, 'is_test' => 'boolean', 'resource_names' => 'array', 'children' => 'array', 'clashes' => 'array', 'is_request' => 'boolean', 'starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime', 'lines' => 'array',
            'cancellation' => 'array', 'withdrawal' => 'boolean', 'no_show' => 'boolean', 'visit' => 'encrypted:array', ...array_fill_keys(['secret', 'name', 'email', 'phone', 'note', 'refusal'], 'encrypted'),
            ...array_fill_keys(['withdrawn_at', 'accepted_at', 'answered_at', 'hold_until', 'placed_at', 'confirmed_at', 'ended_at', 'anonymised_at'], 'datetime'),
        ];
    }

    /**
     * Also one that was deleted since.
     *
     * @return BelongsTo<Offer, $this>
     */
    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class)->withTrashed();
    }

    /**
     * None once it expired or was cancelled. Only Reservations writes them.
     *
     * @return HasMany<Occupancy, $this>
     */
    public function occupancies(): HasMany
    {
        return $this->hasMany(Occupancy::class)->orderBy('id');
    }

    /**
     * @return HasMany<Entry, $this>
     */
    public function history(): HasMany
    {
        return $this->hasMany(Entry::class)->orderBy('id');
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    /**
     * @return HasMany<Refund, $this>
     */
    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    /**
     * The booking whose page has this secret in its address.
     */
    public static function withSecret(string $secret): ?self
    {
        return self::query()->firstWhere('secret_hash', hash('sha256', $secret));
    }

    /**
     * The booking with nobody else changing it until the end of the transaction. It comes before its payments, its refunds, its offer and the resources, in this order.
     */
    public static function locked(int $id): self
    {
        return self::query()->lockForUpdate()->findOrFail($id);
    }

    /**
     * By which the bookings of an email are found, because the email itself is encrypted.
     */
    public static function emailHash(string $email): string
    {
        return hash_hmac('sha256', Str::lower(trim($email)), (string) config('app.key'));
    }

    /**
     * Its number as people use it. The letter tells it from the number of an order.
     */
    public function code(): ?string
    {
        return $this->number === null ? null : "B-$this->number";
    }

    /**
     * The address of its page, or of one below it such as "/return".
     */
    public function path(string $below = ''): string
    {
        return Bookings::path($this->language, "reservations/$this->secret$below");
    }

    /**
     * Who comes, as it was when it was booked.
     */
    public function party(): Party
    {
        return new Party($this->people - array_sum(array_map(fn (array $band): int => $band['counts'] ? $band['count'] : 0, $this->children ?? [])), $this->children);
    }

    /**
     * Whether it holds its place only for a while, for an answer or for its money.
     */
    public function isWaiting(): bool
    {
        return in_array($this->status, [BookingStatus::Requested, BookingStatus::Pending], true);
    }

    /**
     * Whether its place is still held for the answer or the money. Holds may not have ended it yet, or asks again later.
     */
    public function isHeld(): bool
    {
        return $this->isWaiting() && $this->occupancies()->live()->exists();
    }

    /**
     * Whether nobody answered what the visitor asked for, in the time that there was.
     */
    public function isUnanswered(): bool
    {
        return $this->is_request && $this->answered_at === null && ($this->status === BookingStatus::Expired || ($this->status === BookingStatus::Requested && $this->hold_until <= now()));
    }

    /**
     * Whether the visitor took back what they asked for before anybody answered. When a person of the site ended it, the history says who.
     */
    public function isTakenBack(): bool
    {
        return $this->is_request && $this->answered_at === null && $this->status === BookingStatus::Cancelled && $this->history()->where('what', 'cancelled')->whereNotNull('user_id')->doesntExist();
    }

    /**
     * Whether money may have come, or may still come, although it is not paid: one is on its way, is another amount than was asked, or is still asked about.
     */
    public function isMoneyUnsure(): bool
    {
        return $this->payments()->where(fn (Builder $query) => $query->whereIn('status', [PaymentStatus::Processing, PaymentStatus::Review])->orWhereNotNull('check_at'))->exists();
    }

    public function start(): Start
    {
        return new Start($this->starts_at, $this->ends_at, $this->timezone, $this->first_date, $this->last_date, $this->units);
    }

    /**
     * What became of its money, apart from its state.
     *
     * @return 'none'|'on_arrival'|'waiting'|'on_its_way'|'part'|'paid'|'part_refunded'|'refunded' "none" when nothing is to pay
     */
    public function money(): string
    {
        $came = $this->paid_total + $this->paid_outside;

        return match (true) {
            $this->refunded_total > 0 => $this->refunded_total >= $came ? 'refunded' : 'part_refunded',
            $came > 0 => $came >= $this->total ? 'paid' : 'part',
            $this->payments->contains(fn (Payment $payment): bool => $payment->status === PaymentStatus::Processing) => 'on_its_way',
            $this->total === 0, in_array($this->status, [BookingStatus::Cancelled, BookingStatus::Refused, BookingStatus::Expired], true) => 'none',
            $this->status === BookingStatus::Pending, $this->status === BookingStatus::Requested && $this->due_now > 0 => 'waiting',
            default => 'on_arrival',
        };
    }

    /**
     * The payment that paid it. Another one that arrived later, or for one that was cancelled, is no part of its amounts.
     */
    public function paidBy(): ?Payment
    {
        return $this->paid_total === 0 ? null : Payment::query()->where('booking_id', $this->id)->where('status', PaymentStatus::Paid)->orderBy('paid_at')->orderBy('id')->first();
    }

    /**
     * What waits for an administrator who gives it back, less the refunds that are done or under way.
     */
    public function leftToGiveBack(): int
    {
        return $this->paid_total === 0 ? 0 : max(0, $this->to_give_back - $this->wentBack());
    }

    /**
     * What of paid_total went back or is on its way back.
     */
    public function wentBack(): int
    {
        return (int) $this->paidBy()?->refunds()->where('status', '!=', RefundStatus::Failed)->sum('amount');
    }

    /**
     * Those of which leftToGiveBack() is more than nothing.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function toGiveBack(Builder $query): void
    {
        $query->where('to_give_back', '>', 0)->whereRaw("to_give_back > (select coalesce(sum(amount), 0) from booking_refunds where status != 'failed' and payment_id = (
            select id from booking_payments where booking_id = booking_bookings.id and status = 'paid' order by paid_at, id limit 1))");
    }

    /**
     * Those that take a place on one of these local dates. The day of departure is no night.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function onDates(Builder $query, ?string $from, ?string $until): void
    {
        $query->when($until, fn (Builder $query) => $query->where('first_date', '<=', $until))
            ->when($from, fn (Builder $query) => $query->where(fn (Builder $query) => $query->where('last_date', '>', $from)->orWhere(fn (Builder $query) => $query->where('unit', 'slot')->where('last_date', $from))));
    }

    /**
     * Those that have a resource, or had it until they ended.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function hadResource(Builder $query, int $resource): void
    {
        // The operator is a question mark, which PDO takes for a value.
        $query->whereRaw('jsonb_exists(resource_names, ?)', [(string) $resource]);
    }

    /**
     * What is still to pay at the place. What went back made it cheaper: nobody pays it again.
     */
    public function leftToPay(): int
    {
        return max(0, $this->total - $this->paid_total - $this->paid_outside);
    }

    /**
     * Whether its page offers to withdraw from the contract: for the 14 days of the law after the one on which it was made, also when its time was sooner. What comes later a
     * person can still accept.
     */
    public function canBeWithdrawn(): bool
    {
        return $this->withdrawal && $this->withdrawn_at === null && $this->anonymised_at === null && in_array($this->status, [BookingStatus::Confirmed, BookingStatus::Completed], true)
            && $this->confirmed_at > now()->subDays(15);
    }

    /**
     * The only way from one state to another. Call it with the booking locked(). Whoever confirms or ends one also writes its place: see Reservations and Holds.
     *
     * @param  array<string, mixed>  $data  for the history
     *
     * @throws LogicException when a booking in this state cannot go there
     */
    public function move(BookingStatus $to, array $data = [], ?int $userId = null): void
    {
        if (! in_array($to, $this->status->next(), true)) {
            throw new LogicException("A booking cannot go from \"{$this->status->value}\" to \"$to->value\".");
        }

        $isConfirmed = $to === BookingStatus::Confirmed;
        $hasEnded = in_array($to, [BookingStatus::Cancelled, BookingStatus::Refused, BookingStatus::Expired], true);

        if ($isConfirmed && ! $this->is_test) {
            $this->number = (int) DB::selectOne("update booking_counters set value = value + 1 where name = 'bookings' returning value", [], false)->value;
        }

        $this->update([
            'status' => $to,
            'hold_until' => null,
            ...$isConfirmed ? ['confirmed_at' => now(), 'ended_at' => null] : [],
            ...$hasEnded ? ['ended_at' => now()] : [],
            // A test counts for no tool, and one that ended has nothing to tell them.
            ...$hasEnded || $this->is_test ? ['visit' => null] : [],
        ]);
        $this->tell($to->value, $data, $userId);
    }

    /**
     * Say that a person must look at it.
     *
     * @param  value-of<self::PROBLEMS>  $problem
     * @param  array<string, mixed>  $data
     */
    public function flag(string $problem, array $data = []): void
    {
        $this->update(['problem' => $problem]);
        $this->tell('problem', ['problem' => $problem, ...$data]);
    }

    /**
     * Write it in the history, and send it to whoever listens.
     *
     * @param  array<string, mixed>  $data  amounts, times and codes, never a name or an address
     */
    public function tell(string $what, array $data = [], ?int $userId = null): void
    {
        $this->update(['revision' => $this->revision + 1]);
        $this->history()->create(['at' => now(), 'what' => $what, 'user_id' => $userId, 'data' => $data]);
        BookingChanged::dispatch($this, $what, $data);
    }

    /**
     * Forget who booked it. What was booked, the times and the amounts stay for the books, and its page has no address any more.
     */
    public function anonymise(): void
    {
        DB::transaction(function (): void {
            $secret = Str::random(48);
            DB::table('booking_mails')->where('booking_id', $this->id)->delete();
            $this->update([...array_fill_keys(['name', 'email', 'email_hash', 'phone', 'note', 'refusal', 'visit', 'form_key', 'print'], null), 'secret' => $secret, 'secret_hash' => hash('sha256', $secret), 'anonymised_at' => now()]);
        });
    }
}
