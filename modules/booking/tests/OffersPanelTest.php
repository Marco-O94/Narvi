<?php

namespace Narvi\Booking\Tests;

use App\Models\Media;
use App\Models\Page;
use App\Models\User;
use App\RevisionConflict;
use App\Site;
use Illuminate\Support\Facades\DB;
use Narvi\Booking\Availability\Availability;
use Narvi\Booking\Bookings;
use Narvi\Booking\Offers\BookingResource;
use Narvi\Booking\Offers\Offer;
use Narvi\Booking\Offers\ScheduleRow;
use Narvi\Booking\Panel\Trial;
use Narvi\Booking\Refused;
use Narvi\Booking\Reservations\Booking;
use Narvi\Booking\Reservations\BookingStatus;
use Narvi\Payments\Seller;

require_once __DIR__.'/PanelTestCase.php';

/**
 * What can be booked, as a person writes it in the panel.
 */
class OffersPanelTest extends PanelTestCase
{
    public function test_who_may_do_what(): void
    {
        $offer = self::dinner();
        $resource = $offer->resources->firstOrFail();
        $closing = ScheduleRow::query()->create(['kind' => 'closed', 'from_date' => '2027-12-25', 'until_date' => '2027-12-25']);
        $forEverybody = [
            ['get', '/offers'], ['get', '/offers/create'], ['post', '/offers'], ['get', "/offers/$offer->id"], ['put', "/offers/$offer->id"], ['delete', "/offers/$offer->id"], ['get', "/offers/$offer->id/terms"], ['get', "/offers/$offer->id/try"],
            ['get', '/resources'], ['get', '/resources/create'], ['post', '/resources'], ['get', "/resources/$resource->id"], ['put', "/resources/$resource->id"], ['delete', "/resources/$resource->id"],
            ['get', '/closings'], ['post', '/closings'], ['delete', "/closings/$closing->id"],
        ];
        $forAdministrators = [['put', "/offers/$offer->id/terms"], ['get', '/settings'], ['put', '/settings']];

        foreach ([...$forEverybody, ...$forAdministrators] as [$method, $path]) {
            $this->json($method, self::URL.$path)->assertUnauthorized();
        }

        $this->actingAs(User::factory()->create(['approved_at' => null]));

        foreach ([...$forEverybody, ...$forAdministrators] as [$method, $path]) {
            $this->assertContains($this->call($method, self::URL.$path)->getStatusCode(), [302, 403], $path);
        }

        $this->assertModelExists($offer);
        $this->assertModelExists($closing);
        $this->signIn(false);

        foreach ($forEverybody as [$method, $path]) {
            $this->assertContains($this->json($method, self::URL.$path)->getStatusCode(), [200, 302, 422], $path);
        }

        foreach ($forAdministrators as [$method, $path]) {
            $this->json($method, self::URL.$path)->assertForbidden();
        }
    }

    public function test_the_four_examples_are_written_in_the_panel_and_booked_with_their_numbers(): void
    {
        $this->signIn();

        // Rooms by the night.
        $rooms = [$this->resource(['name' => 'Room 1', 'max_people' => 2]), $this->resource(['name' => 'Room 2', 'max_people' => 2]), $this->resource(['name' => 'Room 3', 'max_people' => 3])];
        $this->post(self::URL.'/closings', ['from_date' => '2027-11-01', 'until_date' => '2028-02-28', 'note' => 'Winter'])->assertSessionHasNoErrors();
        $room = $this->offerOf(['texts' => ['en' => ['title' => 'Double room']], 'unit' => 'night', 'unit_minutes' => null, 'min_units' => 2, 'max_units' => 14, 'check_in' => '15:00', 'check_out' => '10:00', 'buffer_after' => 120, 'max_people' => 3, 'resources' => $rooms], [
            'payment' => 'deposit', 'deposit_percent' => 30, 'vat_rate' => 1000, 'cancellation' => [['hours' => 24, 'percent' => 50], ['hours' => 72, 'percent' => 100]],
            'prices' => [['from_date' => '2027-08-01', 'until_date' => '2027-08-31', 'amount' => 14000, 'per' => 'unit'], ['weekdays' => [5, 6], 'amount' => 12000, 'per' => 'unit'], ['amount' => 10000, 'per' => 'unit']],
        ]);
        $this->assertSame(['double-room', 'double-room', 'night'], [$room->slug, $room->code, $room->unit]);
        $tried = $this->tried($room, ['date' => '2027-06-24', 'people' => 2, 'units' => 3])['starts'][0];
        $this->assertSame(['Room 1', 34000, 10200, null], [$tried['resource'], $tried['price']['total'], $tried['price']['due'], $tried['says']]);
        // Which row gave it, as the person counts them.
        $this->assertSame([[3, ['2027-06-24']], [2, ['2027-06-25', '2027-06-26']]], array_map(fn (array $line): array => [$line['row'], $line['dates']], $tried['price']['lines']));
        $this->assertSame([[72, 100], [24, 50]], array_map(array_values(...), $room->cancellation));

        // Tables by time and party.
        $tables = array_map(fn (int $table): int => $this->resource(['name' => "Table $table", 'min_people' => $table < 5 ? 1 : 3, 'max_people' => $table < 5 ? 2 : 4]), range(1, 8));
        $dinner = $this->offerOf(['texts' => ['en' => ['title' => 'Dinner']], 'unit_minutes' => 120, 'max_people' => 4, 'buffer_after' => 15, 'lead_minutes' => 60, 'resources' => $tables, 'schedule' => [['kind' => 'hours', 'weekdays' => [2, 3, 4, 5, 6, 7], 'opens' => '19:00', 'closes' => '23:30', 'every_minutes' => 30]]], ['withdrawal' => false, 'prices' => [['amount' => 0, 'per' => 'booking']]]);
        $times = $this->tried($dinner, ['date' => '2027-06-19', 'people' => 2]);
        $this->assertSame(['19:00', '19:30', '20:00', '20:30', '21:00', '21:30'], array_column($times['starts'], 'time'));
        $this->assertSame(['Table 5', 'Table 1'], [$this->tried($dinner, ['date' => '2027-06-19', 'people' => 3])['starts'][2]['resource'], $times['starts'][2]['resource']]);
        $this->assertStringContainsString('Nothing begins on this day', (string) $this->tried($dinner, ['date' => '2027-06-21', 'people' => 2])['says']);

        // Sessions with places.
        $guide = $this->resource(['name' => 'Anna, guide', 'capacity' => 20, 'shares' => 'same']);
        $tour = $this->offerOf(['texts' => ['en' => ['title' => 'Walking tour']], 'unit_minutes' => 180, 'max_people' => 6, 'takes' => 'people', 'resources' => [$guide], 'schedule' => [
            ['kind' => 'start', 'weekdays' => [6], 'from_date' => '2027-04-01', 'until_date' => '2027-10-31', 'opens' => '10:00'], ['kind' => 'start', 'is_exception' => true, 'from_date' => '2027-08-14', 'until_date' => '2027-08-14', 'opens' => '08:00'],
        ]], ['payment' => 'full', 'withdrawal' => false, 'prices' => [['min_people' => 5, 'amount' => 2200, 'per' => 'person'], ['amount' => 2500, 'per' => 'person']]]);
        $price = fn (int $people, string $date = '2027-06-26'): array => array_map(fn (array $start): array => [$start['time'], $start['price']['total']], $this->tried($tour, ['date' => $date, 'people' => $people])['starts']);
        $this->assertSame([[['10:00', 10000]], [['10:00', 13200]], [['08:00', 10000]]], [$price(4), $price(6), $price(4, '2027-08-14')]);

        // Appointments with somebody.
        $rossi = $this->resource(['name' => 'Rossi', 'schedule' => [['kind' => 'hours', 'weekdays' => [1, 2, 3], 'opens' => '09:00', 'closes' => '13:00']]]);
        $bianchi = $this->resource(['name' => 'Bianchi', 'schedule' => [['kind' => 'hours', 'weekdays' => [4, 5], 'opens' => '14:00', 'closes' => '18:00']]]);
        $consultation = $this->offerOf(['texts' => ['en' => ['title' => 'Tax consultation']], 'unit_minutes' => 45, 'buffer_after' => 15, 'chooses_resource' => true, 'lead_minutes' => 1440, 'resources' => [$rossi, $bianchi], 'schedule' => [['kind' => 'hours', 'opens' => '09:00', 'closes' => '18:00', 'every_minutes' => 15]]], ['prices' => [['resource_id' => $rossi, 'amount' => 8000, 'per' => 'booking'], ['amount' => 7000, 'per' => 'booking']]]);
        $tried = array_find($this->tried($consultation, ['date' => '2027-05-10', 'people' => 1])['starts'], fn (array $start): bool => $start['time'] === '09:15');
        $this->assertSame(['Rossi', 8000, '10:00', '2027-05-10T07:15:00Z'], [$tried['resource'], $tried['price']['total'], $tried['ends'], $tried['key']]);
    }

    public function test_trying_a_date_says_what_availability_says(): void
    {
        $this->signIn(false);
        $dinner = self::dinner();

        foreach (range(1, 4) as $table) {
            self::take($dinner, '2027-06-19 20:00');
        }

        $tried = $this->tried($dinner, ['date' => '2027-06-19', 'people' => 2]);
        $starts = Availability::starts($dinner, self::rome('2027-06-19 00:00'), self::rome('2027-06-20 00:00'), 2, 1);
        $this->assertSame(array_map(fn ($start): array => [$start->key($dinner), $start->isFree()], $starts), array_map(fn (array $start): array => [$start['key'], $start['refusal'] === null], $tried['starts']));
        $full = $this->tried($dinner, ['date' => '2027-06-19', 'time' => '20:00', 'people' => 2]);
        $this->assertSame(['full', 'It is taken.', false], [$full['starts'][0]['refusal'], $full['starts'][0]['says'], $full['starts'][0]['beyond']]);
        // Those tables are busy until a quarter past ten, and none begins after half past nine.
        $this->assertSame(['2027-06-18', '2027-06-20'], array_values(array_unique(array_column($full['near'], 'date'))));

        // Outside of the hours a person may go on, but not where somebody sits.
        $this->assertSame([['closed', true]], array_map(fn (array $start): array => [$start['refusal'], $start['beyond']], $this->tried($dinner, ['date' => '2027-06-19', 'time' => '13:00', 'people' => 2])['starts']));
        $this->assertSame([['full', false]], array_map(fn (array $start): array => [$start['refusal'], $start['beyond']], $this->tried($dinner, ['date' => '2027-06-19', 'time' => '20:10', 'people' => 2])['starts']));

        foreach ([['2027-06-19', 5, 1, 'people'], ['2027-02-27', 2, 1, 'late'], ['2029-06-19', 2, 1, 'early']] as [$date, $people, $units, $reason]) {
            try {
                Availability::find($dinner, self::rome("$date 20:00"), $people, $units);
                $this->fail('It was offered.');
            } catch (Refused $refused) {
                $this->assertSame([$reason, $reason], [$refused->reason, $this->tried($dinner, ['date' => $date, 'time' => '20:00', 'people' => $people])['starts'][0]['refusal']]);
            }
        }

        // The clocks change: one time is skipped, and one comes twice.
        $this->assertStringContainsString('skip this time', (string) $this->tried($dinner, ['date' => '2027-03-28', 'time' => '02:30', 'people' => 2])['says']);
        $this->assertSame(['02:30 (UTC+2)', '02:30 (UTC+1)'], array_column($this->tried($dinner, ['date' => '2027-10-31', 'time' => '02:30', 'people' => 2])['starts'], 'time'));

        $dinner->prices()->delete();
        $this->assertSame('No row of the price list is for this.', $this->tried($dinner, ['date' => '2027-06-20', 'time' => '20:00', 'people' => 2])['starts'][0]['says']);
        $this->getJson(self::URL."/offers/$dinner->id/try?date=2027-02-30&people=0&units=1&resource=999")->assertInvalid(['date', 'people', 'resource']);
    }

    public function test_an_offer_that_does_not_fit_together_is_refused(): void
    {
        $this->signIn();
        $table = $this->resource(['name' => 'Table 1']);
        $store = fn (array $values) => $this->postJson(self::URL.'/offers', self::offerForm(['resources' => [$table], ...$values]));

        $store(['texts' => ['en' => ['title' => '']]])->assertInvalid('texts.en.title');
        $store(['unit_minutes' => null])->assertInvalid('unit_minutes');
        $store(['max_people' => 1, 'min_people' => 2, 'max_units' => 1, 'min_units' => 3])->assertInvalid(['max_people', 'max_units']);
        $store(['unit' => 'night'])->assertInvalid(['check_in', 'check_out']);
        $store(['unit' => 'night', 'check_in' => '10:00', 'check_out' => '15:00'])->assertInvalid('check_out');
        $store(['unit' => 'night', 'check_in' => '15:00', 'check_out' => '10:00', 'schedule' => [['kind' => 'start', 'opens' => '10:00']]])->assertInvalid('schedule.0.kind');
        $store(['schedule' => [['kind' => 'hours', 'opens' => '10:00'], ['kind' => 'start'], ['kind' => 'closed'], ['kind' => 'hours', 'opens' => '9', 'closes' => '25:00', 'weekdays' => [0, 8]]]])->assertInvalid(['schedule.2.kind', 'schedule.3.opens', 'schedule.3.closes', 'schedule.3.weekdays.0']);
        $store(['schedule' => [['kind' => 'hours', 'opens' => '10:00'], ['kind' => 'start']]])->assertInvalid(['schedule.0.closes', 'schedule.1.opens']);
        $store(['resources' => [999]])->assertInvalid('resources.0');
        // It has no price yet.
        $store(['status' => 'published'])->assertInvalid('prices');
        $this->assertSame(0, Offer::query()->count());

        // One list of times cannot show two clocks.
        $lisbon = $this->resource(['name' => 'Table in Lisbon', 'timezone' => 'Europe/Lisbon']);
        $store(['resources' => [$table, $lisbon]])->assertInvalid('resources');
        $store([])->assertRedirect();
        $this->putJson(self::URL."/resources/$table", [...self::resourceForm(), 'timezone' => 'Europe/Lisbon', 'revision' => 1])->assertRedirect();
        $offer = Offer::query()->sole();
        $this->putJson(self::URL."/offers/$offer->id", ['resources' => [$table, $lisbon], 'revision' => 1])->assertRedirect();
        $this->putJson(self::URL."/resources/$table", [...self::resourceForm(), 'timezone' => null, 'revision' => 2])->assertInvalid('timezone');
        $this->assertSame('Europe/Lisbon', BookingResource::query()->findOrFail($table)->timezone);

        $terms = fn (array $values) => $this->putJson(self::URL."/offers/$offer->id/terms", [...self::termsForm(), 'revision' => $offer->refresh()->revision, ...$values]);
        $terms(['payment' => 'deposit'])->assertInvalid('deposit_percent');
        $terms(['payment' => 'deposit', 'deposit_percent' => 30, 'deposit_amount' => 1000])->assertInvalid('deposit_percent');
        $terms(['payment' => 'deposit', 'deposit_amount' => 49])->assertInvalid('deposit_amount');
        $terms(['cancellation' => [['hours' => 72, 'percent' => 50], ['hours' => 24, 'percent' => 100]]])->assertInvalid('cancellation');
        $terms(['prices' => [['amount' => -1, 'per' => 'day', 'until_date' => '2027-01-01', 'from_date' => '2027-01-02', 'resource_id' => null]]])->assertInvalid(['prices.0.amount', 'prices.0.per', 'prices.0.until_date']);
        $terms(['prices' => [['amount' => 1, 'per' => 'unit', 'resource_id' => 999]]])->assertInvalid('prices.0.resource_id');
        $terms(['prices' => [['amount' => 1.5, 'per' => 'unit']], 'vat_rate' => 'much'])->assertInvalid(['prices.0.amount', 'vat_rate']);
        $terms(['prices' => [['amount' => 1000, 'per' => 'unit', 'until_date' => '2027-12-31']]])->assertRedirect();
        $this->assertSame([1000, '2027-12-31'], [$offer->prices()->sole()->amount, $offer->prices()->sole()->until_date]);
    }

    public function test_a_public_offer_keeps_a_price_and_its_old_address(): void
    {
        $this->signIn();
        $offer = $this->offerOf(['resources' => [$this->resource()]], ['prices' => [['amount' => 1000, 'per' => 'booking']]]);
        $this->assertTrue($offer->isPublic());
        $url = self::URL."/offers/$offer->id";
        $this->putJson("$url/terms", [...self::termsForm(), 'prices' => [], 'revision' => $offer->revision])->assertInvalid('prices');
        $this->putJson($url, ['resources' => [], 'revision' => $offer->revision])->assertInvalid('resources');

        $this->putJson($url, ['slug' => 'supper', 'revision' => $offer->revision])->assertRedirect();
        $this->assertSame(['supper', ['dinner'], 'dinner', 1], [$offer->refresh()->slug, $offer->former_slugs, $offer->code, $offer->resources()->count()]);
        // The old address leads there, and the code never changes, so nobody else gets either.
        $this->postJson(self::URL.'/offers', self::offerForm(['slug' => 'dinner']))->assertInvalid('slug');
        $this->putJson($url, ['slug' => 'dinner', 'revision' => $offer->revision])->assertRedirect();
        $this->assertSame(['supper'], $offer->refresh()->former_slugs);

        $this->deleteJson($url, ['revision' => $offer->revision])->assertRedirect();
        $this->assertSoftDeleted($offer);
        $this->postJson(self::URL.'/offers', self::offerForm(['slug' => 'dinner']))->assertInvalid('slug');
        $this->get($url)->assertNotFound();
    }

    public function test_a_form_opened_before_somebody_else_saved_changes_nothing(): void
    {
        $this->signIn();
        $dinner = self::dinner();
        $table = $dinner->resources->firstOrFail();
        $this->putJson(self::URL."/offers/$dinner->id", ['max_people' => 3, 'revision' => 1])->assertRedirect();
        $this->putJson(self::URL."/offers/$dinner->id", ['max_people' => 2, 'revision' => 1])->assertInvalid('revision');
        $this->putJson(self::URL."/offers/$dinner->id/terms", [...self::termsForm(), 'revision' => 1])->assertInvalid('revision');
        $this->deleteJson(self::URL."/offers/$dinner->id", ['revision' => 1])->assertInvalid('revision');
        $this->assertSame([3, 1], [$dinner->refresh()->max_people, $dinner->prices()->count()]);

        $this->putJson(self::URL."/resources/$table->id", [...self::resourceForm(['name' => 'By the window']), 'revision' => 1])->assertRedirect();
        $this->putJson(self::URL."/resources/$table->id", [...self::resourceForm(), 'revision' => 1])->assertInvalid('revision');
        $this->assertSame('By the window', $table->refresh()->name);
    }

    public function test_how_an_offer_is_booked_stays_once_somebody_booked_it(): void
    {
        $this->signIn(false);
        $dinner = self::dinner();
        self::take($dinner, '2027-06-19 20:00');
        $this->putJson(self::URL."/offers/$dinner->id", ['takes' => 'all', 'revision' => 1])->assertInvalid('unit');
        $this->putJson(self::URL."/offers/$dinner->id", ['unit' => 'night', 'check_in' => '15:00', 'check_out' => '10:00', 'revision' => 1])->assertInvalid('unit');
        $this->putJson(self::URL."/offers/$dinner->id", ['takes' => 'one', 'lead_minutes' => 30, 'revision' => 1])->assertRedirect();
    }

    public function test_another_capacity_never_opens_a_private_party_and_shows_what_does_not_fit(): void
    {
        $this->signIn(false);
        $party = self::offer('party', ['unit_minutes' => 240, 'max_people' => 40, 'takes' => 'all'], [['name' => 'Dining room', 'capacity' => 40]], [['amount' => 0, 'per' => 'booking']]);
        $room = $party->resources->sole();
        $covers = self::offer('covers', ['unit_minutes' => 240, 'max_people' => 40, 'takes' => 'people'], [], [['amount' => 0, 'per' => 'booking']]);
        $covers->resources()->attach($room->id);
        self::take($party, '2027-06-19 20:00', 10);
        $lunch = self::take($covers->refresh(), '2027-06-20 12:00', 30);
        $resize = fn (int $capacity) => $this->putJson(self::URL."/resources/$room->id", [...self::resourceForm(['name' => 'Dining room', 'capacity' => $capacity]), 'revision' => $room->refresh()->revision])->assertRedirect();

        $resize(60);
        $this->assertRefused('full', fn () => self::take($covers, '2027-06-19 20:00', 1));
        $this->assertSame([], $this->screen("/resources/$room->id")['over']);

        $resize(20);
        $this->assertSame([$lunch->id], array_column($this->screen("/resources/$room->id")['over'], 'id'));
        $this->assertSame(BookingStatus::Confirmed, $lunch->refresh()->status);
        $this->deleteJson(self::URL."/resources/$room->id")->assertInvalid('resource');

        $unused = $this->resource(['name' => 'By mistake']);
        $this->deleteJson(self::URL."/resources/$unused")->assertRedirect();
        $this->assertDatabaseMissing('booking_resources', ['id' => $unused]);
    }

    public function test_a_closing_day_closes_and_cancels_nothing(): void
    {
        $this->signIn(false);
        $dinner = self::dinner();
        $booking = self::take($dinner, '2027-06-19 20:00');
        [$table, $other] = [$dinner->resources[0]->id, $dinner->resources[1]->id];
        $close = fn (array $values) => $this->post(self::URL.'/closings', ['from_date' => '2027-06-19', 'until_date' => '2027-06-20', ...$values]);
        $close(['until_date' => '2027-06-18'])->assertSessionHasErrors('until_date');
        $close(['opens' => '12:00'])->assertSessionHasErrors('closes');
        $close(['offer_id' => $dinner->id, 'resource_id' => $table])->assertSessionHasErrors('offer_id');

        $close(['resource_id' => $other])->assertSessionHasNoErrors()->assertInertiaFlash('toast.type', 'success');
        $close(['resource_id' => $table])->assertInertiaFlash('toast.message', 'Closed. One booking is on these days, and stays as it is.');
        $close(['note' => 'Works'])->assertInertiaFlash('toast.type', 'warning');
        $this->assertSame([], $this->tried($dinner, ['date' => '2027-06-19', 'people' => 2])['starts']);
        $this->assertSame(BookingStatus::Confirmed, $booking->refresh()->status);

        $rows = $this->screen('/closings')['closings']['data'];
        $this->assertSame([['resource', 'Table 2', 0], ['resource', 'Table 1', 1], ['site', null, 1]], array_map(fn (array $row): array => [$row['of'], $row['owner'], $row['bookings']], $rows));
        $this->assertSame([$booking->id], array_column($this->get($rows[1]['url'])->viewData('page')['props']['bookings']['data'], 'id'));
        $this->delete(self::URL."/closings/{$rows[2]['id']}")->assertSessionHasNoErrors();
        $this->assertNotSame([], $this->tried($dinner, ['date' => '2027-06-19', 'people' => 2])['starts']);
        // The regular hours are no closing day.
        $this->delete(self::URL.'/closings/'.ScheduleRow::query()->where('kind', 'hours')->value('id'))->assertNotFound();

        $this->travelTo('2027-07-01');
        $this->assertSame(['next' => 0, 'past' => 2], $this->screen('/closings?state=past')['counts']);
    }

    public function test_the_settings_say_what_is_missing_and_keep_what_others_wrote(): void
    {
        $this->signIn();
        DB::table('settings')->where('key', 'booking')->delete();
        $screen = $this->screen('/settings');
        $this->assertSame([['seller', 'pages', 'timezone', 'offer', 'scheduler'], 'not_connected', false], [$screen['missing'], $screen['noKlarna'], $screen['hasPrices']]);
        Page::factory()->create(['path' => '/terms']);
        $form = [
            'seen' => $screen['seen'], 'timezone' => 'Europe/Rome', 'currency' => 'CHF', 'emails_to' => 'desk@example.com', 'klarna' => false, 'country' => 'IT', 'vat_note' => null, 'terms_page' => '/terms', 'privacy_page' => null,
            'withdrawal_page' => null, 'keep_years' => 5, 'seller' => ['name' => 'Rossi srl', 'address' => 'Via Po 1', 'email' => 'info@example.com', 'phone' => null, 'tax_number' => null, 'register' => null],
        ];
        $this->putJson(self::URL.'/settings', [...$form, 'timezone' => 'Rome', 'currency' => 'JPY', 'country' => 'XX', 'terms_page' => '/none', 'keep_years' => 0])->assertInvalid(['timezone', 'currency', 'country', 'terms_page', 'keep_years']);
        $this->putJson(self::URL.'/settings', [...$form, 'klarna' => true])->assertInvalid('klarna');

        // What only another module knows of who sells stays.
        DB::table('settings')->updateOrInsert(['key' => Seller::SETTING], ['value' => json_encode(['vat_mode' => 'home'])]);
        $this->putJson(self::URL.'/settings', $form)->assertRedirect();
        $this->assertSame([['timezone' => 'Europe/Rome', 'currency' => 'CHF', 'emails_to' => 'desk@example.com', 'klarna' => false], 'home', 'Rossi srl', 5], [Bookings::settings(), Seller::stored()['vat_mode'], Seller::current()['seller']['name'], Seller::current()['keep_years']]);
        $this->assertSame(['pages', 'offer', 'scheduler'], $this->screen('/settings')['missing']);

        // Opened before that, by somebody else.
        $this->putJson(self::URL.'/settings', $form)->assertInvalid('revision');
        $seen = $this->screen('/settings')['seen'];
        Seller::change(RevisionConflict::seen(Seller::current()), ['keep_years' => 7]);
        $this->putJson(self::URL.'/settings', [...$form, 'seen' => $seen, 'timezone' => 'Europe/Lisbon'])->assertInvalid('revision');
        $this->assertSame('Europe/Rome', Bookings::settings()['timezone']);

        // With a price the currency stays, and a place of its own keeps its clock.
        $dinner = self::dinner();
        $dinner->resources->firstOrFail()->update(['timezone' => 'Europe/Rome']);
        $form['seen'] = $this->screen('/settings')['seen'];
        $this->putJson(self::URL.'/settings', [...$form, 'currency' => 'EUR'])->assertInvalid('currency');
        $this->putJson(self::URL.'/settings', [...$form, 'timezone' => 'Europe/Lisbon'])->assertInvalid('timezone');
    }

    public function test_a_picture_of_an_offer_stays_in_the_library(): void
    {
        $media = Media::query()->create(['path' => 'media/tour.jpg', 'name' => 'tour.jpg', 'mime_type' => 'image/jpeg', 'size' => 1, 'width' => 800, 'height' => 800]);
        $tour = self::tour(['pictures' => [['src' => $media->src(), 'alt' => '']]]);
        $this->signIn(false);
        $this->delete("/admin/media/$media->id")->assertSessionHasErrors(['usages/0' => 'The offer "Walking-tour" uses this image.'])->assertInertiaFlash('usedAt', ['usages/0' => "/admin/booking/offers/$tour->id"]);
        $this->assertModelExists($media);
    }

    public function test_the_texts_are_in_the_languages_of_the_site(): void
    {
        Site::current()->save(['languages' => ['it' => []]]);
        $this->signIn(false);
        $this->postJson(self::URL.'/offers', self::offerForm(['texts' => ['en' => ['title' => 'Dinner'], 'it' => ['title' => 'Cena', 'summary' => ' '], 'fr' => ['title' => 'Dîner']]]))->assertInvalid('texts');
        $this->postJson(self::URL.'/offers', self::offerForm(['texts' => ['en' => ['title' => 'Dinner'], 'it' => ['title' => 'Cena', 'summary' => null]]]))->assertRedirect();
        $offer = Offer::query()->sole();
        $this->assertSame(['Cena', 'dinner'], [$offer->text('title', 'it'), $offer->slug]);
        // An agent sends one language, and the other stays.
        $offer->write(['texts' => ['en' => ['title' => 'Supper']]], 1);
        $this->assertSame(['Supper', 'Cena'], [$offer->text('title', 'en'), $offer->text('title', 'it')]);
        $offer->write(['texts' => ['it' => null]], 2);
        $this->assertSame('Supper', $offer->text('title', 'it'));
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function resource(array $values = []): int
    {
        $this->postJson(self::URL.'/resources', self::resourceForm($values))->assertRedirect();

        return (int) BookingResource::query()->max('id');
    }

    /**
     * An offer that is made, gets its prices, and is then published.
     *
     * @param  array<string, mixed>  $values
     * @param  array<string, mixed>  $terms
     */
    private function offerOf(array $values, array $terms): Offer
    {
        $this->postJson(self::URL.'/offers', self::offerForm($values))->assertRedirect();
        $offer = Offer::query()->latest('id')->firstOrFail();
        $this->putJson(self::URL."/offers/$offer->id/terms", [...self::termsForm(), ...$terms, 'revision' => 1])->assertRedirect();
        $this->putJson(self::URL."/offers/$offer->id", ['status' => 'published', 'revision' => 2])->assertRedirect();

        return $offer->refresh();
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function tried(Offer $offer, array $query): array
    {
        return $this->getJson(self::URL."/offers/$offer->id/try?".http_build_query(['units' => 1, ...$query]))->assertOk()->json();
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private static function resourceForm(array $values = []): array
    {
        return ['name' => 'Table 1', 'capacity' => 1, 'shares' => 'any', 'min_people' => 1, 'max_people' => null, 'timezone' => null, 'is_active' => true, 'schedule' => [], ...$values];
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private static function offerForm(array $values = []): array
    {
        return [
            'slug' => null, 'texts' => ['en' => ['title' => 'Dinner']], 'pictures' => [], 'unit' => 'slot', 'unit_minutes' => 60, 'min_units' => 1, 'max_units' => 1, 'check_in' => null, 'check_out' => null, 'buffer_before' => 0, 'buffer_after' => 0,
            'min_people' => 1, 'max_people' => 1, 'takes' => 'one', 'chooses_resource' => false, 'lead_minutes' => 0, 'horizon_days' => 365, 'resources' => [], 'schedule' => [], 'status' => 'draft', ...$values,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function termsForm(): array
    {
        return ['payment' => 'arrival', 'deposit_percent' => null, 'deposit_amount' => null, 'vat_rate' => null, 'withdrawal' => true, 'cancellation' => [], 'prices' => []];
    }

    public function test_the_time_zone_stays_once_somebody_booked_by_it(): void
    {
        $this->signIn();
        DB::table('settings')->where('key', 'booking')->delete();
        $dinner = self::dinner();
        $this->postJson(self::URL.'/bookings', self::form($dinner, '2027-06-01 20:00'))->assertInvalid(['when' => 'time zone']);
        Bookings::save(['timezone' => 'Europe/Rome', 'currency' => 'EUR', 'emails_to' => null, 'klarna' => false]);
        $this->postJson(self::URL.'/bookings', self::form($dinner, '2027-06-01 20:00'))->assertRedirect();

        $table = Booking::query()->sole()->occupancies->sole()->resource_id;
        $change = fn () => $this->putJson(self::URL.'/settings', [
            'seen' => $this->screen('/settings')['seen'], 'timezone' => 'Europe/Lisbon', 'currency' => 'EUR', 'emails_to' => null, 'klarna' => false, 'country' => null, 'vat_note' => null, 'terms_page' => null, 'privacy_page' => null,
            'withdrawal_page' => null, 'keep_years' => 5, 'seller' => ['name' => null, 'address' => null, 'email' => null, 'phone' => null, 'tax_number' => null, 'register' => null],
        ]);
        $change()->assertInvalid(['timezone' => 'Somebody booked']);
        $dinner->resources()->detach(BookingResource::query()->whereKeyNot($table)->pluck('id')->all());
        $this->putJson(self::URL."/resources/$table", [...self::resourceForm(), 'timezone' => 'Europe/Lisbon', 'revision' => 1])->assertInvalid(['timezone' => 'Somebody booked']);

        // Its day still counts by its own clock when that is of no place any more.
        $this->travelTo('2027-06-01 23:30:00');
        $change()->assertRedirect();
        $this->assertSame([], $this->screen('/bookings?state=today')['bookings']['data']);
        $this->travelTo('2027-06-01 12:00:00');
        $this->assertCount(1, $this->screen('/bookings?state=today')['bookings']['data']);
    }

    public function test_a_refusal_says_the_length_and_the_people_that_an_offer_takes(): void
    {
        $says = fn (Refused $refused, array $values): string => Trial::says($refused, new Offer($values));

        $this->assertSame('Its length is 2 nights.', $says(new Refused('units'), ['unit' => 'night', 'min_units' => 2, 'max_units' => 2]));
        $this->assertSame('Its length is 2 to 5 nights.', $says(new Refused('units'), ['unit' => 'night', 'min_units' => 2, 'max_units' => 5]));
        $this->assertSame('Its length is 1 times 90 minutes.', $says(new Refused('units'), ['unit' => 'slot', 'unit_minutes' => 90, 'min_units' => 1, 'max_units' => 1]));
        $this->assertSame('Its length is 1 to 3 times 90 minutes.', $says(new Refused('units'), ['unit' => 'slot', 'unit_minutes' => 90, 'min_units' => 1, 'max_units' => 3]));
        $this->assertSame('It is for 4 people, and nothing that serves it has room for this party.', $says(new Refused('people'), ['min_people' => 4, 'max_people' => 4]));
        $this->assertSame('It is for 1 to 4 people, and nothing that serves it has room for this party.', $says(new Refused('people'), ['min_people' => 1, 'max_people' => 4]));
    }
}
