<?php

namespace Narvi\Booking\Reservations;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Narvi\Booking\Availability\Availability;
use Narvi\Booking\Availability\Clock;
use Narvi\Booking\Availability\Quote;
use Narvi\Booking\Availability\Start;
use Narvi\Booking\Calendars\Calendar;
use Narvi\Booking\Offers\BookingResource;
use Narvi\Booking\Offers\Offer;
use Narvi\Booking\Offers\Party;
use Narvi\Booking\Payments\Payments;
use Narvi\Booking\Refused;
use Narvi\Payments\ProviderUnreachable;

/**
 * Takes, keeps and frees places, and nothing else writes a row of Occupancy. No place is given twice, because whoever wants one first locks the rows of its resources, in the
 * order of their id, and only then counts what is taken. All locks are taken in this order: booking, payment, refund, offer, resources.
 */
final class Reservations
{
    /** How many bookings of one email can wait for a payment at the same time. */
    private const int WAITING = 3;

    /** How many bookings to come one email can have for which nothing was paid online. */
    private const int UNPAID = 5;

    /**
     * Book a place, or give back the booking that the same form made before. What is due is then to pay on the page of its newest payment. Call it outside a transaction,
     * because it asks a payment service.
     *
     * @throws Refused
     */
    public static function take(Wanted $wanted): Booking
    {
        self::giveUpFormer($wanted);

        try {
            $booking = DB::transaction(fn (): Booking => self::write($wanted));
        } catch (UniqueConstraintViolationException $exception) {
            // The same form at the same moment, for two resources: the other one won.
            $booking = self::sentBefore($wanted) ?? throw $exception;
        } catch (Refused $refused) {
            $offer = in_array($refused->reason, ['full', 'closed'], true) ? Offer::query()->find($wanted->offer) : null;

            throw $offer === null ? $refused : new Refused($refused->reason, $refused->left, Availability::near($offer, $wanted->when, Party::of($offer, $wanted->people, $wanted->children, true)->people, $wanted->units, $wanted->resource === null ? null : BookingResource::query()->find($wanted->resource)));
        }

        $payment = $booking->payments()->first();

        if ($payment !== null) {
            Payments::start($payment);
        }

        return $booking->refresh();
    }

    /**
     * Keep the place of a booking that waits for its money until a moment, which can also be earlier than now set. When its hold is over it is taken again, if it is still
     * free. Call it in a transaction with the booking locked.
     *
     * @return bool false when the place is gone, the booking waits for nothing any more, or its start has passed: then nothing changed
     */
    public static function keep(Booking $booking, CarbonInterface $until): bool
    {
        if ($booking->status !== BookingStatus::Pending || ! self::hold($booking, $until)) {
            return false;
        }

        $booking->update(['hold_until' => $until]);

        return true;
    }

    /**
     * The same, and never for shorter than was promised already.
     */
    public static function extend(Booking $booking, CarbonInterface $until): bool
    {
        return self::keep($booking, $booking->hold_until?->max($until) ?? $until);
    }

    /**
     * Give a booking its place for good, also one whose hold is over when the place is still free. Call it in a transaction with the booking locked.
     *
     * @param  array<string, mixed>  $data  for the history
     * @return bool false when the place is gone or the start has passed: then nothing changed
     */
    public static function confirm(Booking $booking, array $data = []): bool
    {
        if (! self::hold($booking, null)) {
            return false;
        }

        $booking->move(BookingStatus::Confirmed, $data);

        return true;
    }

    /**
     * Let others have its place. Call it in a transaction with the booking locked.
     */
    public static function free(Booking $booking): void
    {
        $booking->occupancies()->delete();
    }

    /**
     * Give a booking another time, or another resource. What it costs stays, and so does its length.
     *
     * @param  CarbonImmutable|string  $when  as for Availability::find()
     * @param  int|null  $resource  null to stay where it is when there is room, and else for any other
     *
     * @throws Refused
     */
    public static function move(Booking $booking, CarbonImmutable|string $when, ?int $resource = null, bool $isBeyond = false, ?int $userId = null): Booking
    {
        return DB::transaction(function () use ($booking, $when, $resource, $isBeyond, $userId): Booking {
            $booking = self::changeable($booking);
            $offer = self::offerOf($booking) ?? throw new Refused('gone');
            $chosen = $resource === null ? null : (BookingResource::query()->find($resource) ?? throw new Refused('resource'));
            $now = array_values($booking->occupancies()->get()->pluck('resource_id')->all());
            $among = self::lockAmong($offer, $booking->people, $chosen, true, $now);
            $start = Availability::find($offer, $when, $booking->people, $booking->units, $chosen, $booking, $isBeyond, $among, $booking->start()->unitMinutes());
            $taken = array_find($start->resources, fn (BookingResource $one): bool => in_array($one->id, $now, true)) ?? $start->resources[0];
            $data = ['from' => $booking->starts_at->toIso8601ZuluString(), 'to' => $start->startsAt->toIso8601ZuluString(), 'was' => $now, 'is' => [$taken->id]];
            // The conditions are real hours before the start.
            $later = $start->startsAt->getTimestamp() - $booking->starts_at->getTimestamp();

            self::occupy($booking, $offer, [$taken], $start, $booking->hold_until);
            $booking->update([
                ...self::times($start),
                'resource_id' => $chosen->id ?? ($booking->resource_id === null ? null : $taken->id),
                'cancellation' => array_map(fn (array $step): array => [...$step, 'until' => CarbonImmutable::parse($step['until'])->addSeconds($later)->toIso8601ZuluString()], $booking->cancellation),
            ]);
            $booking->tell('moved', $data, $userId);

            return $booking;
        });
    }

    /**
     * Give a booking exactly these resources, such as two tables for one party, or a room for a stylist. They need not be of its offer.
     *
     * @param  non-empty-list<int>  $resources
     *
     * @throws Refused
     */
    public static function assign(Booking $booking, array $resources, ?int $userId = null): Booking
    {
        return DB::transaction(function () use ($booking, $resources, $userId): Booking {
            $booking = self::changeable($booking);
            $offer = self::offerOf($booking) ?? throw new Refused('gone');
            $resources = array_values(array_unique($resources));
            $now = array_values($booking->occupancies()->get()->pluck('resource_id')->all());
            $found = self::lock([...$resources, ...$now])->only($resources);

            // How many people sit at each nobody knows, so a seat for each cannot be shared out.
            if (count($found) !== count($resources) || ($offer->takes === 'people' && count($resources) > 1) || $found->contains(fn (BookingResource $one): bool => ! $one->is_active || $one->zone() !== $booking->timezone)) {
                throw new Refused('resource');
            }

            if (! self::haveRoom($booking, $offer, $found)) {
                throw new Refused('full');
            }

            self::occupy($booking, $offer, array_values($found->all()), $booking->start(), $booking->hold_until);
            // From now on no other one will do: see hold().
            $booking->update(['resource_id' => $resources[0]]);
            $booking->tell('assigned', ['was' => $now, 'is' => $resources], $userId);

            return $booking;
        });
    }

    /**
     * Change how much of a resource can be taken. Whoever booked all of it has all of it afterwards too, so nobody sits next to a private party. It takes nothing away from
     * anybody: with less room some bookings do not fit any more, see Availability::tooMany(). Call it in a transaction with the row of the resource locked.
     */
    public static function resize(BookingResource $resource, int $capacity): void
    {
        $resource->update(['capacity' => $capacity]);
        Occupancy::query()->where('resource_id', $resource->id)->where('until_at', '>', now())
            ->where(fn (Builder $query) => $query->whereNotNull('calendar_id')->orWhereIn('offer_id', Offer::withTrashed()->where('takes', 'all')->select('id')))->update(['units' => $capacity]);
    }

    /**
     * Take a resource when it is busy in the calendar of another place, all of it, and free it when it is not any more. It is busy there whatever is booked here, so nothing is
     * refused: see Clashes. Call it in a transaction.
     *
     * @param  list<array{CarbonImmutable, CarbonImmutable, CarbonImmutable, CarbonImmutable}>  $busy  all that is busy there: from when to when it takes the resource, and the same without our buffers
     */
    public static function mirror(Calendar $calendar, array $busy): void
    {
        $resource = self::lock([$calendar->resource_id])->sole();
        $keyOf = fn (?CarbonImmutable ...$times): string => implode('|', array_map(fn (?CarbonImmutable $at): ?int => $at?->getTimestamp(), $times));
        $keyOfPlace = fn (Occupancy $place): string => $keyOf($place->from_at, $place->until_at, $place->starts_at, $place->ends_at);
        $new = [];

        foreach ($busy as [$from, $until, $starts, $ends]) {
            $new[$keyOf($from, $until, $starts, $ends)] = ['resource_id' => $resource->id, 'calendar_id' => $calendar->id, 'starts_at' => $starts->utc(), 'ends_at' => $ends->utc(), 'from_at' => $from->utc(), 'until_at' => $until->utc(), 'units' => $resource->capacity];
        }

        // What stays keeps its row.
        [$same, $gone] = Occupancy::query()->where('calendar_id', $calendar->id)->get()->partition(fn (Occupancy $place): bool => isset($new[$keyOfPlace($place)]));
        Occupancy::query()->whereKey($gone->modelKeys())->delete();

        foreach (array_chunk(array_values(array_diff_key($new, array_flip($same->map($keyOfPlace)->all()))), 500) as $rows) {
            Occupancy::query()->insert($rows);
        }
    }

    /**
     * For the schedule: what is over is completed. Its place stays as it was.
     */
    public static function complete(): void
    {
        foreach (Booking::query()->where('status', BookingStatus::Confirmed)->where('ends_at', '<=', now())->lazyById(100) as $booking) {
            rescue(fn () => DB::transaction(function () use ($booking): void {
                $booking = Booking::locked($booking->id);

                if ($booking->status === BookingStatus::Confirmed && $booking->ends_at <= now()) {
                    $booking->move(BookingStatus::Completed);
                }
            }));
        }
    }

    /**
     * Before anything is locked, because it asks a payment service.
     */
    private static function giveUpFormer(Wanted $wanted): void
    {
        $former = $wanted->former?->refresh();

        // The second click of the same form means the booking that the first one made.
        if ($former === null || $former->status !== BookingStatus::Pending || ($wanted->formKey !== null && $former->form_key === $wanted->formKey)) {
            return;
        }

        try {
            Holds::giveUp($former);
        } catch (ProviderUnreachable) {
            throw new Refused('busy');
        }
    }

    private static function write(Wanted $wanted): Booking
    {
        $offer = Offer::query()->sharedLock()->find($wanted->offer);

        if ($offer === null || ! $offer->isPublic()) {
            throw new Refused('gone');
        }

        $chosen = $wanted->resource === null ? null : (BookingResource::query()->find($wanted->resource) ?? throw new Refused('resource'));
        $party = Party::of($offer, $wanted->people, $wanted->children, $wanted->isBeyond);
        $among = self::lockAmong($offer, $party->people, $chosen, $wanted->isBeyond);
        $before = self::sentBefore($wanted);

        if ($before !== null) {
            return $before;
        }

        $emailHash = $wanted->email === null ? null : Booking::emailHash($wanted->email);

        if (! $wanted->isByHand && $emailHash !== null) {
            $theirs = Booking::query()->where('email_hash', $emailHash);

            if ($theirs->clone()->whereIn('status', [BookingStatus::Requested, BookingStatus::Pending])->where('hold_until', '>', now())->count() >= self::WAITING
                // Each takes a place for good, and nothing says that the email is theirs.
                || $theirs->clone()->where('status', BookingStatus::Confirmed)->where('ends_at', '>', now())->where('source', 'site')->where('paid_total', 0)->count() >= self::UNPAID) {
                throw new Refused('many');
            }
        }

        // From here on the clock is read, and what is taken: the wait for the lock may have been long.
        $start = Availability::find($offer, $wanted->when, $party->people, $wanted->units, $chosen, isBeyond: $wanted->isBeyond, among: $among);
        [$resource, $quote] = Availability::choose($offer, $start, $party);

        if (! $wanted->isByHand && ! hash_equals($quote->seen($offer, $resource, $start, $party, $wanted->language), (string) $wanted->seen)) {
            throw new Refused('changed');
        }

        $due = match (true) {
            ! $wanted->isByHand => $quote->due,
            // Whoever asks for a payment of what is paid on arrival wants all of it.
            $wanted->payUntil !== null => $quote->due ?: $quote->total,
            default => 0,
        };

        if ($due > 0 && ! Quote::canBePaid($due)) {
            throw new Refused('amount');
        }

        // Whoever writes it down in the panel is the person who would answer.
        $isRequest = $offer->by_request && ! $wanted->isByHand;

        if ($due > 0 && ! $wanted->isByHand && ! $isRequest && $wanted->provider === null) {
            throw new Refused('payment');
        }

        $secret = Str::random(48);
        $until = match (true) {
            $isRequest => now()->addHours($offer->answer_hours)->min($start->startsAt),
            $due === 0 => null,
            default => $wanted->payUntil ?? now()->addMinutes(Holds::MINUTES),
        };
        $booking = Booking::query()->create([
            'status' => $isRequest ? BookingStatus::Requested : BookingStatus::Pending, 'is_request' => $isRequest, 'is_test' => $wanted->isTest, 'secret_hash' => hash('sha256', $secret), 'secret' => $secret,
            'form_key' => $wanted->formKey, 'print' => $wanted->print(), 'source' => $wanted->isByHand ? 'panel' : 'site', 'created_by' => $wanted->userId, 'revision' => 1,
            'offer_id' => $offer->id, 'title' => Str::limit($offer->text('title', $wanted->language) ?? $offer->code, 190), 'resource_names' => [], 'resource_id' => $chosen?->id,
            'people' => $party->people, 'children' => $party->children, 'units' => $wanted->units, 'unit' => $offer->unit, ...self::times($start),
            'name' => $wanted->name, 'email' => $wanted->email, 'phone' => $wanted->phone, 'note' => $wanted->note, 'email_hash' => $emailHash, 'language' => $wanted->language,
            'currency' => $quote->currency, 'lines' => $quote->lines, 'total' => $quote->total, 'vat_rate' => $quote->vatRate, 'vat_total' => $quote->vat,
            'payment' => match (true) {
                $due === 0 => 'arrival',
                $due === $quote->total => 'full',
                default => 'deposit',
            },
            'due_now' => $due, 'cancellation' => $quote->cancellation, 'withdrawal' => $offer->withdrawal,
            'terms_hash' => $wanted->terms === null ? null : self::terms($wanted->language, $wanted->terms), 'accepted_at' => $wanted->terms === null ? null : now(),
            'hold_until' => $until, 'placed_at' => now(), 'visit' => $wanted->isTest ? null : $wanted->visit,
        ])->refresh();
        self::occupy($booking, $offer, [$resource], $start, $until);
        $booking->tell('placed', ['total' => $booking->total, 'due' => $booking->due_now, 'currency' => $booking->currency], $wanted->userId);

        if ($isRequest) {
            return $booking;
        }

        if ($due === 0) {
            $booking->move(BookingStatus::Confirmed, userId: $wanted->userId);
        } elseif ($wanted->provider !== null) {
            Payments::add($booking, $wanted->provider);
        }

        return $booking;
    }

    /**
     * The booking that this form made before.
     *
     * @throws Refused when the form was sent before with something else in it
     */
    private static function sentBefore(Wanted $wanted): ?Booking
    {
        $booking = $wanted->formKey === null ? null : Booking::query()->firstWhere('form_key', $wanted->formKey);

        return $booking === null || hash_equals((string) $booking->print, $wanted->print()) ? $booking : throw new Refused('changed');
    }

    private static function terms(string $language, string $text): string
    {
        $hash = hash('sha256', "$language\n$text");
        DB::table('booking_terms')->insertOrIgnore(['hash' => $hash, 'language' => $language, 'text' => $text, 'created_at' => now()]);

        return $hash;
    }

    /**
     * Give a booking its place until a moment, or for good with null.
     */
    private static function hold(Booking $booking, ?CarbonInterface $until): bool
    {
        $offer = self::offerOf($booking);
        $former = array_keys($booking->resource_names);
        // Another place will do only when nobody chose this one, and no person gave it.
        $others = $offer !== null && ! $offer->trashed() && $booking->resource_id === null && count($former) === 1 ? Availability::resources($offer, $booking->people) : new Collection;
        $locked = self::lock([...$former, ...$others->modelKeys()]);
        // As they are after the wait, in the order of the offer.
        $order = array_flip($others->modelKeys());
        $others = $locked->only(array_keys($order))->except($former)->filter(fn (BookingResource $one): bool => $one->is_active && $one->fits($booking->people))->sortBy(fn (BookingResource $one): int => $order[$one->id]);
        $now = now();

        if ($booking->starts_at <= $now) {
            return false;
        }

        $places = $booking->occupancies()->get();

        if ($places->isNotEmpty() && $places->every(fn (Occupancy $place): bool => $place->expires_at === null || $place->expires_at > $now)) {
            $booking->occupancies()->update(['expires_at' => $until]);

            return true;
        }

        if ($offer === null || $former === []) {
            return false;
        }

        $same = $locked->only($former);

        if (count($same) === count($former) && $same->every(fn (BookingResource $one): bool => $one->is_active) && self::haveRoom($booking, $offer, $same)) {
            self::occupy($booking, $offer, array_values($same->all()), $booking->start(), $until);

            return true;
        }

        $other = Availability::openAt($offer, $others, $booking->start())
            ->first(fn (BookingResource $one): bool => Quote::of($offer, $one, $booking->start(), $booking->party())?->total === $booking->total && self::haveRoom($booking, $offer, new Collection([$one])));

        if ($other === null) {
            return false;
        }

        self::occupy($booking, $offer, [$other], $booking->start(), $until);

        return true;
    }

    /**
     * Whether each of these has room for a booking, whose own place counts as free. Only with all of them locked.
     *
     * @param  Collection<int, BookingResource>  $resources
     */
    private static function haveRoom(Booking $booking, Offer $offer, Collection $resources): bool
    {
        $start = $booking->start();
        $taken = Availability::taken(array_values($resources->modelKeys()), ...$start->taken($offer), without: $booking->id);

        return $resources->every(fn (BookingResource $one): bool => Availability::room($offer, $one, $start, $taken[$one->id] ?? []) >= $offer->takesOf($one, $booking->people));
    }

    /**
     * Write the place of a booking in the stead of the one that it had. Only with the resources locked, and once there is room.
     *
     * @param  list<BookingResource>  $resources
     */
    private static function occupy(Booking $booking, Offer $offer, array $resources, Start $start, CarbonInterface|string|null $until): void
    {
        [$from, $end] = $start->taken($offer);
        self::free($booking);

        foreach ($resources as $resource) {
            $booking->occupancies()->create(['resource_id' => $resource->id, 'offer_id' => $offer->id, 'starts_at' => $start->startsAt, 'from_at' => $from, 'until_at' => $end, 'units' => $offer->takesOf($resource, $booking->people), 'expires_at' => $until]);
        }

        $booking->update(['resource_names' => array_column($resources, 'name', 'id')]);
    }

    /**
     * Lock the resources that can serve a party, and those that a booking has now, and give the first ones as they are after the wait.
     *
     * @param  list<int>  $more
     * @return Collection<int, BookingResource>
     */
    private static function lockAmong(Offer $offer, int $people, ?BookingResource $chosen, bool $isBeyond, array $more = []): Collection
    {
        $locked = self::lock([...Availability::resources($offer, $people, $chosen, $isBeyond)->modelKeys(), ...$more]);

        return Availability::resources($offer, $people, $chosen, $isBeyond)->filter(fn (BookingResource $one): bool => $locked->contains($one->id))->values();
    }

    /**
     * Let nobody else count or take these until the end of the transaction. Always in the order of their id, so that no two wait for each other.
     *
     * @param  array<int>  $ids
     * @return Collection<int, BookingResource>
     */
    private static function lock(array $ids): Collection
    {
        return BookingResource::query()->whereKey(array_values(array_unique($ids)))->orderBy('id')->lockForUpdate()->get();
    }

    private static function changeable(Booking $booking): Booking
    {
        $booking = Booking::locked($booking->id);

        return in_array($booking->status, [BookingStatus::Pending, BookingStatus::Confirmed], true) ? $booking : throw new Refused('ended');
    }

    /**
     * With nobody changing it. Also one that is not public any more.
     */
    private static function offerOf(Booking $booking): ?Offer
    {
        return $booking->offer_id === null ? null : Offer::withTrashed()->sharedLock()->find($booking->offer_id);
    }

    /**
     * @return array<string, mixed>
     */
    private static function times(Start $start): array
    {
        return [
            'starts_at' => $start->startsAt, 'ends_at' => $start->endsAt, 'timezone' => $start->timezone, 'first_date' => $start->firstDate, 'last_date' => $start->lastDate,
            'starts_local' => Clock::time($start->startsAt, $start->timezone), 'ends_local' => Clock::time($start->endsAt, $start->timezone),
        ];
    }
}
