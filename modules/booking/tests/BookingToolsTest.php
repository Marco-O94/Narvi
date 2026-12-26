<?php

namespace Narvi\Booking\Tests;

use App\Mcp\Servers\NarviServer;
use App\Site;
use Narvi\Booking\Offers\Offer;
use Narvi\Booking\Reservations\Booking;
use Narvi\Booking\Reservations\Cancelling;
use Narvi\Booking\Reservations\Entry;
use Narvi\Booking\Tools\CheckAvailability;
use Narvi\Booking\Tools\GetBooking;
use Narvi\Booking\Tools\GetOffer;
use Narvi\Booking\Tools\GetSetup;
use Narvi\Booking\Tools\ListBookings;
use Narvi\Booking\Tools\ListOffers;
use Narvi\Booking\Tools\SaveOffer;
use Narvi\Core\Modules\Modules;

require_once __DIR__.'/SiteTestCase.php';

class BookingToolsTest extends SiteTestCase
{
    public function test_an_agent_reads_bookings_and_never_who_booked(): void
    {
        $booking = self::pay(self::take(self::rooms(), '2027-06-24', 2, 3, ['email' => 'anna@example.com', 'phone' => '333444555', 'note' => 'We come late']));
        Cancelling::withdraw($booking);
        $booking->refresh();
        $answers = [
            NarviServer::tool(ListBookings::class, ['from' => '2027-06-25', 'until' => '2027-06-25'])->assertHasNoErrors()->assertSee(['"code":"B-1001"', '"money":"part"', '"next_page":null', '"personal_data":"left out"']),
            NarviServer::tool(GetBooking::class, ['id' => $booking->id])->assertHasNoErrors()->assertSee(['"paid_total":', '"withdrawal_waits":true', '"what":"confirmed"', 'Room 1']),
            NarviServer::tool(CheckAvailability::class, ['offer' => $booking->offer_id, 'date' => '2027-06-24', 'people' => 3])->assertHasNoErrors(),
        ];

        foreach ($answers as $answer) {
            $answer->assertDontSee(['Anna', 'anna@', '333444555', 'We come late', $booking->secret, $booking->secret_hash, (string) $booking->email_hash, 'pay.example.com', '/admin/']);
        }

        NarviServer::tool(ListBookings::class, ['until' => '2027-06-23'])->assertSee('"bookings":[]');
        NarviServer::tool(GetBooking::class, ['id' => 0])->assertHasErrors(['No booking has this id']);
        // A new thing in the history must not carry a name to an agent.
        $known = ['amount', 'currency', 'due', 'payment', 'problem', 'provider', 'total'];
        $this->assertSame([], array_diff(Entry::query()->get()->flatMap(fn (Entry $entry): array => array_keys($entry->data))->unique()->all(), $known));
    }

    public function test_an_agent_says_what_is_free_as_the_page_does(): void
    {
        $dinner = self::dinner();
        $rooms = self::rooms();
        $ask = fn (Offer $offer, array $values) => NarviServer::tool(CheckAvailability::class, ['offer' => $offer->id, 'people' => 2, ...$values]);
        $ask($dinner, ['date' => '2027-06-24'])->assertHasNoErrors()->assertSee(['"can_book":true', '"time":"19:00"', '"refusal":null', '"total":0']);
        $ask($dinner, ['date' => '2027-06-24', 'people' => 9])->assertSee('It is for 1 to 4 people');
        // Three nights at 100, 120 and 120 euros, 30% of them at once.
        $ask($rooms, ['date' => '2027-06-24', 'units' => 3])->assertSee(['"total":34000', '"due":10200']);
        $ask($rooms, ['date' => '2027-06-24', 'units' => 1])->assertSee('"refusal":"units"')->assertDontSee('beyond');
        $ask($rooms, ['date' => '24 June'])->assertHasErrors();
        $ask($rooms, ['date' => '2027-06-24', 'resource' => $dinner->resources[0]->id])->assertHasErrors();
        NarviServer::tool(CheckAvailability::class, ['offer' => 0, 'people' => 2, 'date' => '2027-06-24'])->assertHasErrors(['No offer has this id']);
        $this->assertSame(0, Booking::query()->count());
    }

    public function test_an_agent_writes_the_texts_of_an_offer_and_nothing_else(): void
    {
        Site::current()->save(['languages' => ['it' => ['name' => 'Rossi']]]);
        $save = fn (array $values) => NarviServer::tool(SaveOffer::class, $values);
        $new = ['texts' => ['en' => ['title' => 'Boat trip', 'summary' => 'Two hours on the lake.']]];
        $save([...$new, 'dry_run' => true])->assertHasNoErrors()->assertSee(['"action":"create"', '"id":null', '/book/boat-trip']);
        $this->assertSame(0, Offer::query()->count());
        $save($new)->assertHasNoErrors()->assertSee(['"status":"draft"', '"missing":{"resources"']);
        $trip = Offer::query()->sole();

        // What is left out stays, and null takes away.
        $save(['id' => $trip->id, 'revision' => 1, 'texts' => ['it' => ['title' => 'Gita in barca', 'summary' => 'Due ore sul lago.']]])->assertHasNoErrors()->assertStructuredContentPaths(['revision' => 2, 'offer.revision' => 2]);
        $save(['id' => $trip->id, 'revision' => 2, 'texts' => ['en' => ['description' => 'Bring a hat.'], 'it' => ['summary' => null]]])->assertHasNoErrors();
        $this->assertSame(['en' => ['title' => 'Boat trip', 'summary' => 'Two hours on the lake.', 'description' => 'Bring a hat.'], 'it' => ['title' => 'Gita in barca']], $trip->refresh()->texts);
        $save(['id' => $trip->id, 'revision' => 2, 'slug' => 'boat'])->assertHasErrors(['conflict']);
        $save(['id' => $trip->id, 'revision' => 3, 'slug' => 'boat'])->assertHasNoErrors()->assertSee('/book/boat"');

        foreach ([['texts' => ['en' => null]], ['texts' => ['en' => ['title' => null]]], ['texts' => ['fr' => ['title' => 'Bateau']]], ['pictures' => [['src' => 'https://example.com/boat.jpg']]]] as $wrong) {
            $save(['id' => $trip->id, 'revision' => 4, ...$wrong])->assertHasErrors();
        }

        foreach (['status' => 'published', 'prices' => [], 'payment' => 'full', 'resources' => [], 'schedule' => [], 'max_people' => 9, 'unit' => 'night', 'vat_rate' => 0, 'cancellation' => []] as $name => $value) {
            $save(['id' => $trip->id, 'revision' => 4, $name => $value])->assertHasErrors(['Unknown argument']);
        }

        $this->assertSame([4, null], [$trip->refresh()->revision, $trip->published_at]);
        $save(['texts' => ['it' => ['title' => 'Senza inglese']]])->assertHasErrors();
        $save(['id' => 0, 'revision' => 1, 'slug' => 'x'])->assertHasErrors(['No offer has this id']);
    }

    public function test_a_person_publishes_the_texts_of_a_public_offer_when_the_site_wants_it(): void
    {
        $tour = self::tour();
        Site::current()->save(['person_publishes' => true]);
        $texts = ['texts' => ['en' => ['title' => 'Another tour']]];
        NarviServer::tool(SaveOffer::class, ['id' => $tour->id, 'revision' => 1, ...$texts])->assertHasErrors(['a person publishes']);
        NarviServer::tool(SaveOffer::class, $texts)->assertHasNoErrors();
    }

    public function test_an_agent_reads_the_offers_and_what_is_missing(): void
    {
        $rooms = self::rooms();
        self::tour(['published_at' => null]);
        NarviServer::tool(ListOffers::class)->assertSee(['"from":10000', '"unit":"night"', '"status":"draft"', '"total":2']);
        NarviServer::tool(ListOffers::class, ['status' => 'published', 'search' => 'double'])->assertSee(['"path":"/book/double-room"', '"total":1']);
        NarviServer::tool(GetOffer::class, ['code' => 'double-room'])->assertHasNoErrors()->assertSee(['"check_in":"15:00"', '"deposit_percent":30', '"amount":14000', '"timezone":"Europe/Rome"', '"missing":{}']);
        NarviServer::tool(GetOffer::class, ['id' => $rooms->id, 'code' => 'double-room'])->assertHasErrors();
        NarviServer::tool(GetSetup::class)->assertSee(['"can_book":true', '"missing":[]', '"pretend":"live"', '"published":1', '"draft":1'])->assertDontSee('desk@example.com');
        $rooms->update(['published_at' => null]);
        NarviServer::tool(GetSetup::class)->assertSee(['"can_book":false', '"missing":["offer"]']);
    }

    public function test_no_tool_books_or_moves_money(): void
    {
        $names = array_map(fn (string $class): string => app($class)->name(), app(Modules::class)->tools['booking']);
        sort($names);
        $this->assertSame(['booking_check_availability', 'booking_get_booking', 'booking_get_offer', 'booking_get_setup', 'booking_list_bookings', 'booking_list_offers', 'booking_save_offer'], $names);
        $this->assertSame([SaveOffer::class], array_values(array_filter(app(Modules::class)->tools['booking'], fn (string $class): bool => NarviServer::writes(app($class)))));
    }
}
