<?php

namespace Narvi\Booking\Tests;

use App\Models\Integration;
use App\Models\Page;
use App\Models\User;
use App\Site;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Narvi\Booking\Bookings;
use Narvi\Booking\Offers\BookingResource;
use Narvi\Booking\Offers\Offer;
use Narvi\Booking\Payments\Payments;
use Narvi\Booking\Reservations\Booking;
use Narvi\Booking\Reservations\BookingStatus;
use Narvi\Booking\Reservations\Cancelling;
use Narvi\Booking\Reservations\Holds;
use Narvi\Booking\Site\BookController;
use Narvi\Payments\PaymentStatus;
use Narvi\Payments\SeenStatus;
use Narvi\Payments\Tests\PretendProvider;

require_once __DIR__.'/SiteTestCase.php';

class BookingSiteTest extends SiteTestCase
{
    public function test_without_an_offer_the_addresses_are_of_the_pages_of_the_site(): void
    {
        Page::factory()->create(['title' => 'Our own page', 'path' => '/book']);
        $this->get('/book')->assertInertia(fn ($page) => $page->component('site/page'));
        $this->get('/booking/checkout')->assertNotFound();
        $this->get('/booking/find')->assertNotFound();

        $offer = self::dinner();
        $this->get('/book')->assertInertia(fn ($page) => $page->component('modules/booking/site/offers')->has('offers', 1));
        $this->get('/book/dinner')->assertInertia(fn ($page) => $page->component('modules/booking/site/offer')->has('free'));
        $this->get('/book/lunch')->assertNotFound();
        $this->get('/de/book')->assertNotFound();

        // It stays there while nobody can book, and says so.
        self::seller(['seller' => ['name' => null]]);
        $this->get('/book/dinner')->assertInertia(fn ($page) => $page->where('free', null));
        $this->get(self::checkout($offer, '2027-03-02 20:00'))->assertNotFound();
    }

    public function test_a_former_address_of_an_offer_leads_to_the_present_one(): void
    {
        self::dinner(['slug' => 'supper', 'former_slugs' => ['dinner']]);
        $this->get('/book/dinner?people=3')->assertStatus(301)->assertRedirect('/book/supper?people=3');
    }

    public function test_the_month_shows_what_is_free_and_never_why_a_day_is_not(): void
    {
        $dinner = self::dinner();
        $props = $this->props('/book/dinner?people=2&month=2027-03');
        // The clock is on Monday the first at 11 in Rome, and there is no dinner on Mondays.
        $free = array_column(array_filter($props['free']['days'], fn (array $day): bool => $day['href'] !== null), 'number');
        $this->assertSame([2, 3, 4, 5, 6, 7, 9], array_slice($free, 0, 7));
        $this->assertSame(['March 2027', null, 0], [$props['free']['title'], $props['free']['previous'], $props['free']['before']]);
        $this->assertSame(['number', 'name', 'href', 'isChosen'], array_keys($props['free']['days'][0]));

        // All four tables for two.
        foreach (range(1, 4) as $table) {
            self::take($dinner, '2027-03-02 20:00', 2);
        }

        $starts = $this->props('/book/dinner?people=2&date=2027-03-02')['free']['chosen']['starts'];
        $this->assertSame(['19:00', null, null], [self::take($dinner, '2027-03-03 19:00', 2)->starts_local, $starts[0] ?? null, $this->props('/book/dinner?date=2027-03-08')['free']['chosen']['starts'][0] ?? null]);
        $this->get('/book/dinner?month=1999-01&people=99&units=x&date=2027-02-31')->assertInertia(fn ($page) => $page->where('free.title', 'March 2027')->where('question.people', 2)->where('question.date', null));
        $this->get('/book/dinner?month=2090-01')->assertInertia(fn ($page) => $page->where('free.next', null));
    }

    public function test_the_list_shows_only_what_is_free_with_its_price(): void
    {
        self::rooms();
        $this->travelTo('2027-06-01 10:00:00');
        self::tour();
        $this->assertSame(['From €100.00 a night', 'From €22.00 a person'], array_column($this->props('/book')['offers'], 'price'));

        $found = $this->props('/book?from=2027-06-25&until=2027-06-27&people=2')['offers'];
        $this->assertSame([['Double-room', '€240.00'], ['Walking-tour', '€50.00']], array_map(fn (array $offer): array => [$offer['title'], $offer['price']], $found));
        $this->assertSame('/book/double-room?people=2&units=2&date=2027-06-25#times', $found[0]['href']);
        $this->assertSame(['Double-room'], array_column($this->props('/book?from=2027-06-21&until=2027-06-23&people=2')['offers'], 'title'));
        $this->get('/book?from=2027-06-25&until=2027-06-20')->assertInertia(fn ($page) => $page->where('isSearch', false)->has('problem'));
    }

    public function test_places_left_are_said_only_where_a_party_sits_with_others(): void
    {
        $this->travelTo('2027-06-01 10:00:00');
        self::take(self::tour(), '2027-06-26 10:00', 6);
        self::dinner();
        $this->assertSame('14 places left', $this->props('/book/walking-tour?date=2027-06-26')['free']['chosen']['starts'][0]['left']);
        $this->assertNull($this->props('/book/dinner?date=2027-06-26')['free']['chosen']['starts'][0]['left']);
    }

    public function test_what_is_paid_on_arrival_is_confirmed_at_once(): void
    {
        $consultation = self::consultation(['withdrawal' => true]);
        $checkout = self::checkout($consultation, '2027-03-03 09:00', 1);
        $this->look($checkout)->assertHeader('Cache-Control', 'no-store, private')->assertHeader('X-Robots-Tag', 'noindex')->assertInertia(fn ($page) => $page->component('modules/booking/site/checkout')
            ->where('amounts.total', '€80.00')->where('amounts.now', null)->where('amounts.rest', '€80.00')->where('providers', [])->where('words.place', 'Book with obligation to pay')->where('booking.resource', 'Rossi')
            ->where('booking.when.0', 'Wednesday, March 3, 2027, 09:00 to 09:45')->where('booking.when.1', 'Local time (Europe/Rome)')->has('pages', 3)->has('begin')->where('isTest', false));

        // It begins within the days in which one can withdraw, so the visitor asks for that.
        $this->send(array_diff_key($this->form($checkout), ['begin' => 0]))->assertSessionHasErrors('begin')->assertRedirect('/booking/checkout');
        $this->send($this->form($checkout, ['accept' => null, 'email' => 'anna', 'name' => '']))->assertSessionHasErrors(['accept', 'email', 'name']);
        $this->assertSame(0, Booking::query()->count());

        $this->send($this->form($checkout, ['note' => 'About VAT.', 'phone' => '+39 02']))->assertRedirect('/booking/thanks');
        $booking = Booking::query()->sole();
        $this->assertSame([BookingStatus::Confirmed, 'site', 'arrival', 8000, 0, 'Anna Rossi', 'About VAT.', false], [$booking->status, $booking->source, $booking->payment, $booking->total, $booking->paid_total, $booking->name, $booking->note, $booking->is_test]);
        $terms = (string) DB::table('booking_terms')->where('hash', $booking->terms_hash)->value('text');
        $this->assertSame(3, substr_count("\n$terms", "\n# "));
        $this->assertStringContainsString('I ask that the service begins before', $terms);
        $this->assertSame([], PretendProvider::$calls);

        $this->get('/booking/thanks')->assertInertia(fn ($page) => $page->where('number', 'Its number is B-1001.')->where('event', ['name' => 'form_sent', 'fields' => ['form' => '/booking/checkout'], 'id' => 'B-1001']));
        $this->assertStringNotContainsString($booking->secret, (string) $this->get('/booking/thanks')->getContent());
        $this->assertStringNotContainsString('Rossi', json_encode(array_diff_key($this->props('/booking/thanks'), ['header' => 0, 'footer' => 0, 'title' => 0, 'name' => 0])) ?: '');
        $this->get('/booking/thanks/booking')->assertRedirect($booking->path());
        $this->someoneElse();
        $this->get('/booking/thanks')->assertRedirect('/');
        $this->get('/booking/thanks/booking')->assertRedirect('/');
    }

    public function test_a_deposit_is_paid_and_only_the_server_says_that_it_was(): void
    {
        $rooms = self::rooms();
        $checkout = self::checkout($rooms, '2027-06-24', 2, 2);
        $this->look($checkout)->assertInertia(fn ($page) => $page->where('amounts.total', '€220.00')->where('amounts.now', '€66.00')->where('amounts.rest', '€154.00')->where('amounts.vat', 'of which VAT 10%: €20.00')
            ->where('amounts.lines.0.text', '1 night × €100.00 (24 Jun)')->where('rules.lines.0', 'Until Monday, June 21, 2027, 15:00, all that you paid online comes back: €66.00.')
            ->where('providers', [['name' => 'pretend', 'label' => 'Pretend']])->where('begin', null));

        $this->send($this->form($checkout))->assertRedirectContains('https://pay.example.com/');
        $booking = Booking::query()->sole();
        $this->assertSame([BookingStatus::Pending, 6600], [$booking->status, $booking->due_now]);

        // Whoever comes back paid nothing until the provider says so.
        $this->get($booking->path('/return?paid=1&status=succeeded'))->assertRedirect($booking->path());
        $this->get($booking->path())->assertInertia(fn ($page) => $page->where('booking.state', 'waiting')->where('booking.isWaiting', true)->where('pay', null)->where('cancel', null));
        $this->assertSame(BookingStatus::Pending, $booking->refresh()->status);
        $this->get('/booking/thanks')->assertRedirect('/');

        PretendProvider::$status = SeenStatus::Paid;
        $this->travel(6)->seconds();
        $this->get($booking->path())->assertRedirect('/booking/thanks');
        $this->assertSame([BookingStatus::Confirmed, 6600, 1001], [$booking->refresh()->status, $booking->paid_total, $booking->number]);
        $this->get('/booking/thanks')->assertInertia(fn ($page) => $page->where('event.name', 'purchase')->where('event.fields', ['order' => 'B-1001', 'items' => [['sku' => 'double-room', 'quantity' => 1, 'value' => 22000]], 'value' => 22000, 'currency' => 'EUR']));

        // The browser was closed since.
        $this->someoneElse();
        $this->get($booking->path())->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertHeader('Referrer-Policy', 'strict-origin')->assertInertia(fn ($page) => $page->where('booking.state', 'confirmed')->where('booking.number', 'Booking B-1001')
            ->where('booking.amounts.rows', [['name' => 'Paid online', 'amount' => '€66.00'], ['name' => 'To pay when you come', 'amount' => '€154.00']])->where('cancel.back', 6600)->missing('measurement'));
    }

    public function test_the_whole_price_is_paid_at_once(): void
    {
        $this->travelTo('2027-06-01 10:00:00');
        $booking = $this->book(self::checkout(self::tour(), '2027-06-26 10:00', 5));
        $this->assertSame(['full', 11000, 11000], [$booking->payment, $booking->total, $booking->due_now]);
        self::pay($booking);
        $this->assertSame('paid', $booking->refresh()->money());
    }

    public function test_nothing_of_the_price_the_time_or_the_people_in_the_form_is_believed(): void
    {
        $this->travelTo('2027-06-01 10:00:00');
        $tour = self::tour();
        $form = $this->form(self::checkout($tour, '2027-06-26 10:00', 2));

        // Prices are not even read.
        $this->send([...$form, 'total' => '1', 'due' => '1', 'amount' => '1', 'price' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(5000, Booking::query()->sole()->total);
        $this->someoneElse();

        foreach ([
            // Not what the page showed.
            [['people' => '5'], 'Something changed'], [['when' => '2027-07-03T08:00:00Z'], 'Something changed'], [['seen' => 'other'], 'Something changed'],
            [['people' => '7'], 'so many people'], [['people' => '-1'], 'so many people'], [['units' => '9'], 'this length'],
            // A minute later, on a Sunday, at a local time, in the past and too far ahead.
            [['when' => '2027-06-26T08:01:00Z'], 'Nothing begins'], [['when' => '2027-06-27T08:00:00Z'], 'Nothing begins'], [['when' => '10:00'], 'Nothing begins'], [['when' => '2027-05-29T08:00:00Z'], 'too late'],
            [['resource' => (string) $tour->resources->sole()->id], 'any more'], [['offer' => 'other'], 'any more'],
        ] as [$values, $says]) {
            // The tries of a minute are counted.
            $this->travel(61)->seconds();
            $response = $this->send([...$form, 'form_key' => str_repeat('b', 40), ...$values])->assertSessionHasErrors('form')->assertRedirect();
            $this->assertStringContainsString($says, session('errors')->first('form'), json_encode($values) ?: '');
            $this->assertStringNotContainsString('pay.example.com', (string) $response->headers->get('Location'));
        }

        $this->send([...$form, 'form_key' => str_repeat('c', 40), 'provider' => 'stripe'])->assertSessionHasErrors('provider');
        $this->send([...$form, 'form_key' => str_repeat('c', 40), 'provider' => null])->assertSessionHasErrors('provider');
        $this->send([...$form, 'form_key' => 'short'])->assertSessionHasErrors('form_key');
        $this->assertSame(1, Booking::query()->count());
    }

    public function test_a_page_that_is_no_longer_true_is_looked_at_again(): void
    {
        $this->travelTo('2027-06-01 10:00:00');
        $tour = self::tour();
        $checkout = self::checkout($tour, '2027-06-26 10:00', 2);
        $form = $this->form($checkout);
        $tour->prices()->update(['amount' => 3000]);

        $this->send($form)->assertRedirect('/booking/checkout')->assertSessionHasErrors(['form' => 'Something changed since you looked. Check the time, the price and the conditions, then book again.']);
        $this->assertSame(0, Booking::query()->count());
        $this->assertSame(6000, $this->book($checkout)->total);
    }

    public function test_a_double_click_books_once(): void
    {
        $rooms = self::rooms();
        $form = $this->form(self::checkout($rooms, '2027-06-24', 2, 2));
        $first = $this->send($form)->headers->get('Location');
        $this->assertSame($first, $this->send($form)->headers->get('Location'));
        $this->assertSame([1, 1], [Booking::query()->count(), DB::table('booking_payments')->count()]);

        // The same for what needs no payment, and also after it was confirmed.
        $form = $this->form(self::checkout(self::dinner(), '2027-03-02 20:00'));
        $this->send($form)->assertRedirect('/booking/thanks');
        $this->send($form)->assertRedirect('/booking/thanks');
        $this->assertSame(1, Booking::query()->where('title', 'Dinner')->count());
    }

    public function test_whoever_chooses_again_keeps_no_place_from_themselves(): void
    {
        $rooms = self::rooms();
        $rooms->resources()->detach(BookingResource::query()->where('name', '!=', 'Room 1')->pluck('id')->all());
        $checkout = self::checkout($rooms->refresh(), '2027-06-24', 2, 2);
        $first = $this->book($checkout);

        // Back from the page of the provider: the only room is theirs.
        $this->assertCount(1, $this->props('/book/double-room?units=2&people=2&date=2027-06-24')['free']['chosen']['starts']);
        $second = $this->book($checkout);
        $this->assertSame([BookingStatus::Cancelled, BookingStatus::Pending], [$first->refresh()->status, $second->status]);

        $this->someoneElse();
        $this->assertSame([], $this->props('/book/double-room?units=2&people=2&date=2027-06-24')['free']['chosen']['starts']);
        $this->look($checkout)->assertRedirect('/book/double-room?people=2&units=2&date=2027-06-24')->assertSessionHasErrors('form');
    }

    public function test_an_expired_booking_is_paid_late_through_the_message_when_its_place_is_free(): void
    {
        $rooms = self::rooms();
        $rooms->resources()->detach(BookingResource::query()->where('name', '!=', 'Room 1')->pluck('id')->all());
        $checkout = self::checkout($rooms->refresh(), '2027-06-24', 2, 2);
        $first = $this->book($checkout);
        $this->travel(46)->minutes();
        Holds::run();
        $this->get($first->path())->assertInertia(fn ($page) => $page->where('booking.state', 'expired')->where('pay', null)->where('cancel', null));

        PretendProvider::$status = SeenStatus::Paid;
        $this->postJson('/shop/payments/pretend/messages', ['id' => 'm-1', 'payment' => $first->payments()->firstOrFail()->id])->assertOk();
        $this->assertSame(BookingStatus::Confirmed, $first->refresh()->status);

        // The next one comes too late, and somebody else has the room.
        $this->someoneElse();
        PretendProvider::$status = SeenStatus::Open;
        $late = $this->book(self::checkout($rooms, '2027-07-10', 2, 2));
        $this->travel(46)->minutes();
        Holds::run();
        self::take($rooms, '2027-07-10', 2, 2);
        PretendProvider::$status = SeenStatus::Paid;
        $this->postJson('/shop/payments/pretend/messages', ['id' => 'm-2', 'payment' => $late->payments()->firstOrFail()->id])->assertOk();
        $this->get($late->path())->assertInertia(fn ($page) => $page->where('booking.state', 'no_place')->where('booking.amounts.rows.1.name', 'We give back'));
    }

    public function test_a_payment_that_did_not_go_through_is_tried_again(): void
    {
        PretendProvider::$refuses = true;
        $form = $this->form(self::checkout(self::rooms(), '2027-06-24', 2, 2));
        $location = (string) $this->send($form)->headers->get('Location');
        $booking = Booking::query()->sole();
        $this->assertSame($booking->path(), $location);
        $this->get($location)->assertInertia(fn ($page) => $page->where('booking.state', 'failed')->where('pay', $booking->path('/pay')));

        PretendProvider::$refuses = false;
        $this->post($booking->path('/pay'), ['provider' => 'other'])->assertRedirect($booking->path())->assertSessionHasErrors('form');
        $this->post($booking->path('/pay'), ['provider' => 'pretend'])->assertRedirectContains('https://pay.example.com/');
        $this->assertSame([PaymentStatus::Open, PaymentStatus::Failed], $booking->payments()->get()->pluck('status')->all());
    }

    public function test_a_booking_that_a_person_made_is_paid_also_while_nobody_can_book(): void
    {
        $rooms = self::rooms();
        $booking = self::take($rooms, '2027-06-24', 2, 2, ['isByHand' => true, 'provider' => null, 'payUntil' => now()->addDays(3)]);
        $rooms->update(['published_at' => null]);
        $this->get('/book/double-room')->assertNotFound();
        $this->get($booking->path())->assertInertia(fn ($page) => $page->where('booking.state', 'pending')->where('booking.stateText', 'This booking is not paid yet. We hold the place until Thursday, March 4, 2027, 11:00.')->has('providers', 1));
        $this->post($booking->path('/pay'), ['provider' => 'pretend'])->assertRedirectContains('https://pay.example.com/');
        self::pay($booking);
        $this->assertSame(BookingStatus::Confirmed, $booking->refresh()->status);
    }

    public function test_a_wrong_or_old_secret_finds_nothing(): void
    {
        $booking = self::pay(self::take(self::rooms(), '2027-06-24', 2, 2));
        $wrong = '/booking/reservations/'.str_repeat('a', 48);

        foreach (['', '/return'] as $below) {
            $this->get($wrong.$below)->assertNotFound();
        }

        foreach (['/pay', '/cancel', '/withdraw', '/withdraw/confirm'] as $below) {
            $this->post($wrong.$below)->assertNotFound();
        }

        $this->get('/booking/reservations/short')->assertNotFound();
        $old = $booking->path();
        $booking->anonymise();
        $this->get($old)->assertNotFound();
        // Nobody finds one by its number.
        $this->get('/booking/reservations/B-1001')->assertNotFound();
    }

    public function test_whoever_booked_cancels_and_sees_what_comes_back(): void
    {
        $rooms = self::rooms();
        $booking = self::pay(self::take($rooms, '2027-06-24', 2, 2));
        $this->travelTo('2027-06-22 10:00:00');
        $this->get($booking->path())->assertInertia(fn ($page) => $page->where('cancel.back', 3300)->where('cancel.text', 'If you cancel now, €33.00 comes back to you. A person sends it, so it can take some days.'));

        // The page was opened before the last step passed, or somebody typed what they would like.
        foreach (['6600', '', null] as $back) {
            $this->post($booking->path('/cancel'), ['back' => $back])->assertRedirect($booking->path())->assertSessionHasErrors('form');
        }

        $this->assertSame(BookingStatus::Confirmed, $booking->refresh()->status);
        $this->post($booking->path('/cancel'), ['back' => '3300'])->assertSessionHasNoErrors();
        $this->assertSame([BookingStatus::Cancelled, 3300, 0, 0], [$booking->refresh()->status, $booking->to_give_back, $booking->refunds()->count(), $booking->occupancies()->count()]);
        $this->assertNotContains('refund', PretendProvider::$calls);
        $this->post($booking->path('/cancel'), ['back' => '3300'])->assertSessionHasErrors('form');
        $this->get($booking->path())->assertInertia(fn ($page) => $page->where('booking.state', 'cancelled')->where('cancel', null)->where('rules', null));

        $begun = self::pay(self::take($rooms, '2027-06-25', 2, 2));
        $this->travelTo('2027-06-26 10:00:00');
        $this->get($begun->path())->assertInertia(fn ($page) => $page->where('cancel', null));
        $this->post($begun->path('/cancel'), ['back' => '0'])->assertSessionHasErrors('form');
    }

    public function test_one_that_waits_for_its_payment_is_given_up(): void
    {
        $booking = $this->book(self::checkout(self::rooms(), '2027-06-24', 2, 2));
        $this->get($booking->path())->assertInertia(fn ($page) => $page->where('booking.state', 'pending')->where('cancel.text', 'Nothing was charged. Somebody else can take the place at once.'));

        // Paid on the page of the provider just before.
        PretendProvider::$isUsed = true;
        $this->post($booking->path('/cancel'), ['back' => '0'])->assertSessionHasErrors('form');
        $this->assertSame(BookingStatus::Confirmed, $booking->refresh()->status);

        [PretendProvider::$isUsed, PretendProvider::$status] = [false, SeenStatus::Open];
        $other = $this->book(self::checkout(Offer::query()->sole(), '2027-06-24', 2, 2));
        $this->post($other->path('/cancel'), ['back' => '0'])->assertSessionHasNoErrors();
        $this->assertSame(BookingStatus::Cancelled, $other->refresh()->status);
    }

    public function test_a_withdrawal_takes_two_steps_and_a_person_does_the_rest(): void
    {
        $rooms = self::rooms();
        $booking = self::pay(self::take($rooms, '2027-06-24', 2, 2));
        $this->get($booking->path())->assertInertia(fn ($page) => $page->where('withdraw.confirm', null));
        $this->post($booking->path('/withdraw'))->assertRedirect($booking->path());
        $this->assertNull($booking->refresh()->withdrawn_at);
        $this->get($booking->path())->assertInertia(fn ($page) => $page->where('withdraw.confirm', $booking->path('/withdraw/confirm')));

        $this->post($booking->path('/withdraw/confirm'))->assertRedirect($booking->path());
        $this->post($booking->path('/withdraw/confirm'))->assertRedirect($booking->path());
        $this->assertSame([BookingStatus::Confirmed, 'withdrawal', 0], [$booking->refresh()->status, $booking->problem, $booking->refunds()->count()]);
        $this->assertSame(['withdrawal', 'own_withdrawal'], DB::table('booking_mails')->where('kind', 'like', '%withdrawal')->orderBy('id')->pluck('kind')->all());
        $this->get($booking->path())->assertInertia(fn ($page) => $page->where('booking.state', 'withdrawn')->where('withdraw', null)->where('cancel', null));

        // Neither after the days of the law, nor where the owner said that there is no such right.
        $later = self::pay(self::take($rooms, '2027-07-24', 2, 2));
        $this->travel(16)->days();
        $this->get($later->path())->assertInertia(fn ($page) => $page->where('withdraw', null));
        $this->post($later->path('/withdraw/confirm'));
        $without = self::take(self::dinner(), '2027-03-24 20:00');
        $this->post($without->path('/withdraw/confirm'));
        $this->assertSame([null, null], [$later->refresh()->withdrawn_at, $without->refresh()->withdrawn_at]);
    }

    public function test_whoever_lost_the_address_gets_it_by_mail_and_the_form_tells_nothing(): void
    {
        $this->book(self::checkout(self::dinner(), '2027-03-02 20:00'));
        $this->sent();

        foreach (['anna@example.com' => 1, 'nobody@example.com' => 0] as $email => $mails) {
            $this->post('/booking/find', ['email' => $email])->assertRedirect('/booking/find')->assertSessionHasNoErrors();
            $this->get('/booking/find')->assertInertia(fn ($page) => $page->where('isSent', true));
            $this->assertCount($mails, $sent = $this->sent());

            if ($mails === 1) {
                $this->assertStringContainsString('https://example.com'.Booking::query()->sole()->path(), (string) $sent[0]->getTextBody());
            }
        }

        foreach (range(1, 4) as $try) {
            $this->post('/booking/find', ['email' => 'ANNA@example.com'])->assertSessionHasNoErrors();
        }

        $this->from('/booking/find')->post('/booking/find', ['email' => 'anna@example.com'])->assertSessionHasErrors('form');
    }

    public function test_an_address_reaches_only_the_one_written_on_its_booking(): void
    {
        $this->book(self::checkout($dinner = self::dinner(), '2027-03-02 20:00'));
        $first = Booking::query()->sole();
        $other = self::take($dinner, '2027-03-03 20:00');
        $other->update(['email' => $spelling = strtoupper((string) $first->email), 'email_hash' => $first->email_hash]);
        $this->sent();

        $this->post('/booking/find', ['email' => $first->email])->assertSessionHasNoErrors();
        $texts = collect($this->sent())->mapWithKeys(fn ($mail) => [$mail->getTo()[0]->getAddress() => (string) $mail->getTextBody()]);
        $this->assertEqualsCanonicalizing([$first->email, $spelling], $texts->keys()->all());
        $this->assertStringContainsString($first->path(), $texts[$first->email]);
        $this->assertStringNotContainsString($other->path(), $texts[$first->email]);
        $this->assertStringNotContainsString($first->path(), $texts[$spelling]);
    }

    public function test_both_hours_that_come_twice_can_be_booked_and_the_one_that_is_skipped_cannot(): void
    {
        $bar = self::offer('bar', ['unit_minutes' => 60, 'max_people' => 4, 'horizon_days' => 400], [['name' => 'Bar']], [['amount' => 0, 'per' => 'booking']]);
        self::hours($bar, ['opens' => '22:00', 'closes' => '05:00', 'every_minutes' => 60]);

        $times = fn (string $date): array => array_column($this->props("/book/bar?date=$date")['free']['chosen']['starts'], 'time', 'key');
        $this->assertSame(['00:00', '01:00', '02:00 (UTC+2)', '02:00 (UTC+1)', '03:00', '04:00', '22:00', '23:00'], array_values($autumn = $times('2027-10-31')));
        $this->assertNotContains('02:00', $times('2027-03-28'));

        foreach (array_keys(array_filter($autumn, fn (string $time): bool => str_starts_with($time, '02:00'))) as $when) {
            $this->someoneElse();
            $booking = $this->book('/booking/checkout?'.http_build_query(['offer' => 'bar', 'when' => $when, 'people' => 2, 'units' => 1]));
            $this->assertSame([$when, '02:00'], [$booking->starts_at->format('Y-m-d\TH:i:s\Z'), $booking->starts_local]);
            $this->assertStringContainsString($autumn[$when], $this->props($booking->path())['booking']['when'][0]);
        }

        // 02:30 on 28 March is nowhere: 01:30Z is 03:30, and nothing begins then.
        foreach (['2027-03-28T01:30:00Z', '2027-03-28T00:30:00Z', '2027-03-28 02:30'] as $when) {
            $this->look('/booking/checkout?'.http_build_query(['offer' => 'bar', 'when' => $when, 'people' => 2, 'units' => 1]))->assertRedirect()->assertSessionHasErrors('form');
        }

        $this->assertSame(2, Booking::query()->count());
    }

    public function test_an_administrator_tries_it_with_test_keys_before_visitors_can(): void
    {
        Integration::query()->where('name', 'shop/pretend')->update(['settings' => json_encode(['environment' => 'test'])]);
        $checkout = self::checkout(self::rooms(), '2027-06-24', 2, 2);
        $this->assertSame(['payment'], Bookings::missing());
        $this->get($checkout)->assertNotFound();
        $this->actingAs(User::factory()->create())->get($checkout)->assertNotFound();

        $this->actingAs(User::factory()->admin()->create());
        $this->look($checkout)->assertInertia(fn ($page) => $page->where('isTest', true));
        $booking = self::pay($this->book($checkout));
        $this->assertSame([true, BookingStatus::Confirmed, null, null], [$booking->is_test, $booking->status, $booking->code(), $booking->visit]);
        $this->get($booking->path())->assertInertia(fn ($page) => $page->where('booking.isTest', true));

        // Nothing to pay is a test too, as long as visitors cannot book.
        $this->assertTrue($this->book(self::checkout(self::dinner(), '2027-03-02 20:00'))->is_test);
        $this->get('/booking/thanks')->assertInertia(fn ($page) => $page->where('event', null)->has('test'));
    }

    public function test_the_pages_are_in_the_language_of_the_address(): void
    {
        Site::current()->save(['languages' => (object) ['it' => (object) []]]);
        $rooms = self::rooms(['texts' => ['en' => ['title' => 'Double room'], 'it' => ['title' => 'Camera doppia']]]);
        $this->get('/it/book')->assertInertia(fn ($page) => $page->where('offers.0.title', 'Camera doppia')->where('offers.0.href', '/it/book/double-room')->where('words.title', 'Prenota'));
        $this->get('/it/book/double-room?date=2027-06-24&units=2')->assertInertia(fn ($page) => $page->where('free.title', 'giugno 2027')->where('free.chosen.starts.0.when.0', 'Arrivo: giovedì 24 giugno 2027, dalle 15:00'));

        // Who changes language stays on the page, but on that of a booking, which has its own.
        $path = fn (string $path, string $language): ?string => BookController::pathIn(new Page(['path' => $path]), $language);
        $this->assertSame(['/book', '/it/book/double-room', '/it/book/book', '/booking/find'], [$path('/it/book', 'en'), $path('/book/double-room', 'it'), $path('/book/book', 'it'), $path('/it/booking/find', 'en')]);
        $this->assertNull($path('/booking/reservations/'.str_repeat('a', 48), 'it'));
        // The product "book" of the shop, and a language that the site does not have.
        $this->assertSame([null, null], [$path('/products/book', 'it'), $path('/de/book', 'it')]);
        Site::current()->save(['header' => [(object) ['id' => 'languages', 'type' => 'core/language-switch', 'version' => 1, 'props' => (object) [], 'children' => []]]]);
        $this->get('/it/book/double-room')->assertInertia(fn ($page) => $page->where('header.0.data.languages.0.href', '/book/double-room')->where('header.0.data.languages.1.current', true))
            ->assertSee('hreflang="en" href="'.Site::url('/book/double-room').'"', false);

        $booking = $this->book(self::checkout($rooms, '2027-06-24', 2, 2, start: '/it'));
        $this->assertSame(['it', 'Camera doppia'], [$booking->language, $booking->title]);
        $this->assertStringStartsWith('/it/booking/reservations/', $booking->path());
        // Whatever the address says, the booking has its own language.
        $this->get(str_replace('/it/', '/', $booking->path()))->assertInertia(fn ($page) => $page->where('words.pay', 'Paga ora'));
        $this->assertStringContainsString('lang="it"', (string) $this->get('/it/book')->getContent());
    }

    public function test_the_limits_are_said_in_the_form(): void
    {
        $dinner = self::dinner();
        $checkout = self::checkout($dinner, '2027-03-02 20:00');
        $form = $this->form($checkout, ['accept' => null]);

        foreach (range(1, 10) as $try) {
            $this->send($form)->assertSessionHasErrors('accept');
        }

        $this->from('/booking/checkout')->send($form)->assertSessionHasErrors(['form' => 'Too many tries. Wait a minute, then try again.'])->assertRedirect('/booking/checkout');
        $this->assertSame(0, Booking::query()->count());
    }

    public function test_klarna_is_a_choice_only_when_the_booking_may_be_paid_with_it(): void
    {
        $this->travelTo('2027-06-01 10:00:00');
        Http::preventStrayRequests();
        Http::fake([
            'api.stripe.com/v1/payment_method_configurations*' => Http::response(['data' => [['is_default' => true, 'active' => true, 'application' => null, 'klarna' => ['available' => true, 'display_preference' => ['value' => 'on']]]]]),
            'api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_1', 'url' => 'https://checkout.stripe.com/c/pay/cs_1']),
        ]);
        Integration::query()->where('name', 'shop/pretend')->delete();
        Integration::query()->create(['name' => 'shop/stripe', 'settings' => (object) ['klarna' => 'yes'], 'secrets' => ['key' => 'sk_live_1', 'webhookSecret' => 'whsec_1'], 'connected_at' => now()]);
        $tour = self::tour();
        $names = fn (string $checkout): array => array_column($this->props($checkout)['providers'], 'label', 'name');
        [$card, $both] = [['stripe' => 'Stripe, by card'], ['stripe' => 'Stripe, by card', 'klarna' => 'Klarna, through Stripe']];
        $near = self::checkout($tour, '2027-06-26 10:00');
        // More than 28 days ahead, and a deposit.
        $others = [self::checkout($tour, '2027-07-03 10:00'), self::checkout(self::rooms(), '2027-06-24', 2, 2)];
        $refuse = function (string $checkout) use ($names, $card): void {
            $this->assertSame($card, $names($checkout));
            $this->post('/booking/checkout', $this->form($checkout, ['provider' => 'klarna']))->assertSessionHasErrors(['provider' => 'Klarna cannot be used for this. Choose another way to pay.'])->assertRedirect('/booking/checkout');
            $this->assertSame(0, Booking::query()->count());
        };
        // The bookings have a switch of their own.
        $refuse($near);
        Bookings::save([...Bookings::settings(), 'klarna' => true]);
        array_map($refuse, $others);

        $this->assertSame($both, $names($near));
        $form = $this->form($near, ['provider' => 'klarna']);
        $this->post('/booking/checkout', $form)->assertRedirect('https://checkout.stripe.com/c/pay/cs_1');
        // The same form again gives the same booking.
        $this->post('/booking/checkout', $form)->assertRedirect('https://checkout.stripe.com/c/pay/cs_1');
        $booking = Booking::query()->sole();
        $this->assertSame([['stripe', 'klarna']], $booking->payments->map(fn ($payment): array => [$payment->provider, $payment->method])->all());

        $this->assertSame($both, array_column($this->props($booking->path())['providers'], 'label', 'name'));
        $booking->payments()->update(['status' => 'failed']);
        Bookings::save([...Bookings::settings(), 'klarna' => false]);
        $this->assertSame($card, array_column($this->props($booking->path())['providers'], 'label', 'name'));
        $this->post($booking->path('/pay'), ['provider' => 'klarna'])->assertSessionHasErrors(['form' => 'Klarna cannot be used for this. Choose another way to pay.']);
        $this->assertSame(1, $booking->payments()->count());

        $booking->payments()->update(['status' => 'paid', 'paid_at' => now()]);
        $booking->update(['status' => BookingStatus::Confirmed, 'confirmed_at' => now(), 'paid_total' => $booking->total]);
        $this->assertSame('Klarna, through Stripe', $this->props($booking->path())['booking']['paidWith']);
    }

    public function test_the_payments_of_one_booking_stop_after_five(): void
    {
        $booking = $this->book(self::checkout(self::rooms(), '2027-06-24', 2, 2));

        foreach (range(1, 4) as $try) {
            $this->travel(1)->minutes();
            $this->post($booking->path('/pay'), ['provider' => 'pretend'])->assertSessionHasNoErrors();
        }

        $this->assertFalse(Payments::canTryAgain($booking));
        $this->get($booking->path())->assertInertia(fn ($page) => $page->where('pay', null));
        $this->post($booking->path('/pay'), ['provider' => 'pretend'])->assertSessionHasErrors('form');
    }

    public function test_the_page_of_before_the_withdrawal_cancels_nothing(): void
    {
        $booking = self::pay(self::take(self::tour(['withdrawal' => true, 'cancellation' => []]), '2027-06-26 10:00'));
        $this->assertSame(0, $this->props($booking->path())['cancel']['back']);
        $this->post($booking->path('/withdraw'));
        $this->post($booking->path('/withdraw/confirm'))->assertRedirect();
        $this->assertNotNull($booking->refresh()->withdrawn_at);
        $this->post($booking->path('/cancel'), ['back' => '0'])->assertSessionHasErrors('form');
        $this->assertSame([BookingStatus::Confirmed, 'withdrawal'], [$booking->refresh()->status, $booking->problem]);
        $this->assertRefused('ended', fn () => Cancelling::cancel($booking, isByVisitor: true));
    }

    public function test_no_address_that_is_measured_says_when_somebody_comes(): void
    {
        $consultation = self::consultation();
        $checkout = self::checkout($consultation, '2027-06-22 09:00', 1);
        $this->get($checkout)->assertStatus(303)->assertRedirect('/booking/checkout');
        $isMeasured = fn (string $path): bool => isset($this->props($path)['measurement']);
        Integration::query()->create(['name' => 'measurement/meta', 'settings' => (object) ['pixelId' => '123456789012345'], 'connected_at' => now()]);
        $this->loadModule('measurement');
        $this->assertSame([true, true, true], [$isMeasured('/book'), $isMeasured('/book/consultation?utm_source=x'), $isMeasured('/booking/checkout')]);
        $this->assertSame([false, false], [$isMeasured('/book?from=2027-06-22&until=2027-06-23&people=1'), $isMeasured('/book/consultation?date=2027-06-22&people=1')]);
    }

    public function test_what_the_database_cannot_read_is_no_offer(): void
    {
        self::tour();

        foreach (['a%00b', '%FF', "x'"] as $slug) {
            $this->look("/booking/checkout?offer=$slug")->assertRedirect('/book')->assertSessionHasErrors('form');
        }
    }

    public function test_how_often_one_address_looks_for_what_is_free_is_limited(): void
    {
        self::tour();

        foreach (range(1, 30) as $_) {
            $this->get('/book?from=2027-06-26&until=2027-06-27&people=2')->assertOk();
        }

        $this->get('/book?from=2027-06-26&until=2027-06-27&people=2')->assertTooManyRequests();
        $this->get('/book')->assertOk();
        $this->get('/book/walking-tour')->assertOk();
    }
}
