<?php

namespace Narvi\Booking\Tests;

use App\Models\User;
use Carbon\CarbonImmutable;
use Narvi\Booking\Offers\Offer;
use Narvi\Booking\Reservations\Booking;

require_once __DIR__.'/BookingTestCase.php';

abstract class PanelTestCase extends BookingTestCase
{
    protected const string URL = '/admin/booking';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    protected function signIn(bool $isAdministrator = true, bool $hasTypedPassword = true): User
    {
        $user = $isAdministrator ? User::factory()->admin()->create() : User::factory()->create();
        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => $hasTypedPassword ? now()->getTimestamp() : 0]);

        return $user;
    }

    /**
     * The props of a screen.
     *
     * @return array<string, mixed>
     */
    protected function screen(string $path): array
    {
        return $this->get(self::URL.$path)->assertOk()->viewData('page')['props'];
    }

    /**
     * What the form of a new booking sends.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    protected static function form(Offer $offer, string $when, array $values = []): array
    {
        static $made = 0;

        return ['form_key' => str_pad((string) ++$made, 40, 'a'), 'offer' => $offer->id, 'when' => $offer->isByNight() ? $when : self::key(self::rome($when)), 'people' => 2, 'units' => 1, 'resource' => null, 'beyond' => false, 'name' => 'Anna Rossi', 'email' => null, 'phone' => null, 'note' => null, 'language' => 'en', 'pay_until' => null, ...$values];
    }

    protected static function key(CarbonImmutable $at): string
    {
        return $at->utc()->format('Y-m-d\TH:i:s\Z');
    }

    protected static function url(Booking $booking, string $below = ''): string
    {
        return self::URL."/bookings/$booking->id$below";
    }
}
