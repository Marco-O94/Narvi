<?php

namespace Narvi\Booking\Tests;

use App\Mcp\Servers\NarviServer;
use App\ModuleSwitch;
use App\PublicFetch;
use Carbon\CarbonImmutable;
use Illuminate\Encryption\Encrypter;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Narvi\Booking\Availability\Availability;
use Narvi\Booking\Bookings;
use Narvi\Booking\Calendars\Calendar;
use Narvi\Booking\Calendars\CalendarFile;
use Narvi\Booking\Calendars\Calendars;
use Narvi\Booking\Calendars\Clashes;
use Narvi\Booking\Mails\Mail;
use Narvi\Booking\Offers\BookingResource;
use Narvi\Booking\Offers\Offer;
use Narvi\Booking\Offers\ScheduleRow;
use Narvi\Booking\Reservations\Booking;
use Narvi\Booking\Reservations\BookingStatus;
use Narvi\Booking\Reservations\Cancelling;
use Narvi\Booking\Reservations\Occupancy;
use Narvi\Booking\Reservations\Reservations;
use Narvi\Booking\Tools\CheckAvailability;
use Narvi\Booking\Tools\GetBooking;
use Narvi\Booking\Tools\GetOffer;
use Narvi\Booking\Tools\GetSetup;
use Narvi\Booking\Tools\ListBookings;
use Narvi\Booking\Tools\ListOffers;
use Narvi\Core\Modules\Modules;
use RuntimeException;

require_once __DIR__.'/PanelTestCase.php';

class CalendarsTest extends PanelTestCase
{
    private const string PORTAL = 'https://portal.example.com/ical/SECRET-ADDRESS.ics';

    /** @var string|int what the portal answers now, a number for an error */
    private string|int $answer = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->bind(PublicFetch::class, fn (): PublicFetch => new PublicFetch(fn (string $host): array => ['93.184.216.34']));
        Http::fake(fn (Request $request) => is_int($this->answer) ? Http::response('PRIVATE', $this->answer) : Http::response($this->answer));
    }

    /**
     * @param  string  ...$events  two dates, or two instants such as "20270601T090000Z"
     */
    private static function portal(string ...$events): string
    {
        $as = fn (string $at): string => strlen($at) === 8 ? ";VALUE=DATE:$at" : ":$at";

        return implode("\r\n", ['BEGIN:VCALENDAR', 'VERSION:2.0', ...array_merge(...array_map(function (string $event) use ($as): array {
            [$from, $until] = explode(' ', $event);

            return ['BEGIN:VEVENT', 'UID:'.md5($event).'@portal', "DTSTART{$as($from)}", "DTEND{$as($until)}", 'SUMMARY:Teresa Bianchi', 'END:VEVENT'];
        }, $events)), 'END:VCALENDAR', '']);
    }

    private function calendar(BookingResource $resource, string ...$events): Calendar
    {
        $calendar = $resource->calendars()->create(['name' => 'Portal', 'address' => self::PORTAL]);
        $this->reads($calendar, ...$events);

        return $calendar;
    }

    private function reads(Calendar $calendar, string ...$events): void
    {
        $this->answer = self::portal(...$events);
        Calendars::read($calendar->refresh());
        $this->assertNull($calendar->refresh()->error);
    }

    /**
     * The events of the file of a resource, as "from until".
     *
     * @return list<string>
     */
    private function file(BookingResource $resource): array
    {
        $text = (string) $this->get(CalendarFile::address($resource->refresh()))->assertOk()->getContent();
        preg_match_all('/\r\nDTSTART(?:;VALUE=DATE)?:(\S+)\r\nDTEND(?:;VALUE=DATE)?:(\S+)\r\n/', $text, $found, PREG_SET_ORDER);
        $this->assertCount(substr_count($text, 'BEGIN:VEVENT'), $found);

        return array_map(fn (array $one): string => "$one[1] $one[2]", $found);
    }

    private static function room(Offer $rooms, int $number): BookingResource
    {
        return $rooms->resources[$number - 1];
    }

    public function test_a_room_gives_its_nights_and_nothing_personal(): void
    {
        $rooms = self::rooms();
        $room = self::room($rooms, 1);
        $firm = self::pay(self::take($rooms, '2027-06-24', 2, 3, ['resource' => $room->id, 'note' => 'Peanuts', 'name' => 'Teresa Bianchi']));
        // It is still being paid, in the night after.
        self::take($rooms, '2027-06-27', 2, 2, ['resource' => $room->id]);
        ScheduleRow::query()->create(['kind' => 'closed', 'resource_id' => $room->id, 'from_date' => '2027-07-10', 'until_date' => '2027-07-11']);
        // Of another room, of the offer, and a part of a day: none closes a night.
        ScheduleRow::query()->create(['kind' => 'closed', 'resource_id' => self::room($rooms, 2)->id, 'from_date' => '2027-07-20', 'until_date' => '2027-07-20']);
        ScheduleRow::query()->create(['kind' => 'closed', 'offer_id' => $rooms->id, 'from_date' => '2027-07-21', 'until_date' => '2027-07-21']);
        ScheduleRow::query()->create(['kind' => 'closed', 'from_date' => '2027-07-22', 'until_date' => '2027-07-22', 'opens' => '10:00', 'closes' => '12:00']);

        $this->assertSame(['20270624 20270629', '20270710 20270712', '20271101 20280229'], $this->file($room));
        $this->assertSame(['20270720 20270721', '20271101 20280229'], $this->file(self::room($rooms, 2)));

        $answer = $this->get(CalendarFile::address($room))->assertHeader('X-Robots-Tag', 'noindex')->assertHeader('Content-Type', 'text/calendar; charset=utf-8');
        $this->assertSame([], $answer->headers->getCookies());
        $text = (string) $answer->getContent();

        foreach (['Teresa', 'Bianchi', 'example.com/', '@example.com', 'Peanuts', 'Room 1', 'Double', (string) $firm->code(), (string) $firm->total] as $private) {
            $this->assertStringNotContainsString($private, $text);
        }

        $this->assertStringStartsWith("BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:", $text);
        $this->assertStringEndsWith("END:VCALENDAR\r\n", $text);
        $this->assertLessThanOrEqual(75, max(array_map(strlen(...), explode("\r\n", $text))));

        // The hold ends by itself, also when no schedule runs.
        $this->travel(46)->minutes();
        $this->assertSame('20270624 20270627', $this->file($room)[0]);
        Cancelling::cancel($firm, false);
        $this->assertSame('20270710 20270712', $this->file($room)[0]);
    }

    public function test_a_night_that_the_time_to_make_ready_takes_is_taken(): void
    {
        $rooms = self::rooms(['buffer_after' => 1440]);
        self::pay(self::take($rooms, '2027-06-24', 2, 2, ['resource' => self::room($rooms, 1)->id]));
        // Until the 26th, and ready again on the 27th. Who would leave on the 24th needs the room after it too.
        $this->assertSame('20270623 20270627', $this->file(self::room($rooms, 1))[0]);
    }

    public function test_what_goes_by_the_hour_gives_instants_over_the_change_of_the_clocks(): void
    {
        $offer = self::consultation();
        [$rossi, $bianchi] = $offer->resources;
        self::take($offer, '2027-03-24 09:00', 1, 1, ['resource' => $rossi->id]);
        self::take($offer, '2027-03-29 09:00', 1, 1, ['resource' => $rossi->id]);
        ScheduleRow::query()->create(['kind' => 'closed', 'resource_id' => $rossi->id, 'from_date' => '2027-03-28', 'until_date' => '2027-03-28']);
        ScheduleRow::query()->create(['kind' => 'closed', 'from_date' => '2027-04-05', 'until_date' => '2027-04-05', 'opens' => '09:00', 'closes' => '11:00']);
        // 45 minutes and 15 to make ready. The closed day has 23 hours.
        $this->assertSame(['20270324T080000Z 20270324T090000Z', '20270327T230000Z 20270328T220000Z', '20270329T070000Z 20270329T080000Z', '20270405T070000Z 20270405T090000Z'], $this->file($rossi));
        $this->assertSame(['20270405T070000Z 20270405T090000Z'], $this->file($bianchi));
    }

    public function test_many_places_are_busy_when_none_is_left(): void
    {
        $hall = self::offer('table', ['unit_minutes' => 60, 'max_people' => 10, 'takes' => 'people'], [['name' => 'Hall', 'capacity' => 10]], [['amount' => 0, 'per' => 'booking']]);
        self::hours($hall, ['opens' => '18:00', 'closes' => '23:00', 'every_minutes' => 30]);
        self::take($hall, '2027-06-24 19:00', 6);
        $this->assertSame([], $this->file($hall->resources[0]));
        self::take($hall, '2027-06-24 19:30', 4);
        $this->assertSame(['20270624T173000Z 20270624T180000Z'], $this->file($hall->resources[0]));
        // Nobody else can have a guide who is out, also with places left.
        $tour = self::tour();
        self::pay(self::take($tour, '2027-06-26 10:00'));
        $this->assertSame(['20270626T080000Z 20270626T110000Z'], $this->file($tour->resources[0]));
    }

    public function test_only_the_present_address_answers(): void
    {
        $room = self::room(self::rooms(), 1);
        $address = CalendarFile::address($room);
        $this->assertMatchesRegularExpression("~/booking/calendars/$room->id-[a-f0-9]{40}\.ics$~D", $address);
        $this->get(str_replace("/$room->id-", "/{$room->offers[0]->resources[1]->id}-", $address))->assertNotFound();
        $this->get('/booking/calendars/999-'.str_repeat('a', 40).'.ics')->assertNotFound();

        $this->signIn(false);
        $this->post(self::URL."/resources/$room->id/address")->assertForbidden();
        $this->signIn();
        $this->post(self::URL."/resources/$room->id/address")->assertRedirect(self::URL."/resources/$room->id");
        $this->get($address)->assertNotFound();
        $this->get(CalendarFile::address($room->refresh()))->assertOk();
        $this->assertNotSame($address, CalendarFile::address($room));

        for ($asked = 0; $asked < 70; $asked++) {
            $status = $this->get('/booking/calendars/999-'.str_repeat('a', 40).'.ics')->getStatusCode();
        }

        $this->assertSame(429, $status);
    }

    public function test_nothing_answers_once_the_module_is_off(): void
    {
        $address = CalendarFile::address(self::room(self::rooms(), 1));
        app(ModuleSwitch::class)->turn('booking', false);
        $this->refreshApplication();
        $this->withoutVite()->get($address)->assertNotFound();
    }

    public function test_what_a_portal_sold_cannot_be_booked_here(): void
    {
        $rooms = self::rooms();
        $room = self::room($rooms, 1);
        $this->calendar($room, '20270624 20270626');
        $book = fn (string $when, int $nights = 2, array $values = []): Booking => self::take($rooms, $when, 2, $nights, ['resource' => $room->id, ...$values]);

        foreach (['2027-06-23', '2027-06-24', '2027-06-25'] as $day) {
            $this->assertRefused('full', fn () => $book($day));
        }

        // Neither can a person in the panel, and nobody is asked to go elsewhere.
        $this->signIn();
        $this->post(self::URL.'/bookings', self::form($rooms, '2027-06-24', ['units' => 2, 'resource' => $room->id, 'beyond' => true]))->assertSessionHasErrors(['when' => 'It is taken.']);
        // Who leaves on the day of arrival, and who comes on the day of departure, stand in nobody's way.
        $before = self::pay($book('2027-06-22'));
        $after = self::pay($book('2027-06-26'));
        $this->assertSame([[], []], [Clashes::of()->all(), array_filter([$before->problem, $after->problem])]);
        // Another room does for who did not choose, and the last night is free again.
        $this->assertSame([self::room($rooms, 2)->id], self::take($rooms, '2027-06-24', 2, 2)->occupancies->pluck('resource_id')->all());
        // A booking that is moved counts for nothing in its own way, but the portal does.
        $this->assertRefused('full', fn () => Reservations::move($before, '2027-06-24', $room->id));
    }

    public function test_what_changes_there_changes_here(): void
    {
        $rooms = self::rooms();
        $room = self::room($rooms, 1);
        $calendar = $this->calendar($room, '20270624 20270626', '20270701 20270703');
        $places = fn (): array => Occupancy::query()->orderBy('from_at')->get()->mapWithKeys(fn (Occupancy $place): array => [$place->from_at->format('m-d H:i') => $place->id])->all();
        $first = $places();
        $this->assertSame(['06-24 13:00', '07-01 13:00'], array_keys($first));

        // The same again keeps the rows.
        $this->reads($calendar, '20270624 20270626', '20270701 20270703');
        $this->assertSame($first, $places());
        $this->reads($calendar, '20270624 20270626', '20270702 20270703');
        $this->assertSame([$first['06-24 13:00'], ['06-24 13:00', '07-02 13:00']], [$places()['06-24 13:00'], array_keys($places())]);

        // An error, a page and half a file free nothing.
        foreach ([500 => 'It answered with the error 500.', '<html>PRIVATE</html>' => 'is no calendar', substr(self::portal('20270801 20270802'), 0, -20) => 'cut off'] as $answer => $says) {
            $this->answer = $answer;
            Calendars::read($calendar->refresh());
            $this->assertStringContainsString($says, (string) $calendar->refresh()->error);
            $this->assertStringNotContainsString('PRIVATE', (string) $calendar->error);
            $this->assertCount(2, $places());
        }

        $this->reads($calendar);
        $this->assertSame([[], 0], [$places(), $calendar->busy]);
        self::take($rooms, '2027-06-24', 2, 2, ['resource' => $room->id]);
    }

    public function test_hours_whole_days_and_places(): void
    {
        $offer = self::consultation();
        $rossi = $offer->resources[0];
        $this->calendar($rossi, '20270315 20270316', '20270317T093000Z 20270317T100000Z');
        $free = fn (string $day): array => array_map(fn ($start): string => $start->startsAt->setTimezone('Europe/Rome')->format('H:i'), array_values(array_filter(Availability::starts($offer, self::rome("$day 00:00"), self::rome("$day 23:00"), 1, 1, $rossi), fn ($start): bool => $start->isFree())));
        $this->assertSame([], $free('2027-03-15'));
        $this->assertContains('09:00', $free('2027-03-16'));
        // 45 minutes and 15 to make ready before half past ten, and again from eleven on.
        $this->assertSame(['09:00', '09:15', '09:30', '11:00'], array_slice($free('2027-03-17'), 0, 4));

        // A hall with many places is busy as a whole, also when it gets more.
        $hall = self::offer('hall', ['unit_minutes' => 60, 'takes' => 'people'], [['name' => 'Hall', 'capacity' => 10]], [['amount' => 0, 'per' => 'booking']])->resources[0];
        $this->calendar($hall, '20270317T093000Z 20270317T100000Z');
        DB::transaction(fn () => Reservations::resize($hall, 25));
        $this->assertSame([25], Occupancy::query()->where('resource_id', $hall->id)->pluck('units')->all());
    }

    public function test_a_place_sold_twice_is_shown_and_nothing_is_cancelled(): void
    {
        Bookings::save([...Bookings::settings(), 'emails_to' => 'desk@example.com']);
        $rooms = self::rooms();
        $room = self::room($rooms, 1);
        $booking = self::pay(self::take($rooms, '2027-06-24', 2, 3, ['resource' => $room->id]));
        $held = self::take($rooms, '2027-07-10', 2, 2, ['resource' => $room->id]);
        $calendar = $this->calendar($room, '20270625 20270626', '20270710 20270712');

        $this->assertSame([BookingStatus::Confirmed, 'clash', 1], [$booking->refresh()->status, $booking->problem, $booking->occupancies()->count()]);
        $this->assertSame(['problem clash'], array_slice(self::story($booking), -1));
        $this->assertSame(['clash'], Mail::query()->where('kind', 'own_problem')->get()->map(fn (Mail $mail): string => $mail->data['problem'])->all());
        // Whoever is paying keeps the place, and it is a clash once it is certain.
        $this->assertNull($held->refresh()->problem);
        $this->assertSame(BookingStatus::Confirmed, self::pay($held)->status);
        Calendars::readAll();
        $this->assertSame('clash', $held->refresh()->problem);

        $this->signIn();
        $props = $this->screen("/resources/$room->id");
        // Without the two hours after a stay in which it is cleaned here.
        $this->assertSame([['Portal', $booking->code(), '2027-06-25', '15:00', '2027-06-26', '10:00'], ['Portal', $held->code(), '2027-07-10', '15:00', '2027-07-12', '10:00']], array_map(fn (array $clash): array => [$clash['calendar'], $clash['booking']['code'], $clash['first_date'], $clash['starts'], $clash['last_date'], $clash['ends']], $props['clashes']));
        $this->assertSame([], $props['over']);
        $this->assertSame(['Portal', 'Room 1'], [($seen = $this->screen("/bookings/$booking->id")['clashes'][0])['calendar'], $seen['resource']]);
        $this->assertCount(2, $this->screen('/bookings?state=problem')['bookings']['data']);

        // Once settled by a person it is not told again.
        $this->post(self::url($booking, '/problem/done'), ['problem' => 'clash'])->assertSessionHasNoErrors();
        Calendars::readAll();
        $this->assertNull($booking->refresh()->problem);

        // Moved to a free room, or free again there: it settles itself.
        Reservations::move($held->refresh(), '2027-07-10', self::room($rooms, 2)->id);
        $this->assertNull($held->refresh()->problem);
        $this->reads($calendar, '20270626 20270627');
        $this->assertSame('clash', $booking->refresh()->problem);
        $this->reads($calendar);
        $this->assertSame([null, ['problem clash', 'problem_ended']], [$booking->refresh()->problem, array_slice(self::story($booking), -2)]);
    }

    public function test_a_clash_says_when_the_other_calendar_is_busy_by_the_clock_of_the_resource(): void
    {
        $rooms = self::rooms();
        $room = self::room($rooms, 1);
        $booking = self::pay(self::take($rooms, '2027-06-24', 2, 3, ['resource' => $room->id]));
        $shown = fn (): array => Clashes::of($booking)->map(fn (array $clash): string => "{$clash['first_date']} {$clash['starts']} {$clash['last_date']} {$clash['ends']}")->all();
        // Two that overlap are one, from the first arrival to the last departure.
        $calendar = $this->calendar($room, '20270624 20270626', '20270625 20270627');
        $this->assertSame(['2027-06-24 15:00 2027-06-27 10:00'], $shown());
        $this->assertEquals(self::rome('2027-06-27 12:00'), Occupancy::query()->where('calendar_id', $calendar->id)->sole()->until_at);

        // Stays that follow each other are two, also when our time to make ready is a day: who looks there finds two.
        $rooms->update(['buffer_after' => 1440]);
        $this->reads($calendar, '20270624 20270626', '20270626 20270628');
        $this->assertSame(['2027-06-24 15:00 2027-06-26 10:00', '2027-06-26 15:00 2027-06-28 10:00'], $shown());
        $this->assertEquals([self::rome('2027-06-27 10:00'), self::rome('2027-06-29 10:00')], Occupancy::query()->where('calendar_id', $calendar->id)->orderBy('from_at')->get()->map(fn (Occupancy $place) => $place->until_at)->all());

        // Real times are not touched.
        $this->reads($calendar, '20270625T100000Z 20270625T113000Z');
        $this->assertSame(['2027-06-25 12:00 2027-06-25 13:30'], $shown());

        // One read before an update has no end of its own until it is read again.
        Occupancy::query()->where('calendar_id', $calendar->id)->update(['ends_at' => null]);
        $this->assertSame(['2027-06-25 12:00 2027-06-25 13:30'], $shown());
        $this->reads($calendar, '20270625T100000Z 20270625T113000Z');
        $this->assertNotNull(Occupancy::query()->where('calendar_id', $calendar->id)->sole()->ends_at);
    }

    public function test_a_clash_hides_no_problem_about_money(): void
    {
        $rooms = self::rooms();
        $booking = self::pay(self::take($rooms, '2027-06-24', 2, 3, ['resource' => self::room($rooms, 1)->id]));
        DB::transaction(fn () => Booking::locked($booking->id)->flag('dispute'));
        $this->calendar(self::room($rooms, 1), '20270625 20270626');
        $this->assertSame('dispute', $booking->refresh()->problem);
        $booking->update(['problem' => null]);
        Clashes::look();
        $this->assertSame('clash', $booking->refresh()->problem);
    }

    public function test_an_administrator_adds_changes_reads_and_takes_away_a_calendar(): void
    {
        $rooms = self::rooms();
        $room = self::room($rooms, 1);
        $url = self::URL."/resources/$room->id/calendars";
        $this->signIn();
        $this->answer = self::portal('20270624 20270626');

        // As Apple gives it.
        $this->from(self::URL."/resources/$room->id")->post($url, ['name' => 'Portal', 'address' => ' '.str_replace('https', 'webcal', self::PORTAL)])->assertSessionHasNoErrors();
        $calendar = Calendar::query()->sole();
        $this->assertSame([self::PORTAL, 1, null, 1], [$calendar->address, $calendar->busy, $calendar->error, Occupancy::query()->count()]);
        // Stored encrypted, and on no page: only the site that it is on.
        $this->assertStringNotContainsString('SECRET', json_encode(DB::table('booking_calendars')->get(), JSON_THROW_ON_ERROR));
        $props = $this->screen("/resources/$room->id");
        $this->assertStringNotContainsString('SECRET', json_encode($props, JSON_THROW_ON_ERROR));
        $this->assertSame([CalendarFile::address($room), true, 'portal.example.com', 'Portal', 1], [$props['calendars']['address'], $props['calendars']['mayChange'], $props['calendars']['read'][0]['site'], $props['calendars']['read'][0]['name'], $props['calendars']['read'][0]['busy']]);

        // The name alone asks nobody.
        $asked = count(Http::recorded());
        $this->put("$url/$calendar->id", ['name' => 'The portal', 'address' => null])->assertSessionHasNoErrors();
        $this->assertSame([$asked, 'The portal', self::PORTAL], [count(Http::recorded()), $calendar->refresh()->name, $calendar->address]);
        $this->answer = 404;
        $this->put("$url/$calendar->id", ['name' => 'Portal', 'address' => 'https://other.example.com/a.ics'])->assertSessionHasErrors(['address' => 'It answered with the error 404.']);
        $this->post("$url/$calendar->id/read")->assertSessionHasNoErrors();
        $this->assertSame([self::PORTAL, 'It answered with the error 404.', 1], [$calendar->refresh()->address, $calendar->error, Occupancy::query()->count()]);

        // What cannot be read is not added.
        $this->post($url, ['name' => 'Two', 'address' => 'https://other.example.com/a.ics'])->assertSessionHasErrors(['address']);
        $this->post($url, ['name' => 'Two', 'address' => 'http://other.example.com/a.ics'])->assertSessionHasErrors(['address']);
        $this->post($url, ['name' => '', 'address' => ''])->assertSessionHasErrors(['name', 'address']);
        $this->app->bind(PublicFetch::class, fn (): PublicFetch => new PublicFetch(fn (string $host): array => ['127.0.0.1']));
        $this->post($url, ['name' => 'Two', 'address' => 'https://inside.example.com/a.ics'])->assertSessionHasErrors(['address' => 'This address is not on the public internet, so it is not read.']);
        $this->assertSame(1, Calendar::query()->count());

        // Not through another resource.
        $this->delete(self::URL.'/resources/'.self::room($rooms, 2)->id."/calendars/$calendar->id")->assertNotFound();
        $this->delete("$url/$calendar->id")->assertSessionHasNoErrors();
        $this->assertSame([0, 0], [Calendar::query()->count(), Occupancy::query()->count()]);
    }

    public function test_who_is_no_administrator_sees_no_address_and_changes_nothing(): void
    {
        $room = self::room(self::rooms(), 1);
        $calendar = $this->calendar($room, '20270624 20270626');
        $this->signIn(false);
        $props = $this->screen("/resources/$room->id")['calendars'];
        $this->assertSame([false, null, 'Portal'], [$props['mayChange'], $props['address'], $props['read'][0]['name']]);
        $url = self::URL."/resources/$room->id/calendars";

        foreach ([['post', $url], ['put', "$url/$calendar->id"], ['post', "$url/$calendar->id/read"], ['delete', "$url/$calendar->id"]] as [$method, $address]) {
            $this->$method($address, ['name' => 'x', 'address' => self::PORTAL])->assertForbidden();
        }
    }

    public function test_the_schedule_reads_all_and_one_fault_stops_no_other(): void
    {
        $rooms = self::rooms();
        $first = self::room($rooms, 1)->calendars()->create(['name' => 'Broken', 'address' => 'https://gone.example.com/a.ics']);
        $second = self::room($rooms, 2)->calendars()->create(['name' => 'Works', 'address' => self::PORTAL]);
        $this->app->bind(PublicFetch::class, fn (): PublicFetch => new PublicFetch(fn (string $host): array => $host === 'gone.example.com' ? [] : ['93.184.216.34']));
        $this->answer = self::portal('20270624 20270626');
        Calendars::readAll();
        $this->assertSame(['No site has this name.', null, 1], [$first->refresh()->error, $second->refresh()->error, Occupancy::query()->count()]);
        $this->assertNull($first->read_at);
        $this->assertNotNull($second->read_at);
    }

    public function test_one_that_ends_the_process_is_not_the_first_of_the_next_run(): void
    {
        $rooms = self::rooms();
        $first = self::room($rooms, 1)->calendars()->create(['name' => 'Hostile', 'address' => 'https://hostile.example.com/a.ics']);
        $second = self::room($rooms, 2)->calendars()->create(['name' => 'Works', 'address' => self::PORTAL, 'tried_at' => now()->subHour()]);
        // When it is read, it is written down already that somebody tried.
        $seen = [];
        $lookUp = function (string $host) use ($first, &$seen): array {
            $seen[$host] = $first->refresh()->tried_at !== null;

            throw_if($host === 'hostile.example.com', new RuntimeException('SECRET'));

            return ['93.184.216.34'];
        };
        $this->app->bind(PublicFetch::class, fn (): PublicFetch => new PublicFetch($lookUp));
        $this->answer = self::portal('20270624 20270626');
        Calendars::readAll();
        $this->assertSame(['hostile.example.com' => true, 'portal.example.com' => true], $seen);
        $this->assertSame(['It could not be read. The log of the application says why.', null], [$first->refresh()->error, $second->refresh()->error]);
        $this->assertSame(1, $second->busy);
    }

    public function test_a_calendar_that_is_not_read_for_hours_is_counted_and_marked(): void
    {
        $rooms = self::rooms();
        $calendar = $this->calendar(self::room($rooms, 1), '20270624 20270626');
        $count = fn (): int => app(Modules::class)->summaries['booking']['Calendars to look at']['value']()['total'];
        $this->signIn();
        $marked = fn (): array => array_column($this->screen('/resources')['resources']['data'], 'needs_look');
        $shown = fn (): ?string => $this->screen('/resources/'.self::room($rooms, 1)->id)['calendars']['read'][0]['error'];
        $this->assertSame([0, [false, false, false], null], [$count(), $marked(), $shown()]);

        // It is not one error, but hours of them, that say something.
        $this->answer = 404;
        Calendars::readAll();
        $this->assertSame(0, $count());
        $this->travel(4)->hours();
        $this->assertSame([1, [true, false, false]], [$count(), $marked()]);
        NarviServer::tool(GetSetup::class, [])->assertSee('"calendars":{"connected":1,"need_a_look":1}');
        // The process ended before it could say why.
        $calendar->refresh()->update(['error' => null]);
        $this->assertStringContainsString('was not read for hours', (string) $shown());

        $this->reads($calendar, '20270624 20270626');
        $this->assertSame(0, $count());
        $calendar->update(['unread' => 'Some']);
        $this->assertSame(1, $count());
        self::room($rooms, 1)->update(['is_active' => false]);
        $this->assertSame(0, $count());
    }

    public function test_an_address_of_another_key_is_typed_again(): void
    {
        $rooms = self::rooms();
        $room = self::room($rooms, 1);
        $calendar = $this->calendar($room, '20270624 20270626');
        DB::table('booking_calendars')->update(['address' => new Encrypter(random_bytes(32), 'AES-256-CBC')->encrypt(self::PORTAL, false)]);
        $this->signIn();
        $this->assertSame('', $this->screen("/resources/$room->id")['calendars']['read'][0]['site']);
        Calendars::readAll();
        $this->assertStringContainsString('Type it again.', (string) $calendar->refresh()->error);
        $this->assertSame(1, Occupancy::query()->count());

        $url = self::URL."/resources/$room->id/calendars/$calendar->id";
        $this->put($url, ['name' => 'Renamed', 'address' => null])->assertSessionHasNoErrors();
        $this->put($url, ['name' => 'Portal', 'address' => self::PORTAL])->assertSessionHasNoErrors();
        $this->assertSame([self::PORTAL, null], [$calendar->refresh()->address, $calendar->error]);
    }

    public function test_what_is_stored_is_english_and_what_is_shown_is_in_the_language_of_the_panel(): void
    {
        $calendar = $this->calendar(self::room(self::rooms(), 1), '20270624 20270626');
        app('translator')->setLoaded(['*' => ['*' => ['it' => [
            'It answered with the error :status.' => 'Errore :status.',
            'It has more than :number busy times to come.' => 'Più di :number.',
            'It did not answer in time.' => 'Troppo lento.',
            '{1} :count repeats in a way that is not read|[2,*] :count repeat in a way that is not read' => '{1} :count si ripete|[2,*] :count si ripetono',
            '{1} :count has no time that can be read|[2,*] :count have no time that can be read' => '{1} :count senza ora|[2,*] :count senza ore',
            'Some of its entries were not read, so their times are free here: :why. Write those times under Closing days.' => 'Non lette: :why.',
        ]]]]);
        app()->setLocale('it');

        $this->answer = 404;
        Calendars::read($calendar);
        $this->assertSame(['It answered with the error 404.', 'Errore 404.', 'it'], [$calendar->refresh()->error, $calendar->shown()['error'], app()->getLocale()]);
        $this->assertSame(['Più di 2000.', 'Troppo lento.', 'Another text.'], array_map(Calendars::said(...), ['It has more than 2000 busy times to come.', 'It did not answer in time.', 'Another text.']));

        $event = fn (string $lines): string => "BEGIN:VEVENT\r\nUID:".md5($lines)."\r\n$lines\r\nEND:VEVENT\r\n";
        $this->answer = "BEGIN:VCALENDAR\r\n".$event("DTSTART;VALUE=DATE:20270701\r\nRRULE:FREQ=SECONDLY").$event('DTSTART:x').$event('DTSTART:y')."END:VCALENDAR\r\n";
        Calendars::read($calendar);
        $stored = 'Some of its entries were not read, so their times are free here: 1 repeats in a way that is not read, 2 have no time that can be read. Write those times under Closing days.';
        $this->assertSame([$stored, 'Non lette: 1 si ripete, 2 senza ore.'], [$calendar->refresh()->unread, $calendar->shown()['unread']]);

        app()->setLocale('en');
        $this->assertSame($stored, $calendar->shown()['unread']);
    }

    public function test_a_refused_form_leaves_no_address_in_the_session(): void
    {
        $room = self::room(self::rooms(), 1);
        $url = self::URL."/resources/$room->id/calendars";
        $this->signIn();
        $this->answer = 503;

        foreach ([['name' => 'Portal', 'address' => self::PORTAL], ['name' => '', 'address' => self::PORTAL]] as $form) {
            foreach ([$this->post($url, $form), $this->json('POST', $url, $form, ['Accept' => 'text/html'])] as $answer) {
                $answer->assertSessionHasErrors();
                $this->assertStringNotContainsString('SECRET', (string) json_encode(session()->all()));
            }
        }
    }

    public function test_a_settled_clash_is_told_again_only_when_more_of_the_booking_is_taken(): void
    {
        $rooms = self::rooms();
        $room = self::room($rooms, 1);
        Bookings::save([...Bookings::settings(), 'emails_to' => 'desk@example.com']);
        $booking = self::pay(self::take($rooms, '2027-06-24', 2, 4, ['resource' => $room->id]));
        $calendar = $this->calendar($room, '20270601 20270627');
        $told = fn (): int => Mail::query()->where('kind', 'own_problem')->count();
        $settle = fn () => $booking->refresh()->update(['problem' => null]);
        $this->assertSame(['clash', 1], [$booking->refresh()->problem, $told()]);
        $settle();

        // The block begins later, and then ends sooner: nothing new.
        foreach (['20270602 20270627', '20270625 20270627', '20270625 20270626', '20270601 20270627'] as $event) {
            $this->reads($calendar, $event);
            $this->assertSame([null, 1], [$booking->refresh()->problem, $told()], $event);
        }

        // One night more.
        $this->reads($calendar, '20270601 20270628');
        $this->assertSame(['clash', 2], [$booking->refresh()->problem, $told()]);
        $settle();
        // Free there, and sold once more.
        $this->reads($calendar);
        $this->reads($calendar, '20270625 20270626');
        $this->assertSame(['clash', 3], [$booking->refresh()->problem, $told()]);
    }

    public function test_a_closure_that_is_going_on_stays_the_same_each_day(): void
    {
        $room = self::room(self::rooms(), 1);
        ScheduleRow::query()->create(['kind' => 'closed', 'resource_id' => $room->id, 'from_date' => '2027-02-10', 'until_date' => '2027-03-20']);
        // Each Monday, since long ago.
        ScheduleRow::query()->create(['kind' => 'closed', 'resource_id' => $room->id, 'from_date' => '2026-01-01', 'until_date' => '2027-04-01', 'weekdays' => [1]]);
        $first = $this->file($room)[0];
        $this->assertSame('20270210 20270321', $first);
        $this->travel(3)->days();
        $this->assertSame($first, $this->file($room)[0]);
    }

    public function test_times_that_overlap_are_one_and_those_that_touch_are_two(): void
    {
        $offer = self::consultation();
        $this->calendar($offer->resources[0], '20270317T090000Z 20270317T100000Z', '20270317T093000Z 20270317T110000Z', '20270317T110000Z 20270317T120000Z');
        $this->assertSame(['09:00 11:00', '11:00 12:00'], Occupancy::query()->orderBy('from_at')->get()->map(fn (Occupancy $place): string => "{$place->from_at->format('H:i')} {$place->until_at->format('H:i')}")->all());
    }

    public function test_a_stay_written_from_midnight_to_midnight_frees_the_nights_beside_it(): void
    {
        $rooms = self::rooms();
        $room = self::room($rooms, 1);
        $before = self::pay(self::take($rooms, '2027-06-22', 2, 2, ['resource' => $room->id]));
        $this->calendar($room, '20270624T000000 20270626T000000');
        $this->assertNull($before->refresh()->problem);
        self::take($rooms, '2027-06-26', 2, 2, ['resource' => $room->id]);
    }

    public function test_what_could_not_be_read_is_said(): void
    {
        $room = self::room(self::rooms(), 1);
        $calendar = $room->calendars()->create(['name' => 'Portal', 'address' => self::PORTAL]);
        $this->answer = str_replace("END:VEVENT\r\n", "RRULE:FREQ=HOURLY\r\nEND:VEVENT\r\n", self::portal('20270624 20270626'));
        Calendars::read($calendar);
        $this->assertSame([0, null, 'Some of its entries were not read, so their times are free here: 1 repeats in a way that is not read. Write those times under Closing days.'], [$calendar->busy, $calendar->error, $calendar->unread]);
    }

    public function test_an_answer_that_comes_after_the_calendar_was_deleted_changes_nothing(): void
    {
        $room = self::room(self::rooms(), 1);
        $calendar = $room->calendars()->create(['name' => 'Portal', 'address' => self::PORTAL]);
        $this->answer = self::portal('20270624 20270626');
        $busy = Calendars::look(self::PORTAL, $room);
        Calendar::query()->whereKey($calendar->id)->update(['address' => encrypt('https://other.example.com/', false)]);
        Calendars::apply($calendar, $busy);
        $this->assertSame(0, Occupancy::query()->count());
    }

    public function test_our_own_file_given_back_takes_nothing(): void
    {
        $rooms = self::rooms();
        $room = self::room($rooms, 1);
        $booking = self::pay(self::take($rooms, '2027-06-24', 2, 3, ['resource' => $room->id]));
        $this->answer = (string) $this->get(CalendarFile::address($room))->getContent();
        $calendar = $room->calendars()->create(['name' => 'Portal', 'address' => self::PORTAL]);
        Calendars::read($calendar);
        $this->assertSame([0, null, null], [$calendar->busy, $calendar->error, $booking->refresh()->problem]);
        // What a portal took is not in our file.
        $this->reads($calendar, '20270801 20270803');
        $this->assertSame(['20270624 20270627', '20271101 20280229'], $this->file($room));
    }

    public function test_the_calendar_of_the_panel_shows_it(): void
    {
        $rooms = self::rooms();
        $this->calendar(self::room($rooms, 1), '20270624 20270626');
        $this->signIn();
        $shown = $this->screen('/calendar?view=month&date=2027-06-01')['elsewhere'];
        $this->assertSame([['Portal', 'night', '2027-06-24', '2027-06-26', '/admin/booking/resources/'.self::room($rooms, 1)->id.'#calendars']], array_map(fn (array $one): array => [$one['name'], $one['unit'], $one['first_date'], $one['last_date'], $one['url']], $shown));
        $this->assertCount(1, $this->screen('/calendar?view=day&date=2027-06-25')['elsewhere']);
        $this->assertSame([], $this->screen('/calendar?view=month&date=2027-07-01')['elsewhere']);
        $this->assertSame([], $this->screen('/calendar?view=day&date=2027-06-26')['elsewhere']);

        $rossi = self::consultation()->resources[0];
        $this->calendar($rossi, '20270315 20270316', '20270317T093000Z 20270317T100000Z');
        $this->assertSame([['night', '2027-03-15', '2027-03-16', '00:00'], ['slot', '2027-03-17', '2027-03-18', '10:30']], array_map(fn (array $one): array => [$one['unit'], $one['first_date'], $one['last_date'], $one['starts']], $this->screen('/calendar?view=week&date=2027-03-15')['elsewhere']));
    }

    public function test_an_agent_reads_that_it_is_busy_elsewhere_and_never_an_address(): void
    {
        $rooms = self::rooms();
        $room = self::room($rooms, 1);
        $booking = self::pay(self::take($rooms, '2027-06-25', 2, 2, ['resource' => $room->id]));
        $this->calendar($room, '20270624 20270626');
        $secrets = ['SECRET', 'portal.example.com', substr(CalendarFile::address($room), -44, 40)];
        NarviServer::tool(CheckAvailability::class, ['offer' => $rooms->id, 'date' => '2027-06-24', 'people' => 2, 'units' => 2, 'resource' => $room->id])->assertHasNoErrors()
            ->assertSee(['"refusal":"full"', '"elsewhere":[{"resource":"Room 1","calendar":"Portal","from":"2027-06-24 15:00","until":"2027-06-26 12:00"}]'])->assertDontSee($secrets);
        NarviServer::tool(CheckAvailability::class, ['offer' => $rooms->id, 'date' => '2027-08-24', 'people' => 2])->assertSee('"elsewhere":[]');
        NarviServer::tool(GetBooking::class, ['id' => $booking->id])->assertHasNoErrors()->assertSee('clash')->assertDontSee($secrets);

        foreach ([[GetOffer::class, ['id' => $rooms->id]], [ListOffers::class, []], [ListBookings::class, []], [GetSetup::class, []]] as [$tool, $arguments]) {
            NarviServer::tool($tool, $arguments)->assertHasNoErrors()->assertDontSee($secrets);
        }
    }

    public function test_a_resource_with_calendars_can_be_deleted(): void
    {
        $free = BookingResource::query()->create(['name' => 'Spare']);
        $this->calendar($free, '20270624 20270626');
        $this->signIn(false);
        $this->delete(self::URL."/resources/$free->id")->assertForbidden();
        $this->assertSame(1, Calendar::query()->count());
        $this->signIn();
        $this->delete(self::URL."/resources/$free->id")->assertSessionHasNoErrors();
        $this->assertSame([0, 0], [Calendar::query()->count(), Occupancy::query()->count()]);
    }

    public function test_each_stay_is_as_long_as_the_longest_of_its_offers(): void
    {
        $rooms = self::rooms();
        $room = self::room($rooms, 1);
        $this->assertEquals([self::rome('2027-06-24 15:00'), self::rome('2027-06-26 12:00')], $room->stay('2027-06-24', '2027-06-26'));
        self::offer('early', ['unit' => 'night', 'check_in' => '14:00', 'check_out' => '11:00'], [], [])->resources()->attach($room->id, ['position' => 0]);
        $this->assertEquals([self::rome('2027-06-24 14:00'), self::rome('2027-06-26 12:00')], $room->refresh()->stay('2027-06-24', '2027-06-26'));
        $this->assertNull(self::consultation()->resources[0]->stay('2027-06-24', '2027-06-26'));
        $this->assertInstanceOf(CarbonImmutable::class, $room->stay('2027-06-24', '2027-06-25')[0] ?? null);
    }
}
