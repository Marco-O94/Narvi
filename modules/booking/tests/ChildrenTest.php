<?php

namespace Narvi\Booking\Tests;

use App\Mcp\Servers\NarviServer;
use App\Models\User;
use App\Site;
use Narvi\Booking\Availability\Availability;
use Narvi\Booking\Availability\Quote;
use Narvi\Booking\Blocks;
use Narvi\Booking\Offers\BookingResource;
use Narvi\Booking\Offers\Offer;
use Narvi\Booking\Offers\Party;
use Narvi\Booking\Reservations\Booking;
use Narvi\Booking\Reservations\Occupancy;
use Narvi\Booking\Tools\CheckAvailability;
use Narvi\Booking\Tools\GetBooking;
use Narvi\Booking\Tools\GetOffer;
use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__.'/SiteTestCase.php';

/**
 * Children who are counted apart from the adults, with prices of their own.
 */
class ChildrenTest extends SiteTestCase
{
    /**
     * @return array<string, mixed> of children at half price who take a place, others for 7 euros, and the smallest who are free and take none
     */
    private static function bands(): array
    {
        $band = fn (int $id, string $name, bool $counts, string $price, ?int $amount, ?int $percent): array => ['id' => $id, 'names' => ['en' => $name], 'counts' => $counts, 'price' => $price, 'amount' => $amount, 'percent' => $percent];

        return ['bands' => [$band(1, 'Children 3 to 12', true, 'percent', null, 50), $band(2, 'Students', true, 'fixed', 700, null), $band(3, 'Under 3', false, 'free', null, null)]];
    }

    /**
     * @param  array<int, int>  $children
     */
    private static function quote(Offer $offer, string $when, int $adults, int $units, array $children): Quote
    {
        $party = Party::of($offer, $adults, $children);

        return Availability::choose($offer, Availability::find($offer, $offer->isByNight() ? $when : self::rome($when), $party->people, $units), $party)[1];
    }

    /**
     * @return array<string, array{list<array<string, mixed>>, int, array<int, int>, int}>
     */
    public static function prices(): array
    {
        $each = ['amount' => 2500, 'per' => 'person'];

        return [
            'only adults' => [[$each], 2, [], 5000],
            'half of the price of an adult' => [[$each], 2, [1 => 2], 7500],
            'half of an odd cent, rounded for each child' => [[['amount' => 2501, 'per' => 'person']], 1, [1 => 2], 2501 + 2 * 1251],
            'a price of their own' => [[$each], 1, [2 => 3], 4600],
            'free' => [[$each], 2, [3 => 2], 5000],
            'all together' => [[$each], 2, [1 => 1, 2 => 1, 3 => 1], 6950],
            // The row for five people or more counts those who take a place.
            'who takes a place counts for the rows' => [[['min_people' => 5, 'amount' => 2000, 'per' => 'person'], $each], 3, [1 => 2, 3 => 1], 8000],
            'who takes none does not' => [[['min_people' => 5, 'amount' => 2000, 'per' => 'person'], $each], 4, [3 => 2], 10000],
            // There is no price of an adult of which they could pay half.
            'a price for all who come' => [[['amount' => 9000, 'per' => 'booking']], 2, [1 => 2], 9000],
            'and a price of their own beside it' => [[['amount' => 9000, 'per' => 'booking']], 2, [2 => 2], 10400],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<int, int>  $children
     */
    #[DataProvider('prices')]
    public function test_the_server_computes_what_children_pay(array $rows, int $adults, array $children, int $total): void
    {
        $tour = self::tour(self::bands());
        $tour->prices()->delete();
        $tour->prices()->createMany($rows);
        $this->assertSame($total, self::quote($tour->refresh(), '2027-06-26 10:00', $adults, 1, $children)->total);
    }

    public function test_a_part_of_the_price_of_an_adult_is_said_only_where_there_is_one(): void
    {
        $rooms = self::rooms(self::bands());
        $each = ['amount' => 2500, 'per' => 'person_unit'];
        $all = ['amount' => 9000, 'per' => 'unit'];
        $half = 'Children 3 to 12: 50% of the price of an adult';

        foreach ([[[$all], 'Children 3 to 12: free'], [[$each], $half], [[$each, $all], "$half when the price is for each person, and else free"]] as [$rows, $says]) {
            $rooms->prices()->delete();
            $rooms->prices()->createMany($rows);
            $this->assertSame($says, $this->props('/book/double-room')['offer']['children'][0]);
        }

        $rooms->update(['min_people' => 2, 'max_people' => 2]);
        $this->assertSame('This is for exactly 2 people. Count only who takes a place, and change how many come.', $this->props('/book/double-room?people=1')['problem']);
        $rooms->update(['min_people' => 1]);
        $this->assertSame('This is for 1 to 2 people who take a place. Change how many come.', $this->props('/book/double-room?people=2&children[1]=2')['problem']);
    }

    public function test_nights_count_for_children_as_the_row_does(): void
    {
        $rooms = self::rooms(['max_people' => 3, ...self::bands()]);
        $rooms->prices()->delete();
        $rooms->prices()->createMany([['position' => 0, 'weekdays' => [5, 6], 'amount' => 6000, 'per' => 'person_unit'], ['position' => 1, 'amount' => 5000, 'per' => 'person_unit']]);
        // Thursday at 50 euros, Friday at 60, and a child pays half of each.
        $quote = self::quote($rooms->refresh(), '2027-06-24', 2, 2, [1 => 1]);
        $this->assertSame([[5000, 2, 10000], [2500, 1, 2500], [6000, 2, 12000], [3000, 1, 3000]], array_map(fn (array $line): array => [$line['amount'], $line['people'], $line['total']], $quote->lines));
        // The deposit goes on from the total.
        $this->assertSame([27500, 8250], [$quote->total, $quote->due]);
        $rooms->prices()->update(['per' => 'person']);
        $this->assertSame(12500, self::quote($rooms->refresh(), '2027-06-23', 2, 2, [1 => 1])->total);
    }

    public function test_who_takes_a_place_fills_the_tour_and_who_takes_none_does_not(): void
    {
        $tour = self::tour(self::bands());
        $tour->resources()->update(['capacity' => 5]);
        $form = $this->form(self::checkout($tour, '2027-06-26 10:00', 2, 1, ['children' => [1 => 1, 3 => 2]]), ['children' => [1 => '1', 3 => '2']]);
        $this->send($form)->assertSessionHasNoErrors();
        $booking = Booking::query()->sole();
        $this->assertSame([3, 6250, 3, 2], [$booking->people, $booking->total, (int) Occupancy::query()->sum('units'), $booking->party()->adults]);
        $this->assertSame('2 adults, 1 × Children 3 to 12, 2 × Under 3', $this->props($booking->path())['booking']['people']);
        // The same form again is the same booking, and one with another child is none.
        $this->send($form);
        $this->assertSame(1, Booking::query()->count());

        $this->someoneElse();
        $free = fn (int $adults, array $children): array => $this->props("/book/walking-tour?people=$adults&date=2027-06-26&".http_build_query(['children' => $children]))['free']['chosen']['starts'];
        $this->assertCount(1, $free(1, [1 => 1, 3 => 4]));
        $this->assertCount(0, $free(1, [1 => 2]));
        $this->assertStringContainsString('children%5B1%5D=1', $free(1, [1 => 1])[0]['href']);

        // The names stay as they were booked.
        $tour->update(['bands' => []]);
        $this->assertSame('2 adults, 1 × Children 3 to 12, 2 × Under 3', $booking->refresh()->party()->text('en'));
        $confirmed = self::pay($booking);
        [$mail] = $this->sent();
        $this->assertStringContainsString('2 adults, 1 × Children 3 to 12, 2 × Under 3', (string) $mail->getTextBody());
        $this->assertStringContainsString('1 × Children 3 to 12 × €12.50: €12.50', (string) $mail->getTextBody());
        $this->assertSame(6250, $confirmed->paid_total);
    }

    public function test_the_page_asks_for_each_kind_and_refuses_a_party_that_does_not_fit(): void
    {
        $tour = self::tour(['min_people' => 2, ...self::bands()]);
        $page = $this->props('/book/walking-tour?people=1&children[1]=1&children[9]=4&children[2]=x');
        $this->assertSame([['id' => 1, 'name' => 'Children 3 to 12', 'count' => 1], ['id' => 2, 'name' => 'Students', 'count' => 0], ['id' => 3, 'name' => 'Under 3', 'count' => 0]], $page['bands']);
        $this->assertSame([1, null, ['Children 3 to 12: 50% of the price of an adult', 'Students: €7.00 each', 'Under 3: free']], [$page['question']['people'], $page['problem'], $page['offer']['children']]);
        $this->assertStringContainsString('This is for 2 to 6 people', $this->props('/book/walking-tour?people=1&children[3]=1')['problem']);
        $this->assertStringContainsString('This is for 2 to 6 people', $this->props('/book/walking-tour?people=5&children[1]=2')['problem']);
        $this->assertSame($page['offer']['children'], Blocks::offer((object) ['offer' => 'walking-tour', 'layout' => 'whole'], 'en')['children'] ?? null);

        // Without an adult, with a kind that is not there, and with more than fit.
        foreach ([[0, [1 => 2]], [2, [9 => 1]], [2, [1 => 5]], [2, [3 => 7]], [2, [3 => 'x']]] as [$adults, $children]) {
            $this->get(self::checkout($tour, '2027-06-26 10:00', $adults, 1, ['children' => $children]));
            $this->get(self::CHECKOUT)->assertSessionHasErrors('form');
        }

        $this->assertRefused('people', fn () => Party::of($tour, 2, [1 => -1]));
    }

    public function test_a_price_that_changed_meanwhile_is_shown_again(): void
    {
        $tour = self::tour(self::bands());
        $form = $this->form(self::checkout($tour, '2027-06-26 10:00', 2, 1, ['children' => [1 => 1]]), ['children' => [1 => '1']]);
        $tour->update(['bands' => array_map(fn (array $band): array => $band['id'] === 1 ? [...$band, 'percent' => 60] : $band, $tour->bands)]);
        $this->send($form)->assertSessionHasErrors('form');
        // Nor is another number of children believed.
        $this->send([...$this->form(self::checkout($tour, '2027-06-26 10:00', 2, 1, ['children' => [1 => 1]])), 'children' => [3 => '1']])->assertSessionHasErrors('form');
        $this->assertSame(0, Booking::query()->count());
    }

    public function test_a_person_books_with_children_and_the_files_and_the_tools_say_them(): void
    {
        $tour = self::tour(self::bands());
        $this->actingAs(User::factory()->admin()->create());
        $tried = $this->getJson("/admin/booking/offers/$tour->id/try?date=2027-06-26&people=2&units=1&children[1]=1")->assertOk()->json('starts.0.price');
        $this->assertSame([6250, 'Children 3 to 12', 1], [$tried['total'], $tried['lines'][1]['band'], $tried['lines'][1]['people']]);
        $form = ['form_key' => str_repeat('a', 40), 'offer' => $tour->id, 'when' => self::rome('2027-06-26 10:00')->format('Y-m-d\TH:i:s\Z'), 'people' => 2, 'units' => 1, 'beyond' => false, 'name' => 'Anna', 'language' => 'en'];
        $this->postJson('/admin/booking/bookings', [...$form, 'children' => [9 => 1]])->assertUnprocessable();
        $this->postJson('/admin/booking/bookings', [...$form, 'children' => [1 => 1, 3 => 1]])->assertRedirect();
        $booking = Booking::query()->sole();
        $party = '2 adults, 1 × Children 3 to 12, 1 × Under 3';
        $this->assertSame([3, 6250], [$booking->people, $booking->total]);
        $this->get("/admin/booking/bookings/$booking->id")->assertInertia(fn ($page) => $page->where('booking.party', $party)->where('booking.lines.1.band', 'Children 3 to 12'));
        $this->assertStringContainsString($party, $this->get('/admin/booking/bookings/list')->streamedContent());

        NarviServer::tool(GetBooking::class, ['id' => $booking->id])->assertSee('2 adults, 1');
        NarviServer::tool(GetOffer::class, ['id' => $tour->id])->assertSee(['"bands":[{"id":1', '"by_request":false']);
        $ask = fn (array $children) => NarviServer::tool(CheckAvailability::class, ['offer' => $tour->id, 'date' => '2027-06-26', 'people' => 2, 'children' => $children]);
        $ask([['band' => 1, 'count' => 1]])->assertHasNoErrors()->assertSee('"total":6250');
        $ask([['band' => 9, 'count' => 1]])->assertHasErrors(['no such band']);
    }

    public function test_an_administrator_names_them_and_each_keeps_its_number(): void
    {
        Site::current()->save(['languages' => ['it' => ['name' => 'Rossi']]]);
        $tour = self::tour(self::bands());
        $this->actingAs(User::factory()->admin()->create());
        $save = function (array $bands) use ($tour) {
            return $this->put("/admin/booking/offers/$tour->id/terms", ['revision' => $tour->refresh()->revision, 'payment' => 'full', 'withdrawal' => false, 'cancellation' => [], 'prices' => [['amount' => 2500, 'per' => 'person']], 'bands' => $bands]);
        };
        $band = ['id' => null, 'names' => ['en' => 'Boys', 'it' => 'Ragazzi'], 'counts' => true, 'price' => 'percent', 'amount' => null, 'percent' => 70];

        foreach ([[['names' => ['it' => 'Ragazzi']] + $band], [['percent' => null] + $band], [['price' => 'fixed'] + $band], [['percent' => 101] + $band], [$band, $band], [['price' => 'double'] + $band]] as $wrong) {
            $save($wrong)->assertSessionHasErrors();
        }

        $save([$band, ['id' => 3, 'names' => ['en' => 'Babies', 'it' => null], 'counts' => false, 'price' => 'free', 'amount' => 5, 'percent' => null]])->assertSessionHasNoErrors();
        $this->assertSame([
            ['id' => 4, 'names' => ['en' => 'Boys', 'it' => 'Ragazzi'], 'counts' => true, 'price' => 'percent', 'amount' => null, 'percent' => 70],
            ['id' => 3, 'names' => ['en' => 'Babies'], 'counts' => false, 'price' => 'free', 'amount' => null, 'percent' => null],
        ], array_map(fn (array $band): array => array_replace(['id' => 0, 'names' => [], 'counts' => false, 'price' => '', 'amount' => null, 'percent' => null], $band), $tour->refresh()->bands));
        $this->assertSame('1 adulto, 1 × Ragazzi, 1 × Babies', Party::of($tour, 1, [4 => 1, 3 => 1])->text('it'));

        // A form that does not say them leaves them as they are.
        $tour->writeTerms(['payment' => 'arrival', 'withdrawal' => false, 'cancellation' => [], 'prices' => [['amount' => 0, 'per' => 'booking']]], $tour->revision);
        $this->assertCount(2, $tour->refresh()->bands);
    }

    public function test_a_late_payment_takes_another_room_only_at_the_price_with_the_children(): void
    {
        $rooms = self::rooms(self::bands());
        $rooms->prices()->delete();
        $rooms->prices()->create(['amount' => 5000, 'per' => 'person_unit']);
        // For two adults and a child only Room 3 will do.
        $late = self::take($rooms, '2027-06-24', 1, 2, ['children' => [1 => 1], 'seen' => self::quote($rooms->refresh(), '2027-06-24', 1, 2, [1 => 1])->seen($rooms, $rooms->resources[0], Availability::find($rooms, '2027-06-24', 2, 2), Party::of($rooms, 1, [1 => 1]), 'en')]);
        $this->travel(46)->minutes();
        self::take($rooms, '2027-06-24', 2, 2, ['resource' => null, 'provider' => 'pretend', 'isByHand' => true]);
        $paid = self::pay($late);
        $this->assertSame([15000, 'confirmed', ['Room 2']], [$paid->total, $paid->status->value, array_values($paid->resource_names)]);
        $this->assertSame(3, BookingResource::query()->count());
    }
}
