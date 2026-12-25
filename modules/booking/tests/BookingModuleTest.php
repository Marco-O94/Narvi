<?php

namespace Narvi\Booking\Tests;

use App\Models\Integration;
use App\Models\Page;
use App\Models\User;
use App\ModuleSwitch;
use App\RevisionConflict;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Narvi\Booking\Bookings;
use Narvi\Booking\Reservations\Booking;
use Narvi\Booking\Reservations\BookingStatus;
use Narvi\Booking\Reservations\Cancelling;
use Narvi\Booking\Reservations\Holds;
use Narvi\Booking\Reservations\Tidy;
use Narvi\Payments\Seller;
use Narvi\Payments\Tests\PretendProvider;

require_once __DIR__.'/BookingTestCase.php';

class BookingModuleTest extends BookingTestCase
{
    public function test_the_shop_the_bookings_and_the_payments_know_nothing_of_each_other(): void
    {
        foreach (['booking' => '/Narvi\\\\+Shop\b/', 'shop' => '/Narvi\\\\+Booking\b/', 'payments/src' => '/Narvi\\\\+(Shop|Booking)\b/'] as $module => $foreign) {
            foreach (File::allFiles(base_path("modules/$module")) as $file) {
                if (! str_contains($file->getRelativePathname(), 'BookingModuleTest')) {
                    $this->assertDoesNotMatchRegularExpression($foreign, $file->getContents(), "$module/{$file->getRelativePathname()}");
                }
            }
        }
    }

    public function test_only_one_class_writes_the_places(): void
    {
        foreach (File::allFiles(__DIR__.'/../src') as $file) {
            $name = $file->getRelativePathname();
            $code = $file->getContents();

            if ($name !== 'Reservations/Reservations.php') {
                $this->assertDoesNotMatchRegularExpression('/occupancies\(\)\s*->\s*(create|update|delete|save|insert|upsert|forceDelete|forceCreate|firstOrCreate|updateOrCreate|createMany)/', $code, $name);
                $this->assertSame($name === 'Availability/Availability.php' ? 2 : 0, substr_count($code, 'Occupancy::query') + substr_count($code, 'new Occupancy'), $name);
            }

            $this->assertSame($name === 'Reservations/Occupancy.php', str_contains($code, 'booking_occupancies'), $name);
        }

        // It reads, and that is all.
        $this->assertDoesNotMatchRegularExpression('/->(create|update|delete|save|insert|upsert)\(/', File::get(__DIR__.'/../src/Availability/Availability.php'));
    }

    public function test_the_migration_adds_its_tables_and_changes_nothing_that_is_there(): void
    {
        $migration = require __DIR__.'/../database/migrations/2026_12_25_100000_create_booking_tables.php';
        $migration->down();
        User::factory()->create();
        $order = DB::table('shop_orders')->insertGetId(['number' => 1001, 'status' => 'paid', 'is_test' => false, 'secret_hash' => str_repeat('a', 64), 'secret' => 'x', 'cart_print' => str_repeat('b', 64), 'language' => 'en', 'country' => 'IT', 'currency' => 'EUR', 'vat_mode' => 'home', 'items_total' => 100, 'discount_total' => 0, 'shipping_total' => 0, 'standard_shipping' => 0, 'total' => 100, 'vat_total' => 18, 'vat' => '[]', 'accepted_at' => now(), 'placed_at' => now()]);
        DB::table('shop_payments')->insert(['id' => '0197a000-0000-7000-8000-000000000001', 'order_id' => $order, 'provider' => 'stripe', 'is_test' => false, 'status' => 'open', 'amount' => 100, 'currency' => 'EUR', 'closes_at' => now()]);
        $before = $this->everything();
        $this->assertArrayNotHasKey('booking_bookings', $before);

        $migration->up();
        $after = $this->everything();
        $this->assertCount(13, array_filter(array_keys($after), fn (string $table): bool => str_starts_with($table, 'booking_')));
        $this->assertSame($before, array_filter($after, fn (string $table): bool => ! str_starts_with($table, 'booking_'), ARRAY_FILTER_USE_KEY));
        $this->assertSame(1000, DB::table('booking_counters')->where('name', 'bookings')->value('value'));
    }

    public function test_it_says_what_is_missing_before_visitors_can_book(): void
    {
        config(['app.env' => 'testing']);
        DB::table('settings')->where('key', 'booking')->delete();
        Integration::query()->delete();
        $this->assertSame(['seller', 'pages', 'timezone', 'offer', 'scheduler'], Bookings::missing());

        $tour = self::tour();
        $this->assertContains('payment', Bookings::missing());
        $tour->update(['payment' => 'arrival', 'withdrawal' => true]);
        Bookings::save(['timezone' => 'Europe/Rome', 'currency' => 'EUR', 'emails_to' => null, 'klarna' => false]);
        DB::table('booking_counters')->insert(['name' => 'mails', 'value' => now()->getTimestamp()]);
        $page = fn (string $path): int => Page::factory()->create(['path' => "/$path"])->id;
        $sells = ['seller' => ['name' => 'Rossi srl', 'address' => 'Via Po 1', 'email' => 'info@example.com'], 'country' => 'IT', 'terms_page' => $page('terms'), 'privacy_page' => $page('privacy')];
        Seller::change(RevisionConflict::seen(Seller::current()), $sells);
        $this->assertSame(['pages'], Bookings::missing());
        Seller::change(RevisionConflict::seen(Seller::current()), ['withdrawal_page' => $page('withdrawal')]);
        $this->assertSame([], Bookings::missing());

        // Before there are real keys, only an administrator tries it, and with the test keys.
        $tour->update(['payment' => 'full']);
        Integration::query()->create(['name' => 'shop/pretend', 'settings' => (object) ['environment' => 'test'], 'connected_at' => now()]);
        $as = function (?User $user): array {
            $request = Request::create('/');
            $request->setUserResolver(fn () => $user);

            return [Bookings::opensFor($request), array_keys(Bookings::providers($request))];
        };
        $this->assertSame([[false, []], [false, []], [true, ['pretend']]], [$as(null), $as(User::factory()->create()), $as(User::factory()->admin()->create())]);
        Integration::query()->update(['settings' => json_encode(['environment' => 'live'])]);
        $this->assertSame([true, ['pretend']], $as(null));
    }

    public function test_the_schedule_runs_each_task_by_itself(): void
    {
        $names = array_map(fn ($event): ?string => $event->description, app(Schedule::class)->events());

        foreach (['booking-payments', 'booking-holds', 'booking-complete', 'booking-tidy', 'booking-calendars'] as $name) {
            $this->assertContains($name, $names);
        }
    }

    public function test_it_is_not_turned_off_while_somebody_pays(): void
    {
        $booking = self::take(self::tour(), '2027-06-26 10:00');

        try {
            app(ModuleSwitch::class)->turn('booking', false);
            $this->fail('It was turned off.');
        } catch (ValidationException $refused) {
            $this->assertSame('Somebody is paying a booking now. Try again in an hour.', $refused->getMessage());
        }

        self::pay($booking);
        app(ModuleSwitch::class)->turn('booking', false);
        $this->assertSame([BookingStatus::Confirmed, 1], [$booking->refresh()->status, $booking->occupancies()->count()]);
    }

    public function test_what_nobody_paid_and_the_names_go_after_their_time_and_the_books_stay(): void
    {
        $tour = self::tour();
        $unpaid = self::take($tour, '2027-06-26 10:00');
        $this->travel(46)->minutes();
        Holds::run();
        $paid = self::pay(self::take($tour, '2027-06-26 10:00'));
        PretendProvider::reset();
        $cancelled = Cancelling::cancel(self::take(self::dinner(), '2027-06-19 20:00'), isByVisitor: true);
        $late = self::take($tour, '2027-07-03 10:00');
        Cancelling::cancel($late, isByVisitor: true);
        self::pay($late);

        $this->travel(29)->days();
        Tidy::run();
        $this->assertSame(4, Booking::query()->count());
        $this->travel(2)->days();
        Tidy::run();
        $this->assertSame([$paid->id, $cancelled->id, $late->id], Booking::query()->orderBy('id')->pluck('id')->all());
        $this->assertDatabaseMissing('booking_payments', ['booking_id' => $unpaid->id]);

        $this->travelTo('2037-06-25 10:00:00');
        $paid->update(['status' => BookingStatus::Completed]);
        Tidy::run();
        $this->assertNotNull($paid->refresh()->name);
        $this->travelTo('2037-06-27 10:00:00');
        $secret = $paid->secret;
        Tidy::run();
        $paid->refresh();
        $this->assertSame([null, null, null, 5000, 'B-1001'], [$paid->name, $paid->email, $paid->email_hash, $paid->paid_total, $paid->code()]);
        $this->assertNull(Booking::withSecret($secret));
    }

    public function test_who_booked_is_encrypted_and_secrets_stay_out_of_what_is_sent(): void
    {
        $booking = self::take(self::tour(), '2027-06-26 10:00', values: ['name' => 'Anna Rossi', 'email' => 'anna@example.com', 'phone' => '333', 'note' => 'By the window']);
        $stored = (string) json_encode(DB::table('booking_bookings')->first());

        foreach (['Rossi', 'anna@', 'window', $booking->secret] as $text) {
            $this->assertStringNotContainsString($text, $stored);
            $this->assertStringNotContainsString($text, (string) json_encode($booking->history));
        }

        $this->assertStringNotContainsString($booking->secret, (string) json_encode($booking));
        $this->assertTrue(Booking::withSecret($booking->secret)?->is($booking) === true);
        $this->assertSame("/booking/reservations/$booking->secret/return", $booking->path('/return'));
    }

    /**
     * The columns and a print of the rows of each table.
     *
     * @return array<string, array{list<array<string, mixed>>, mixed}>
     */
    private function everything(): array
    {
        $found = [];

        foreach (Schema::getTableListing(Schema::getCurrentSchemaName(), false) as $table) {
            $found[$table] = [Schema::getColumns($table), DB::selectOne("select count(*) as n, md5(string_agg(t::text, '|' order by t::text)) as print from \"$table\" t")];
            $found[$table][1] = (array) $found[$table][1];
        }

        ksort($found);

        return $found;
    }
}
