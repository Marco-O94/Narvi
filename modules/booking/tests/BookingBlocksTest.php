<?php

namespace Narvi\Booking\Tests;

use App\Models\Page;
use App\ModuleSwitch;
use App\Site;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Narvi\Booking\Blocks;
use Narvi\Booking\Mails\Mail;
use Narvi\Booking\Offers\Offer;
use Narvi\Booking\Offers\Price;
use Narvi\Booking\Offers\ScheduleRow;
use Narvi\Booking\Payments\Payment;
use Narvi\Booking\Payments\Payments;
use Narvi\Booking\Reservations\Booking;
use Narvi\Booking\Reservations\BookingStatus;
use Narvi\Booking\Reservations\Cancelling;
use Narvi\Booking\Reservations\Holds;
use Narvi\Booking\Reservations\Occupancy;
use Narvi\Core\Modules\Modules;
use Narvi\Payments\PaymentStatus;
use Narvi\Payments\SeenStatus;
use Narvi\Payments\Tests\PretendProvider;

require_once __DIR__.'/SiteTestCase.php';

class BookingBlocksTest extends SiteTestCase
{
    /**
     * @param  array<string, mixed>  $props
     */
    private static function page(string $type, array $props): Page
    {
        $block = ['id' => 'one', 'type' => $type, 'version' => 1, 'props' => (object) $props, 'children' => []];

        return Page::factory()->create(['path' => '/rooms', 'title' => 'Rooms', 'published_at' => now()->subDay(), 'blocks' => [['id' => 'part', 'type' => 'core/section', 'version' => 1, 'props' => (object) [], 'children' => [$block]]]]);
    }

    public function test_a_page_shows_an_offer_with_its_price_and_leads_to_where_one_books(): void
    {
        $rooms = self::rooms(['texts' => ['en' => ['title' => 'Double room', 'summary' => 'On the garden.', 'description' => 'With a bath.']]]);
        self::page('booking/offer', ['offer' => 'double-room', 'layout' => 'whole']);
        $this->get('/rooms')->assertOk();
        $markdown = (string) $this->get('/rooms.md')->assertOk()->getContent();

        foreach (['[Double room](', '/book/double-room', 'From €100.00 a night', '1 to 3 people', 'With a bath.', 'Until 3 days before the start', 'Tuesday, March 2, 2027'] as $text) {
            $this->assertStringContainsString($text, $markdown);
        }

        $rooms->update(['published_at' => null]);
        $this->assertStringNotContainsString('Double room', (string) $this->get('/rooms.md')->assertOk()->getContent());
    }

    public function test_the_next_free_starts_are_those_that_somebody_can_book(): void
    {
        $dinner = self::dinner();
        $kept = fn (): ?array => Blocks::offer((object) ['offer' => 'dinner', 'layout' => 'whole'], 'en')['free'] ?? null;
        $free = function () use ($kept): ?array {
            Cache::flush();

            return $kept();
        };
        $starts = $free()['starts'];
        // It is Monday, when the restaurant is closed.
        $this->assertCount(6, $starts);
        $this->assertSame('Tuesday, March 2, 2027, 19:00', $starts[0]['text']);
        $this->assertSame('/book/dinner?people=2&units=1&date=2027-03-02#times', $starts[0]['href']);
        $this->assertNotEmpty($this->props(strtok($starts[0]['href'], '#') ?: '')['free']['chosen']['starts']);

        // The four tables for two and those for four at that time are gone, and only for that time.
        foreach (range(1, 4) as $_) {
            self::take($dinner, '2027-03-02 19:00');
        }

        // Looked for once a minute, however many ask.
        $this->assertSame($starts, $kept()['starts']);
        $this->assertNotContains('Tuesday, March 2, 2027, 19:00', array_column($free()['starts'], 'text'));

        // Two weeks away is found too, and what has no price is none.
        ScheduleRow::query()->create(['kind' => 'closed', 'from_date' => '2027-03-01', 'until_date' => '2027-03-20']);
        $this->assertStringStartsWith('Sunday, March 21', $free()['starts'][0]['text']);
        Price::query()->update(['min_people' => 3]);
        $this->assertSame([], $free()['starts']);

        // While nobody can book, no time is promised.
        DB::table('booking_counters')->where('name', Mail::LAST_RUN)->delete();
        $this->assertNull($free());
    }

    public function test_a_list_shows_the_public_offers_or_the_chosen_ones_in_their_order(): void
    {
        self::rooms();
        self::dinner();
        self::tour(['texts' => ['en' => ['title' => 'Walking tour'], 'it' => ['title' => 'Passeggiata']]]);
        self::consultation(['published_at' => null]);
        $titles = fn (array $props, string $language = 'en'): array => array_column(Blocks::list((object) $props, $language)['offers'], 'title');
        $this->assertSame(['Double-room', 'Dinner', 'Walking tour'], $titles([]));
        $this->assertSame(['Passeggiata', 'Double-room'], $titles(['offers' => ['walking-tour', 'consultation', 'double-room', 'nothing']], 'it'));
        $this->assertSame(['From €22.00 a person', '3 hours, 1 to 6 people'], array_values(array_intersect_key(Blocks::list((object) ['offers' => ['walking-tour']], 'en')['offers'][0], ['price' => 0, 'facts' => 0])));
    }

    public function test_the_sitemap_has_the_pages_of_the_offers_in_each_language(): void
    {
        $this->assertStringNotContainsString('/book', (string) $this->get('/sitemap.xml')->getContent());
        Site::current()->save(['languages' => ['it' => ['name' => 'Rossi']]]);
        self::rooms();
        self::tour(['published_at' => null]);
        $sitemap = (string) $this->get('/sitemap.xml')->assertOk()->getContent();

        foreach (['/book', '/book/double-room', '/it/book', '/it/book/double-room'] as $path) {
            $this->assertStringContainsString("https://example.com$path</loc>", $sitemap);
        }

        $this->assertStringNotContainsString('walking-tour', $sitemap);
        // They have no Markdown.
        $this->assertStringNotContainsString('/book', (string) $this->get('/llms.txt')->getContent());
    }

    public function test_turning_it_off_deletes_what_nobody_paid_and_keeps_the_bookings_and_their_money(): void
    {
        $tour = self::tour();
        $paid = self::pay(self::take($tour, '2027-06-26 10:00'));
        $cancelled = self::pay(self::take($tour, '2027-06-26 10:00'));
        Cancelling::cancel($cancelled, true, null, null);
        $test = self::pay(self::take($tour, '2027-06-26 10:00'));
        $test->update(['is_test' => true]);
        $asked = self::take($tour, '2027-07-03 10:00', values: ['isByHand' => true, 'payUntil' => now()->addWeek()->toImmutable()]);
        Payments::closeAll($asked);
        // Its provider was never asked again, so money may be there.
        $unknown = self::take($tour, '2027-07-03 10:00');
        $this->travel(3)->hours();
        $this->sent();
        $this->assertGreaterThan(0, Mail::query()->where('status', 'sent')->count());

        // What the panel promises before, and then what happens: change one with the other.
        $says = app(Modules::class)->turningOff['booking']['says'];
        $this->assertNotNull($says);
        $this->assertSame(['The bookings that nobody paid, also those that still wait for a payment', 'The requests that nobody accepted', 'The test bookings', 'The mails that were sent or failed'], $says['deleted']);
        $this->assertContains('The other bookings and their payments', $says['stays']);
        $this->assertContains('The pages of the bookings, the calendar and the mails are gone. Download the list under Bookings first.', $says['notes']);
        app(ModuleSwitch::class)->turn('booking', false);

        $this->assertEqualsCanonicalizing([$paid->id, $cancelled->id, $unknown->id], Booking::query()->pluck('id')->all());
        $this->assertSame([BookingStatus::Confirmed, 5000, null], [$paid->refresh()->status, $paid->paid_total, $paid->visit]);
        $this->assertSame(2, Payment::query()->where('status', PaymentStatus::Paid)->count());
        $this->assertSame([$paid->id, $unknown->id], Occupancy::query()->orderBy('id')->pluck('booking_id')->all());
        $this->assertSame(0, Mail::query()->where('status', '!=', 'waiting')->count());
        $this->assertSame(1, Offer::query()->count());

        // Turned on again, the money is found: see Holds.
        $this->assertSame(BookingStatus::Pending, $unknown->refresh()->status);
        PretendProvider::$status = SeenStatus::Paid;
        Holds::run();
        $this->assertSame(BookingStatus::Confirmed, $unknown->refresh()->status);
    }

    public function test_the_starter_page_holds_the_list(): void
    {
        ['title' => $title, 'file' => $file] = app(Modules::class)->starterPages['booking']['/bookings'];
        $this->assertSame('Book', $title);
        $this->assertStringContainsString('"booking/list"', (string) file_get_contents($file));
    }
}
