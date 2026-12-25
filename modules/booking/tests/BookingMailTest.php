<?php

namespace Narvi\Booking\Tests;

use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Narvi\Booking\Bookings;
use Narvi\Booking\Mails\Mail;
use Narvi\Booking\Payments\Refunds;
use Narvi\Booking\Reservations\Booking;
use Narvi\Booking\Reservations\Cancelling;
use Narvi\Booking\Reservations\Holds;
use Narvi\Booking\Reservations\Reservations;
use Narvi\Payments\SeenStatus;
use Narvi\Payments\Tests\PretendProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Mime\Email;

require_once __DIR__.'/SiteTestCase.php';

class BookingMailTest extends SiteTestCase
{
    /**
     * @return list<string> the kinds of all mails so far
     */
    private static function kinds(): array
    {
        return array_values(Mail::query()->orderBy('id')->pluck('kind')->all());
    }

    public function test_a_confirmed_booking_is_confirmed_by_mail_with_what_the_law_asks(): void
    {
        Bookings::save([...Bookings::settings(), 'emails_to' => 'bookings@example.com']);
        self::seller(['vat_note' => 'A note on VAT.']);
        $checkout = self::checkout(self::rooms(), '2027-06-24', 2, 2);
        $booking = $this->book($checkout, ['name' => '<img src=x>', 'note' => '<b>Late</b> [here](https://evil.example)', 'phone' => '+39 02 1']);
        // Nothing before the money is there.
        $this->assertSame([], $this->sent());
        self::pay($booking);
        [$toGuest, $toOwner] = $this->sent();

        $this->assertSame(['Anna@Example.com', 'desk@example.com', 'Booking B-1001 is confirmed'], [$toGuest->getTo()[0]->getAddress(), $toGuest->getReplyTo()[0]->getAddress(), $toGuest->getSubject()]);
        $text = (string) $toGuest->getTextBody();

        foreach ([
            'Double-room', 'Arrival: Thursday, June 24, 2027, from 15:00', 'Departure: Saturday, June 26, 2027, until 10:00', 'Local time (Europe/Rome)', '2 people', '1 night × €100.00 (24 Jun): €100.00', 'Total: €220.00',
            'of which VAT 10%: €20.00', 'Paid online: €66.00', 'To pay when you come: €154.00', 'A note on VAT.', 'Paid with: Pretend', 'https://example.com'.$booking->path(), 'Until Monday, June 21, 2027, 15:00, all', '50% of what',
            'After that, nothing comes back.', 'withdraw from the contract within 14 days', 'Rossi srl', '+39 011', 'IT123', 'not an invoice', 'desk@example.com',
        ] as $needed) {
            $this->assertStringContainsString($needed, $text);
        }

        // The conditions as they were, also when the page changes later.
        $this->assertSame([DB::table('booking_terms')->where('hash', $booking->terms_hash)->value('text')], array_map(fn ($file): string => $file->getBody(), $toGuest->getAttachments()));

        $this->assertSame('bookings@example.com', $toOwner->getTo()[0]->getAddress());
        $this->assertStringContainsString('[here](https://evil.example)', (string) $toOwner->getTextBody());
        $this->assertStringContainsString('&lt;img src=x&gt;', (string) $toOwner->getHtmlBody());
        $this->assertStringNotContainsString('<img', (string) $toOwner->getHtmlBody());
        $this->assertStringContainsString("https://example.com/admin/booking/bookings/$booking->id", (string) $toOwner->getTextBody());

        // The same news again, and the schedule again.
        $this->postJson('/shop/payments/pretend/messages', ['id' => 'm-1', 'payment' => $booking->payments()->firstOrFail()->id]);
        $this->assertSame([[], ['confirmation', 'own_booking']], [$this->sent(), self::kinds()]);
    }

    public function test_each_change_is_told_once_to_whom_it_concerns(): void
    {
        $rooms = self::rooms();
        $booking = self::pay(self::take($rooms, '2027-06-24', 2, 2));
        Reservations::move($booking, '2027-06-28');
        $this->sent();
        $this->assertSame(['confirmation', 'own_booking', 'moved'], self::kinds());

        Cancelling::cancel($booking->refresh(), isByVisitor: true);
        $texts = array_map(fn (Email $mail): string => (string) $mail->getTextBody(), $this->sent());
        $this->assertCount(2, $texts);
        $this->assertStringContainsString('We give €66.00 back to you.', $texts[0]);
        $this->assertStringContainsString('Arrival: Monday, June 28, 2027', $texts[0]);
        $this->assertStringContainsString('do it in the panel', $texts[1]);

        Refunds::make($booking->refresh(), 0, 6600, 'cancelled', null);
        $texts = array_map(fn (Email $mail): string => (string) $mail->getTextBody(), $this->sent());
        $this->assertCount(1, $texts);
        $this->assertStringContainsString('We gave €66.00 back to you.', $texts[0]);

        // Whoever gave up before paying knows it, and whoever never paid gets nothing.
        Mail::query()->delete();
        PretendProvider::$status = SeenStatus::Open;
        Cancelling::cancel(self::take($rooms, '2027-07-24', 2, 2), isByVisitor: true);
        self::take($rooms, '2027-07-24', 2, 2);
        $this->travel(1)->hours();
        Holds::run();
        $this->assertSame([], self::kinds());
    }

    public function test_what_a_person_writes_down_is_told_only_to_the_guest(): void
    {
        $rooms = self::rooms();
        self::take($rooms, '2027-06-24', 2, 2, ['isByHand' => true, 'provider' => null, 'email' => null]);
        $this->assertSame([], self::kinds());
        self::take($rooms, '2027-06-24', 2, 2, ['isByHand' => true, 'provider' => null]);
        $this->assertSame(['confirmation'], self::kinds());
        $this->sent();

        $asked = self::take($rooms, '2027-07-24', 2, 2, ['isByHand' => true, 'provider' => null, 'payUntil' => now()->addDays(3)]);
        [$mail] = $this->sent();
        $this->assertSame('Pay your booking at Rossi', $mail->getSubject());
        $this->assertStringContainsString('until Thursday, March 4, 2027, 11:00', (string) $mail->getTextBody());
        $this->assertStringContainsString('Pay now: https://example.com'.$asked->path(), (string) $mail->getTextBody());
        Cancelling::cancel($asked, isByVisitor: false);
        $this->assertStringContainsString('was cancelled', (string) $this->sent()[0]->getSubject());
    }

    public function test_money_that_came_too_late_is_told_to_both(): void
    {
        $rooms = self::rooms();
        $rooms->resources()->detach($rooms->resources->slice(1)->modelKeys());
        $late = self::take($rooms, '2027-06-24', 2, 2);
        $this->travel(46)->minutes();
        self::take($rooms, '2027-06-24', 2, 2);
        PretendProvider::$status = SeenStatus::Paid;
        self::pay($late);
        $this->assertSame(['no_place', 'own_problem'], self::kinds());
        $this->assertStringContainsString('We give €66.00 back to you.', (string) $this->sent()[0]->getTextBody());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function languages(): array
    {
        return ['English' => ['en', 'See or cancel the booking'], 'Italian' => ['it', 'Vedi o annulla la prenotazione'], 'one without words' => ['fr', 'See or cancel the booking']];
    }

    #[DataProvider('languages')]
    public function test_every_mail_is_written_in_the_language_of_the_booking(string $language, string $see): void
    {
        $booking = self::pay(self::take(self::rooms(), '2027-06-24', 2, 2, ['language' => 'en']));
        $booking->update(['language' => $language, 'to_give_back' => 100]);
        Mail::query()->delete();
        $data = ['refunded' => ['amount' => 1000, 'currency' => 'EUR'], 'moved' => ['from' => '2027-06-20T13:00:00Z'], 'bookings' => ['bookings' => [$booking->id]]];

        foreach (Mail::KINDS as $kind) {
            foreach ($kind === 'own_problem' ? array_diff(Booking::PROBLEMS, ['withdrawal']) : [null] as $problem) {
                Mail::add($kind, "$kind$problem", 'anna@example.com', $language, $booking, $problem === null ? $data[$kind] ?? null : ['problem' => $problem]);
            }
        }

        $messages = $this->sent();
        $this->assertCount(count(Mail::KINDS) - 2 + count(Booking::PROBLEMS), $messages);
        $all = '';

        foreach ($messages as $message) {
            $all .= $message->getSubject()."\n".$message->getTextBody()."\n";
            $this->assertStringNotContainsString('Anna', (string) $message->getSubject());
        }

        // Every word is there, and each value was filled in.
        $this->assertStringNotContainsString('booking::', $all);
        $this->assertSame([], preg_match_all('/(?<=\s):[a-z]+.{0,30}/u', $all, $found) > 0 ? $found[0] : []);
        $this->assertStringContainsString($see, $all);
    }

    public function test_both_languages_have_the_same_words(): void
    {
        $words = fn (string $language): array => array_keys(Arr::dot(require __DIR__."/../lang/$language/site.php"));
        $this->assertSame($words('en'), $words('it'));
        $values = fn (string $language): array => array_map(function (string $text): array {
            preg_match_all('/:[a-z]+/', $text, $found);
            sort($found[0]);

            return array_values(array_unique($found[0]));
        }, Arr::dot(require __DIR__."/../lang/$language/site.php"));
        $this->assertSame($values('en'), $values('it'));
    }

    public function test_the_panel_lists_the_mails_and_sends_one_again(): void
    {
        $booking = self::take(self::dinner(), '2027-03-02 20:00');
        $this->sent();
        $this->actingAs(User::factory()->create());
        $mail = Mail::query()->where('kind', 'confirmation')->sole();
        $this->get("/admin/booking/bookings/$booking->id")->assertInertia(fn ($page) => $page->has('mails', 2)->where('mails.0.kind', 'confirmation')->where('mails.0.status', 'sent'));
        $this->post("/admin/booking/bookings/$booking->id/mails/$mail->id/again")->assertSessionHasNoErrors();
        $this->assertCount(1, $this->sent());
    }
}
