<?php

namespace Narvi\Booking\Tests;

use App\Models\Integration;
use App\Site;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Narvi\Booking\Availability\Availability;
use Narvi\Booking\Availability\Clock;
use Narvi\Booking\Bookings;
use Narvi\Booking\Offers\BookingResource;
use Narvi\Booking\Offers\Offer;
use Narvi\Booking\Offers\ScheduleRow;
use Narvi\Booking\Payments\Payment;
use Narvi\Booking\Refused;
use Narvi\Booking\Reservations\Booking;
use Narvi\Booking\Reservations\Reservations;
use Narvi\Booking\Reservations\Wanted;
use Narvi\Payments\Payments as Engine;
use Narvi\Payments\Providers;
use Narvi\Payments\SeenStatus;
use Narvi\Payments\Tests\PretendProvider;
use Tests\TestCase;

require_once __DIR__.'/../../payments/tests/PretendProvider.php';

/**
 * The four businesses of the plan, in Rome, with a payment service that is only pretended.
 */
abstract class BookingTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadModule('booking');
        $this->travelTo('2027-03-01 10:00:00');
        config(['app.url' => 'https://example.com']);
        Site::current()->save(['name' => 'Rossi', 'language' => 'en']);
        Bookings::save(['timezone' => 'Europe/Rome', 'currency' => 'EUR', 'emails_to' => null, 'klarna' => false]);
        PretendProvider::reset();
        app(Providers::class)->add('pretend', PretendProvider::class);
        Integration::query()->create(['name' => 'shop/pretend', 'settings' => (object) ['environment' => 'live'], 'connected_at' => now()]);
    }

    /**
     * Rooms by the night: two for two people and one for three, with a deposit.
     *
     * @param  array<string, mixed>  $values
     */
    protected static function rooms(array $values = []): Offer
    {
        $offer = self::offer('double-room', ['unit' => 'night', 'min_units' => 2, 'max_units' => 14, 'check_in' => '15:00', 'check_out' => '10:00', 'buffer_after' => 120, 'max_people' => 3, 'vat_rate' => 1000, 'payment' => 'deposit', 'deposit_percent' => 30, 'cancellation' => [['hours' => 72, 'percent' => 100], ['hours' => 24, 'percent' => 50]], ...$values], [
            ['name' => 'Room 1', 'max_people' => 2], ['name' => 'Room 2', 'max_people' => 2], ['name' => 'Room 3', 'max_people' => 3],
        ], [
            ['from_date' => '2027-08-01', 'until_date' => '2027-08-31', 'amount' => 14000, 'per' => 'unit'],
            ['weekdays' => [5, 6], 'amount' => 12000, 'per' => 'unit'],
            ['amount' => 10000, 'per' => 'unit'],
        ]);
        ScheduleRow::query()->create(['kind' => 'closed', 'from_date' => '2027-11-01', 'until_date' => '2028-02-28']);

        return $offer;
    }

    /**
     * Tables by time and party, paid on arrival: four for two people and four for three or four.
     *
     * @param  array<string, mixed>  $values
     */
    protected static function dinner(array $values = []): Offer
    {
        $offer = self::offer('dinner', ['unit_minutes' => 120, 'max_people' => 4, 'buffer_after' => 15, 'lead_minutes' => 60, 'withdrawal' => false, ...$values],
            array_map(fn (int $table): array => ['name' => "Table $table", 'min_people' => $table < 5 ? 1 : 3, 'max_people' => $table < 5 ? 2 : 4], range(1, 8)), [['amount' => 0, 'per' => 'booking']]);
        self::hours($offer, ['weekdays' => [2, 3, 4, 5, 6, 7], 'opens' => '19:00', 'closes' => '23:30', 'every_minutes' => 30]);

        return $offer;
    }

    /**
     * Sessions with twenty places, paid in full, on Saturdays.
     *
     * @param  array<string, mixed>  $values
     */
    protected static function tour(array $values = []): Offer
    {
        $offer = self::offer('walking-tour', ['unit_minutes' => 180, 'max_people' => 6, 'takes' => 'people', 'payment' => 'full', 'withdrawal' => false, ...$values], [['name' => 'Anna, guide', 'capacity' => 20, 'shares' => 'same']], [
            ['min_people' => 5, 'amount' => 2200, 'per' => 'person'], ['amount' => 2500, 'per' => 'person'],
        ]);
        self::hours($offer, ['kind' => 'start', 'weekdays' => [6], 'from_date' => '2027-03-01', 'until_date' => '2027-10-31', 'opens' => '10:00']);
        self::hours($offer, ['kind' => 'start', 'is_exception' => true, 'from_date' => '2027-08-14', 'until_date' => '2027-08-14', 'opens' => '08:00']);

        return $offer;
    }

    /**
     * Appointments with one of two people, whom the visitor chooses.
     *
     * @param  array<string, mixed>  $values
     */
    protected static function consultation(array $values = []): Offer
    {
        $offer = self::offer('consultation', ['unit_minutes' => 45, 'buffer_after' => 15, 'chooses_resource' => true, 'lead_minutes' => 1440, ...$values], [['name' => 'Rossi'], ['name' => 'Bianchi']], []);
        [$rossi, $bianchi] = $offer->resources;
        $offer->prices()->createMany([['position' => 0, 'resource_id' => $rossi->id, 'amount' => 8000, 'per' => 'booking'], ['position' => 1, 'amount' => 7000, 'per' => 'booking']]);
        self::hours($offer, ['opens' => '09:00', 'closes' => '18:00', 'every_minutes' => 15]);
        self::hours($rossi, ['weekdays' => [1, 2, 3], 'opens' => '09:00', 'closes' => '13:00']);
        self::hours($bianchi, ['weekdays' => [4, 5], 'opens' => '14:00', 'closes' => '18:00']);

        return $offer->refresh();
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  list<array<string, mixed>>  $resources
     * @param  list<array<string, mixed>>  $prices
     */
    protected static function offer(string $code, array $values, array $resources, array $prices): Offer
    {
        $offer = Offer::query()->create(['code' => $code, 'slug' => $code, 'texts' => ['en' => ['title' => ucfirst($code)]], 'unit' => 'slot', 'published_at' => now()->subDay(), ...$values]);

        foreach ($resources as $position => $resource) {
            $offer->resources()->attach(BookingResource::query()->create($resource)->id, ['position' => $position]);
        }

        foreach ($prices as $position => $price) {
            $offer->prices()->create(['position' => $position, ...$price]);
        }

        return $offer->refresh();
    }

    /**
     * @param  Offer|BookingResource|null  $owner  null for the whole site
     * @param  array<string, mixed>  $values
     */
    protected static function hours(Offer|BookingResource|null $owner, array $values): ScheduleRow
    {
        return ScheduleRow::query()->create(['kind' => 'hours', 'offer_id' => $owner instanceof Offer ? $owner->id : null, 'resource_id' => $owner instanceof BookingResource ? $owner->id : null, ...$values]);
    }

    /**
     * The instant of a local time in Rome.
     */
    protected static function rome(string $time): CarbonImmutable
    {
        return Clock::instants(substr($time, 0, 10), substr($time, 11), 'Europe/Rome')[0];
    }

    /**
     * What the checkout sends after it showed the price.
     *
     * @param  CarbonImmutable|string  $when  the date for nights, and else the instant or a local time in Rome
     * @param  array<string, mixed>  $values
     */
    protected static function wanted(Offer $offer, CarbonImmutable|string $when, int $people = 2, int $units = 1, array $values = []): Wanted
    {
        $when = is_string($when) && ! $offer->isByNight() ? self::rome($when) : $when;
        $chosen = isset($values['resource']) ? BookingResource::query()->whereKey($values['resource'])->sole() : null;
        $start = Availability::find($offer, $when, $people, $units, $chosen);
        [$resource, $quote] = Availability::choose($offer, $start, $people);

        return new Wanted(...[
            'offer' => $offer->id, 'when' => $when, 'people' => $people, 'units' => $units, 'language' => 'en', 'name' => 'Anna Rossi', 'email' => 'anna'.random_int(1, 1_000_000_000).'@example.com',
            'provider' => $quote->due > 0 ? 'pretend' : null, 'terms' => 'The conditions.', 'seen' => $quote->seen($offer, $resource, $start, $people, 'en'), ...$values,
        ]);
    }

    /**
     * @param  CarbonImmutable|string  $when  as for wanted()
     * @param  array<string, mixed>  $values
     */
    protected static function take(Offer $offer, CarbonImmutable|string $when, int $people = 2, int $units = 1, array $values = []): Booking
    {
        return Reservations::take(self::wanted($offer->refresh(), $when, $people, $units, $values));
    }

    /**
     * The provider says from now on that somebody paid, and is asked.
     */
    protected static function pay(Payment|Booking $payment, SeenStatus $status = SeenStatus::Paid): Booking
    {
        PretendProvider::$status = $status;
        $payment = $payment instanceof Booking ? $payment->payments()->firstOrFail() : $payment;
        Engine::settle($payment);

        return Booking::query()->findOrFail($payment->booking_id);
    }

    /**
     * What the history of a booking says, without the data.
     *
     * @return list<string>
     */
    protected static function story(Booking $booking): array
    {
        return array_values($booking->history()->get()->map(fn ($entry): string => $entry->what === 'problem' ? "problem {$entry->data['problem']}" : $entry->what)->all());
    }

    protected function assertRefused(string $reason, callable $try, int $left = 0): void
    {
        try {
            $try();
        } catch (Refused $refused) {
            $this->assertSame([$reason, $left], [$refused->reason, $refused->left]);

            return;
        }

        $this->fail("It was not refused as \"$reason\".");
    }
}
