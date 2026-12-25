<?php

namespace Narvi\Booking\Tests;

use App\Mcp\Servers\NarviServer;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Narvi\Booking\Mails\Mail;
use Narvi\Booking\Payments\Payments;
use Narvi\Booking\Reservations\Booking;
use Narvi\Booking\Reservations\BookingStatus;
use Narvi\Booking\Reservations\Cancelling;
use Narvi\Booking\Reservations\Holds;
use Narvi\Booking\Reservations\Occupancy;
use Narvi\Booking\Reservations\Requests;
use Narvi\Booking\Reservations\Tidy;
use Narvi\Booking\Tools\GetBooking;
use Narvi\Booking\Tools\ListBookings;
use Narvi\Core\Modules\Modules;
use Narvi\Payments\PaymentStatus;
use Symfony\Component\Mime\Email;

require_once __DIR__.'/SiteTestCase.php';

/**
 * Bookings that a visitor asks for, and that a person accepts first.
 */
class RequestsTest extends SiteTestCase
{
    /**
     * @return list<string>
     */
    private static function kinds(): array
    {
        return array_values(Mail::query()->orderBy('id')->pluck('kind')->all());
    }

    private function url(Booking $booking, string $below): string
    {
        return "/admin/booking/bookings/$booking->id/$below";
    }

    public function test_a_visitor_asks_and_pays_nothing_until_a_person_accepts(): void
    {
        $rooms = self::rooms(['by_request' => true]);
        $offer = $this->props('/book/double-room');
        $this->assertSame('You ask for it first, and a person answers within 2 days. Before that you pay nothing.', $offer['offer']['answer']);
        $checkout = $this->props(self::checkout($rooms, '2027-06-24', 2, 2));
        $this->assertSame([[], 'Send the request'], [$checkout['providers'], $checkout['words']['place']]);

        $this->send($this->form(self::checkout($rooms, '2027-06-24', 2, 2)))->assertSessionHasNoErrors()->assertRedirect(Booking::query()->sole()->path());
        $booking = Booking::query()->sole();
        $this->assertSame([BookingStatus::Requested, true, null, 6600, 'waiting', 0], [$booking->status, $booking->is_request, $booking->number, $booking->due_now, $booking->money(), $booking->payments()->count()]);
        $this->assertEquals(now()->addHours(48), $booking->hold_until);
        // The place is taken at once.
        $this->assertEquals($booking->hold_until, $booking->occupancies->sole()->expires_at);

        [$toGuest, $toOwner] = $this->sent();
        $this->assertSame(['requested', 'own_request'], self::kinds());
        $this->assertStringContainsString('It is not booked yet', (string) $toGuest->getTextBody());
        $this->assertStringContainsString('To pay once we accept: €66.00', (string) $toGuest->getTextBody());
        $this->assertSame('desk@example.com', $toOwner->getTo()[0]->getAddress());
        $this->assertStringContainsString("/admin/booking/bookings/$booking->id", (string) $toOwner->getTextBody());

        $page = $this->props($booking->path());
        $this->assertSame(['requested', null, 'Take this request back'], [$page['booking']['state'], $page['pay'], $page['words']['cancel']]);
        // Nobody pays what nobody accepted.
        $this->post($booking->path('/pay'), ['provider' => 'pretend'])->assertRedirect($booking->path());
        $this->assertSame(0, DB::table('booking_payments')->count());

        $this->actingAs(User::factory()->create());
        $this->post($this->url($booking, 'accept'), ['revision' => $booking->revision])->assertSessionHasErrors('pay_until');
        $this->post($this->url($booking, 'accept'), ['revision' => $booking->revision, 'pay_until' => '2027-03-03'])->assertSessionHasNoErrors();
        $booking->refresh();
        $this->assertSame([BookingStatus::Pending, ['placed', 'accepted', 'pending']], [$booking->status, self::story($booking)]);
        $this->assertEquals(self::rome('2027-03-04 00:00'), $booking->hold_until);
        $this->assertEquals($booking->hold_until, $booking->occupancies()->sole()->expires_at);
        [$mail] = $this->sent();
        $this->assertSame('Pay your booking at Rossi', $mail->getSubject());
        $this->assertStringContainsString('We accepted your request.', (string) $mail->getTextBody());

        // The same visitor chooses something else in the same browser: what a person accepted stays.
        $this->props(self::checkout($rooms, '2027-07-24', 2, 2));
        $this->book(self::checkout($rooms, '2027-07-24', 2, 2));
        $this->assertSame(BookingStatus::Pending, $booking->refresh()->status);

        $this->post($booking->path('/pay'), ['provider' => 'pretend'])->assertSessionHasNoErrors();
        $booking = self::pay($booking);
        $this->assertSame([BookingStatus::Confirmed, 1001, 6600, null], [$booking->status, $booking->number, $booking->paid_total, $booking->problem]);
        $this->assertNull($booking->occupancies()->sole()->expires_at);
    }

    public function test_what_is_paid_on_arrival_is_booked_with_the_yes(): void
    {
        $booking = $this->book(self::checkout(self::dinner(['by_request' => true]), '2027-03-02 20:00'));
        $this->assertSame(BookingStatus::Requested, $booking->status);
        // What it was measured with is not kept: nothing will be bought.
        $this->assertNull($booking->visit);
        $this->sent();
        Requests::accept($booking);
        $booking->refresh();
        $this->assertSame([BookingStatus::Confirmed, 1001], [$booking->status, $booking->number]);
        $this->assertNull($booking->occupancies()->sole()->expires_at);
        // Whoever accepted it knows it.
        $this->assertSame(['requested', 'own_request', 'confirmation'], self::kinds());
        $this->assertStringContainsString('We accepted your request.', (string) $this->sent()[0]->getTextBody());
        $this->assertRefused('ended', fn () => Requests::accept($booking));
        $this->assertRefused('ended', fn () => Requests::refuse($booking, 'No.'));
    }

    public function test_a_person_refuses_with_a_reason_that_only_the_guest_reads(): void
    {
        $dinner = self::dinner(['by_request' => true]);
        $booking = self::take($dinner, '2027-03-02 20:00');
        $this->sent();
        $this->actingAs(User::factory()->create());
        $this->post($this->url($booking, 'refuse'), ['revision' => $booking->revision])->assertSessionHasErrors('reason');
        $this->post($this->url($booking, 'refuse'), ['revision' => $booking->revision - 1, 'reason' => 'We paint the room.'])->assertSessionHasErrors('revision');
        $this->post($this->url($booking, 'refuse'), ['revision' => $booking->revision, 'reason' => 'We paint the room.'])->assertSessionHasNoErrors();
        $booking->refresh();
        $this->assertSame([BookingStatus::Refused, 'We paint the room.', 0, 'none'], [$booking->status, $booking->refusal, $booking->occupancies()->count(), $booking->money()]);
        $this->assertNotNull($booking->ended_at);
        $this->assertNotSame('We paint the room.', DB::table('booking_bookings')->value('refusal'));
        $this->assertStringContainsString('We paint the room.', (string) $this->sent()[0]->getTextBody());
        $page = $this->props($booking->path());
        $this->assertSame(['refused', 'We paint the room.', null], [$page['booking']['state'], $page['booking']['refusal'], $page['cancel']]);
        $this->get("/admin/booking/bookings/$booking->id")->assertInertia(fn ($page) => $page->where('booking.refusal', 'We paint the room.'));

        NarviServer::tool(GetBooking::class, ['id' => $booking->id])->assertSee('"status":"refused"')->assertDontSee('We paint');
        $booking->anonymise();
        $this->assertNull($booking->refresh()->refusal);
        // It goes like one that nobody paid.
        $this->travel(31)->days();
        Tidy::run();
        $this->assertSame(0, Booking::query()->count());
    }

    public function test_without_an_answer_it_ends_by_itself_and_never_after_the_start(): void
    {
        $dinner = self::dinner(['by_request' => true, 'answer_hours' => 72]);
        // It begins in 33 hours.
        $booking = self::take($dinner, '2027-03-02 20:00');
        $this->assertEquals($booking->starts_at, $booking->hold_until);
        $dinner->update(['answer_hours' => 5]);
        $soon = self::take($dinner, '2027-03-02 20:00');
        $this->sent();
        Holds::run();
        $this->assertSame(BookingStatus::Requested, $soon->refresh()->status);

        $this->travel(5)->hours();
        // Before the schedule runs nobody can answer any more, and nobody is told to wait.
        $this->assertRefused('ended', fn () => Requests::accept($soon));
        $this->assertSame('unanswered', $this->props($soon->path())['booking']['state']);
        Holds::run();
        $this->assertSame([BookingStatus::Expired, true, 0], [$soon->refresh()->status, $soon->isUnanswered(), $soon->occupancies()->count()]);
        $this->assertSame(['Your request at Rossi has ended'], array_map(fn (Email $mail): ?string => $mail->getSubject(), $this->sent()));
        $this->assertSame(BookingStatus::Requested, $booking->refresh()->status);
    }

    public function test_a_receipt_that_was_late_does_not_go_after_the_answer(): void
    {
        $rooms = self::rooms(['by_request' => true]);
        $booking = self::take($rooms, '2027-06-24', 2, 2);
        $this->assertSame(['requested', 'own_request'], self::kinds());
        Requests::accept($booking, now()->addDays(3));
        [$mail] = $all = $this->sent();
        $this->assertCount(1, $all);
        $this->assertStringContainsString('until Thursday, March 4, 2027', (string) $mail->getTextBody());
        $this->assertSame(['pay'], self::kinds());
    }

    public function test_an_accepted_one_that_nobody_paid_ends_and_says_so(): void
    {
        $booking = self::take(self::rooms(['by_request' => true]), '2027-06-24', 2, 2);
        $this->assertRefused('payment', fn () => Requests::accept($booking));
        Requests::accept($booking, now()->addDay());
        $this->sent();
        $this->travel(25)->hours();
        Holds::run();
        $this->assertSame([BookingStatus::Expired, false], [$booking->refresh()->status, $booking->isUnanswered()]);
        $this->assertSame('unpaid', array_last(self::kinds()));
        $this->assertStringContainsString('Nothing was charged', (string) $this->sent()[0]->getTextBody());
        $this->assertSame('expired', $this->props($booking->path())['booking']['state']);
    }

    public function test_nobody_reads_that_nothing_was_charged_while_that_is_not_known(): void
    {
        foreach ([['status' => PaymentStatus::Review], ['status' => PaymentStatus::Expired, 'check_at' => now()->addDays(3)]] as $index => $state) {
            $booking = self::take(self::rooms(['by_request' => true, 'slug' => "room-$index", 'code' => "room-$index"]), '2027-06-24', 2, 2, ['email' => "anna$index@example.com"]);
            Requests::accept($booking, now()->addDay());
            Payments::add($booking->refresh(), 'pretend')->update($state);
            $this->sent();
            $this->travel(25)->hours();
            Holds::run();
            $this->assertSame(BookingStatus::Expired, $booking->refresh()->status);
            $text = (string) $this->sent()[0]->getTextBody();
            $this->assertStringContainsString('If you paid, we look at it', $text);
            $this->assertStringNotContainsString('Nothing was charged', $text);
            $this->assertSame('review', $this->props($booking->path())['booking']['state']);
        }
    }

    public function test_a_request_that_was_taken_back_was_never_a_booking(): void
    {
        $dinner = self::dinner(['by_request' => true]);
        $booking = $this->book(self::checkout($dinner, '2027-03-02 20:00'));
        $this->sent();
        $this->post($booking->path('/cancel'), ['back' => '0'])->assertSessionHasNoErrors();
        [$mail] = $this->sent();
        $this->assertSame('You took your request at Rossi back', $mail->getSubject());
        $this->assertStringContainsString('Nothing was booked or charged', (string) $mail->getTextBody());
        $page = $this->props($booking->path())['booking'];
        $this->assertSame(['taken_back', 'You took your request back. Nothing was booked or charged.'], [$page['state'], $page['stateText']]);

        // One that a person of the site ended was not.
        $other = self::take($dinner, '2027-03-03 20:00');
        Cancelling::cancel($other, isByVisitor: false, userId: User::factory()->create()->id);
        $this->assertSame('cancelled', $this->props($other->path())['booking']['state']);
    }

    public function test_a_visitor_takes_a_request_back_and_does_not_lose_it_to_another_one(): void
    {
        $dinner = self::dinner(['by_request' => true]);
        $first = $this->book(self::checkout($dinner, '2027-03-02 20:00'));
        $second = $this->book(self::checkout($dinner, '2027-03-03 20:00'));
        $this->assertSame([BookingStatus::Requested, BookingStatus::Requested], [$first->refresh()->status, $second->status]);
        $this->post($first->path('/cancel'), ['back' => '0'])->assertSessionHasNoErrors();
        $this->assertSame([BookingStatus::Cancelled, 0], [$first->refresh()->status, $first->occupancies()->count()]);

        // As with those that wait for a payment, three of one email at most.
        $asks = fn (string $when): Booking => self::take($dinner, $when, values: ['email' => 'anna@example.com']);
        $asks('2027-03-04 20:00');
        $asks('2027-03-05 20:00');
        $this->assertRefused('many', fn () => $asks('2027-03-06 20:00'));
    }

    public function test_a_person_needs_no_answer_and_the_panel_counts_who_waits(): void
    {
        $dinner = self::dinner(['by_request' => true]);
        $byHand = self::take($dinner, '2027-03-02 20:00', values: ['isByHand' => true]);
        $this->assertSame([BookingStatus::Confirmed, false], [$byHand->status, $byHand->is_request]);
        $asked = self::take($dinner, '2027-03-02 20:00');
        $over = self::take($dinner, '2027-03-02 19:00');
        $over->update(['hold_until' => now()->subMinute()]);

        $this->actingAs(User::factory()->create());
        $this->get('/admin/booking/bookings?state=requests')->assertInertia(fn ($page) => $page->where('requests', 1)->has('bookings.data', 1)->where('bookings.data.0.id', $asked->id));
        $menu = collect(app(Modules::class)->menu(fn (): bool => true, true));
        $this->assertSame(1, $menu->firstWhere('href', '/admin/booking/bookings')['waiting']);
        // It can be neither moved nor assigned before the answer.
        $this->get("/admin/booking/bookings/$asked->id")->assertInertia(fn ($page) => $page->where('trial', null)->where('resources', []));
        NarviServer::tool(ListBookings::class, ['state' => 'requests'])->assertSee(['"status":"requested"', '"total":1'])->assertDontSee('Anna');
        Cancelling::cancel($asked, isByVisitor: true);
        $this->assertSame(1, Occupancy::query()->where(fn ($query) => $query->whereNull('expires_at'))->count());
    }

    public function test_an_administrator_sets_it_with_the_prices(): void
    {
        $dinner = self::dinner();
        $terms = ['payment' => 'arrival', 'withdrawal' => false, 'cancellation' => [], 'prices' => [['amount' => 0, 'per' => 'booking']], 'by_request' => true, 'answer_hours' => 24];
        $path = "/admin/booking/offers/$dinner->id/terms";
        $this->actingAs(User::factory()->create())->put($path, [...$terms, 'revision' => 1])->assertForbidden();
        $this->actingAs(User::factory()->admin()->create());
        $this->put($path, [...$terms, 'revision' => 1, 'answer_hours' => 0])->assertSessionHasErrors('answer_hours');
        $this->put($path, [...$terms, 'revision' => 1])->assertSessionHasNoErrors();
        $this->assertSame([true, 24], [$dinner->refresh()->by_request, $dinner->answer_hours]);
        // What the form shown before did not say, the visitor looks at again.
        $form = $this->form(self::checkout($dinner, '2027-03-02 20:00'));
        $dinner->update(['by_request' => false]);
        $this->send($form)->assertSessionHasErrors('form');
        $this->assertSame(0, Booking::query()->count());
    }
}
