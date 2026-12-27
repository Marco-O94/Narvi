<?php

namespace Narvi\Booking\Tests;

use App\Models\Integration;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Narvi\Booking\Mails\Mail;
use Narvi\Booking\Offers\ScheduleRow;
use Narvi\Booking\Payments\Refund;
use Narvi\Booking\Payments\Refunds;
use Narvi\Booking\Reservations\Booking;
use Narvi\Booking\Reservations\BookingStatus;
use Narvi\Booking\Reservations\Cancelling;
use Narvi\Booking\Reservations\Holds;
use Narvi\Booking\Reservations\Reservations;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Modules\Modules;
use Narvi\Payments\Payments as Engine;
use Narvi\Payments\PaymentStatus;
use Narvi\Payments\RefundStatus;
use Narvi\Payments\Tests\PretendProvider;

require_once __DIR__.'/PanelTestCase.php';

/**
 * The bookings and the calendar in the panel, and the money that goes back.
 */
class BookingsPanelTest extends PanelTestCase
{
    public function test_who_may_do_what(): void
    {
        $tour = self::tour();
        $booking = self::pay(self::take($tour, '2027-06-26 10:00'));
        $payment = $booking->payments->sole();
        $refund = Refunds::make($booking, 0, 100, 'agreement', null);
        $url = self::url($booking);
        $money = ['seen' => 1, 'amount' => 100, 'reason' => 'other', 'elsewhere' => false];
        $forEverybody = [
            ['get', self::URL.'/calendar'], ['get', self::URL.'/bookings'], ['get', self::URL.'/bookings/create'], ['post', self::URL.'/bookings'], ['get', $url], ['post', "$url/move"], ['post', "$url/assign"], ['post', "$url/paid"],
            ['post', "$url/no-show"], ['post', "$url/problem/done"], ['post', "$url/mails/1/again"],
        ];
        $forAdministrators = [
            ['get', self::URL.'/bookings/export?from=2027-01-01&to=2027-12-31'], ['get', self::URL.'/bookings/list'], ['post', "$url/secret"], ['post', "$url/payments/$payment->id/ask"], ['post', "$url/refunds/$refund->id/ask"],
        ];
        $withPassword = [
            ['get', "$url/unlock", []], ['post', "$url/refunds", $money], ['post', "$url/payments/$payment->id/refund", ['seen' => 1, 'elsewhere' => false]], ['post', "$url/keep", ['revision' => 1]],
            ['post', "$url/cancel", ['revision' => $booking->refresh()->revision, 'give_back' => 0]],
        ];
        $all = [...$forEverybody, ...$forAdministrators, ...$withPassword];

        foreach ($all as [$method, $path]) {
            $this->json($method, $path)->assertUnauthorized();
        }

        $this->actingAs(User::factory()->create(['approved_at' => null]));

        foreach ($all as [$method, $path]) {
            $this->assertContains($this->call($method, $path)->getStatusCode(), [302, 403], $path);
        }

        $this->signIn(false);

        foreach ($forEverybody as [$method, $path]) {
            $this->assertContains($this->json($method, $path)->getStatusCode(), [200, 422], $path);
        }

        foreach ([...$forAdministrators, ...$withPassword] as $route) {
            $this->json($route[0], $route[1], $route[2] ?? [])->assertForbidden();
        }

        $this->signIn(hasTypedPassword: false);
        $this->assertSame([true, true], [$this->get($url)->viewData('page')['props']['mayRefund'], $this->get($url)->viewData('page')['props']['isLocked']]);

        foreach ($withPassword as [$method, $path, $data]) {
            $this->call($method, $path, $data)->assertRedirect(route('password.confirm'));
        }

        $this->assertSame([BookingStatus::Confirmed, 1], [$booking->refresh()->status, Refund::query()->count()]);

        foreach ($forAdministrators as [$method, $path]) {
            $this->assertContains($this->call($method, $path)->getStatusCode(), [200, 302], $path);
        }

        // The payment and the refund of another booking.
        $this->signIn();
        $other = self::pay(self::take($tour, '2027-06-26 10:00'));
        $this->post(self::url($other, "/payments/$payment->id/refund"), ['seen' => 0, 'elsewhere' => false])->assertNotFound();
        $this->post(self::url($other, "/refunds/$refund->id/ask"))->assertNotFound();
        // The address of its page is for who booked.
        $this->get($url)->assertOk()->assertDontSee($booking->refresh()->secret);
    }

    public function test_a_booking_by_hand(): void
    {
        $user = $this->signIn(false);
        $dinner = self::dinner();
        $form = self::form($dinner, '2027-06-19 20:00', ['phone' => '333 1', 'note' => "A cake\nfor Anna"]);
        $this->postJson(self::URL.'/bookings', $form)->assertRedirect($url = self::url($booking = Booking::query()->sole()));
        $this->assertSame([BookingStatus::Confirmed, 'B-1001', 'panel', $user->id, 'Anna Rossi', "A cake\nfor Anna"], [$booking->status, $booking->code(), $booking->source, $booking->created_by, $booking->name, $booking->note]);
        // A double click.
        $this->postJson(self::URL.'/bookings', $form)->assertRedirect($url);
        $this->postJson(self::URL.'/bookings', [...$form, 'people' => 1])->assertInvalid(['when' => 'sent already']);
        $this->assertSame(1, Booking::query()->count());

        $send = fn (array $values) => $this->postJson(self::URL.'/bookings', self::form($dinner, '2027-06-19 13:00', $values));
        $send([])->assertInvalid(['when' => 'does not begin then']);
        $send(['when' => '2027-06-19 13:00'])->assertInvalid('when');
        $send(['when' => '2027-06-31T13:00:00Z'])->assertInvalid('when');
        $send(['name' => '', 'language' => 'xx', 'people' => 0])->assertInvalid(['name', 'language', 'people']);
        $send(['offer' => 999])->assertInvalid('offer');
        $send(['beyond' => true, 'people' => 4])->assertRedirect();
        $this->assertSame(['Table 5'], array_values(Booking::query()->latest('id')->firstOrFail()->resource_names));

        // All that is known of the guest is on the page, and nothing that opens theirs.
        $props = $this->screen("/bookings/$booking->id");
        $this->assertSame(['Anna Rossi', '20:00', '22:00', 'none', ['Table 1'], true, $user->name], [$props['booking']['name'], $props['booking']['starts'], $props['booking']['ends'], $props['booking']['money'], $props['booking']['resources'], ! $props['takesPeople'], $props['history'][0]['user']]);
    }

    public function test_a_person_can_ask_for_the_payment_until_a_day(): void
    {
        $this->signIn(false);
        $tour = self::tour();
        $send = fn (array $values) => $this->postJson(self::URL.'/bookings', self::form($tour, '2027-06-26 10:00', ['email' => 'anna@example.com', ...$values]));
        $send(['pay_until' => '2027-03-05', 'email' => null])->assertInvalid('email');
        $send(['pay_until' => '2027-02-28'])->assertInvalid('pay_until');
        // The form with the payment asked for and no day: refused, not confirmed unpaid.
        $send(['asks_to_pay' => true, 'pay_until' => null])->assertInvalid('pay_until');
        $this->assertSame(0, Booking::query()->count());
        $send(['pay_until' => '2027-03-05'])->assertRedirect();
        $booking = Booking::query()->sole();
        // The whole day in Rome.
        $this->assertSame([BookingStatus::Pending, 5000, '2027-03-05T23:00:00Z'], [$booking->status, $booking->due_now, self::key($booking->occupancies->sole()->expires_at ?? now()->toImmutable())]);
        // Never longer than until it begins.
        $send(['pay_until' => '2027-06-26'])->assertRedirect();
        $this->assertSame(self::key(self::rome('2027-06-26 10:00')), self::key(Booking::query()->latest('id')->firstOrFail()->occupancies->sole()->expires_at ?? now()->toImmutable()));

        // Nobody paid it, so anybody approved can cancel it, without the password.
        $this->signIn(false, false);
        $this->post(self::url($booking, '/cancel'), ['revision' => $booking->refresh()->revision])->assertSessionHasNoErrors()->assertRedirect(self::url($booking));
        $this->assertSame([BookingStatus::Cancelled, 0], [$booking->refresh()->status, $booking->occupancies()->count()]);

        Integration::query()->delete();
        $this->assertSame([false, false], array_values(Arr::only($this->screen('/bookings/create'), ['canAskToPay', 'needsTimeZone'])));
        $send(['pay_until' => '2027-03-05'])->assertInvalid(['pay_until' => 'Connect Stripe or PayPal']);
    }

    public function test_the_list_has_its_views_filters_and_search(): void
    {
        [$dinner, $rooms] = [self::dinner(), self::rooms()];
        $today = self::take($dinner, '2027-03-02 20:00', values: ['email' => 'Anna@example.com']);
        $room = self::pay(self::take($rooms, '2027-03-03', 2, 3));
        $held = self::take($rooms, '2027-06-24', 2, 3);
        $back = self::pay(self::take($rooms, '2027-07-01', 2, 3));
        Cancelling::cancel($back, isByVisitor: false);
        $test = self::take($rooms, '2027-07-01', 2, 3, ['isTest' => true]);
        $test->update(['problem' => 'dispute']);
        $this->signIn(false);
        $ids = fn (string $query = ''): array => array_column($this->screen("/bookings$query")['bookings']['data'], 'id');

        $this->travelTo('2027-03-02 08:00:00');
        $this->assertSame([$today->id, $room->id, $held->id], $ids());
        $this->assertSame([[$today->id], [$back->id], [$test->id], [$test->id]], [$ids('?state=today'), $ids('?state=back'), $ids('?state=problem'), $ids('?state=test')]);
        $this->assertSame(['next' => 3, 'today' => 1, 'problem' => 1, 'back' => 1, 'all' => 4, 'test' => 1], $this->screen('/bookings')['counts']);
        // The day of departure is still today, and no night of a closing or a filter.
        $this->travelTo('2027-03-06 08:00:00');
        $this->assertSame([[$room->id], [], [$room->id]], [$ids('?state=today'), $ids('?state=all&from=2027-03-06&until=2027-03-06'), $ids('?state=all&from=2027-03-05&until=2027-03-06')]);

        $this->assertSame([[$today->id], [$back->id], [$today->id]], [$ids("?state=all&offer=$dinner->id"), $ids('?state=all&status=cancelled'), $ids('?state=all&resource='.array_key_first($today->resource_names))]);
        $this->assertCount(4, $ids('?state=all&offer=x&resource[]=1&from=2027-02-31&until=now&status=none'));
        $this->assertSame([[$today->id], [$today->id], [$today->id], [], []], [$ids('?search=B-1001'), $ids('?search=1001'), $ids('?search=ANNA@example.com'), $ids('?search=anna@example'), $ids('?search=Rossi')]);
        $this->assertSame([true], array_column($this->screen('/bookings?state=back')['bookings']['data'], 'gives_back'));
    }

    public function test_the_dashboard_and_the_menu_count_what_waits(): void
    {
        $rooms = self::rooms();
        self::pay(self::take($rooms, '2027-03-03', 2, 2));
        self::pay(self::take($rooms, '2027-03-03', 2, 2));
        Cancelling::cancel(self::pay(self::take($rooms, '2027-07-01', 2, 2)), isByVisitor: false);
        $value = fn (string $title): int => app(Modules::class)->summaries['booking'][$title]['value']()['total'];
        $this->assertSame([0, 0, 1], [$value('Arrivals today'), $value('Bookings with a problem'), $value('To give back')]);
        // A quarter to midnight in London is the next day in Rome.
        $this->travelTo('2027-03-02 23:45:00');
        $this->assertSame(2, $value('Arrivals today'));
        $this->assertTrue((app(Modules::class)->setupSteps['booking']['Add what can be booked']['done'])());
        $this->assertSame(array_fill(0, 2, 'Mar 3, 2027 at 15:00, Double-room, confirmed'), collect(app(Modules::class)->dashboardLists['booking']['next']['rows']())->pluck('detail')->all());
    }

    public function test_each_number_of_the_dashboard_leads_to_the_bookings_that_it_counts(): void
    {
        $rooms = self::rooms();
        self::pay(self::take($rooms, '2027-06-24', 2, 2));
        $problem = self::pay(self::take($rooms, '2027-06-25', 2, 2));
        $problem->update(['problem' => 'dispute']);
        Cancelling::cancel($back = self::pay(self::take($rooms, '2027-07-01', 2, 2)), isByVisitor: false);
        $this->signIn();

        $summaries = array_column($this->get('/admin')->assertOk()->viewData('page')['props']['moduleSummaries'], null, 'title');
        $shown = fn (string $title): array => array_column($this->get($summaries[$title]['href'])->assertOk()->viewData('page')['props']['bookings']['data'], 'id');

        $this->assertSame([[], [$problem->id], [$back->id]], [$shown('Requests to answer'), $shown('Bookings with a problem'), $shown('To give back')]);
        $this->assertSame([0, 1, 1], [$summaries['Requests to answer']['total'], $summaries['Bookings with a problem']['total'], $summaries['To give back']['total']]);
        // One with a problem is in that list too, and is counted once.
        $back->update(['problem' => 'dispute']);
        $this->assertSame([[$back->id], 0], [$shown('To give back'), app(Modules::class)->summaries['booking']['To give back']['value']()['total']]);
        // The same address twice was the same key twice for React.
        $this->assertSame($addresses = array_column($summaries, 'href'), array_unique($addresses));
    }

    public function test_moving_and_assigning(): void
    {
        $this->signIn(false);
        $dinner = self::dinner();
        $booking = self::take($dinner, '2027-06-19 20:00');
        [$one, , , , $five] = $dinner->resources->modelKeys();
        $move = fn (array $values) => $this->postJson(self::url($booking, '/move'), ['when' => self::key(self::rome('2027-06-20 19:30')), 'resource' => null, 'beyond' => false, 'revision' => $booking->refresh()->revision, ...$values]);
        $revision = $booking->revision;
        $move([])->assertRedirect(self::url($booking));
        $this->assertSame(['2027-06-20', '19:30', $one], [$booking->refresh()->first_date, $booking->starts_local, $booking->occupancies->sole()->resource_id]);
        // Opened before.
        $move(['revision' => $revision])->assertInvalid('revision');
        $move(['when' => self::key(self::rome('2027-06-21 13:00'))])->assertInvalid('when');
        $move(['when' => self::key(self::rome('2027-06-21 13:00')), 'beyond' => true])->assertRedirect();
        $this->assertSame('13:00', $booking->refresh()->starts_local);

        // The trial of a booking that moves does not see it in its own way.
        $tried = $this->getJson(self::URL."/offers/$dinner->id/try?date=2027-06-21&time=13:00&people=2&units=1&resource=$one&without=$booking->id")->json('starts.0');
        $this->assertSame(['closed', true, null], [$tried['refusal'], $tried['beyond'], $tried['price']]);

        $assign = fn (array $values) => $this->postJson(self::url($booking, '/assign'), ['resources' => [$one, $five], 'revision' => $booking->refresh()->revision, ...$values]);
        $assign([])->assertRedirect();
        $this->assertSame(['Table 1', 'Table 5'], array_values($booking->refresh()->resource_names));
        $assign(['resources' => []])->assertInvalid('resources');
        $assign(['resources' => [999]])->assertInvalid('resources');
        $assign(['revision' => 1])->assertInvalid('revision');
        self::take($dinner->refresh(), '2027-06-22 20:00', 3);
        $this->postJson(self::url(self::take($dinner, '2027-06-22 20:00'), '/assign'), ['resources' => [$five], 'revision' => 3])->assertInvalid(['resources' => 'taken']);
    }

    public function test_what_was_paid_at_the_desk_and_who_did_not_come(): void
    {
        $this->signIn(false);
        $booking = self::pay(self::take(self::rooms(), '2027-06-24', 2, 3));
        $this->assertSame(['part', 23800], [$booking->money(), $booking->leftToPay()]);
        $paid = fn (int|string $amount, ?int $revision = null) => $this->postJson(self::url($booking, '/paid'), ['amount' => $amount, 'revision' => $revision ?? $booking->refresh()->revision]);
        $paid(23801)->assertInvalid(['amount' => '238.00 EUR']);
        $paid('all')->assertInvalid('amount');
        $revision = $booking->refresh()->revision;
        $paid(23800, $revision)->assertRedirect();
        $this->assertSame(['paid', 0, 23800], [$booking->refresh()->money(), $booking->leftToPay(), $booking->paid_outside]);
        $paid(23800, $revision)->assertInvalid('revision');
        // A mistake is put right, and the books see both.
        $paid(20000)->assertRedirect();
        $this->assertSame([23800, -3800], $booking->history()->where('what', 'paid_outside')->get()->pluck('data.amount')->all());

        $mark = fn (bool $isNoShow) => $this->postJson(self::url($booking, '/no-show'), ['no_show' => $isNoShow, 'revision' => $booking->refresh()->revision]);
        $mark(true)->assertInvalid('no_show');
        $this->travelTo('2027-06-24 20:00:00');
        $mark(true)->assertRedirect();
        $this->assertSame([true, BookingStatus::Confirmed], [$booking->refresh()->no_show, $booking->status]);
        $mark(false)->assertRedirect();
        $this->assertSame(['placed', 'confirmed', 'paid_outside', 'paid_outside', 'no_show', 'came'], self::story($booking));

        $held = self::take(self::tour(), '2027-06-26 10:00');
        $this->postJson(self::url($held, '/paid'), ['amount' => 100, 'revision' => $held->revision])->assertInvalid('status');
    }

    public function test_cancelling_and_giving_the_money_back(): void
    {
        $this->signIn();
        $booking = self::pay(self::take(self::rooms(), '2027-06-24', 2, 3));
        $url = self::url($booking);
        $this->assertSame([10200, 10200], [$this->screen("/bookings/$booking->id")['booking']['given_back_now'], $this->screen("/bookings/$booking->id")['booking']['refundable']]);
        $this->post("$url/cancel", ['revision' => $booking->revision, 'give_back' => 10201])->assertSessionHasErrors('give_back');
        $this->post("$url/cancel", ['revision' => 1, 'give_back' => 5000])->assertSessionHasErrors('revision');
        $this->post("$url/cancel", ['revision' => $booking->revision, 'give_back' => 5000])->assertSessionHasNoErrors()->assertRedirect($url);
        $this->assertSame([BookingStatus::Cancelled, 5000, 0, 0], [$booking->refresh()->status, $booking->leftToGiveBack(), $booking->refunds()->count(), $booking->occupancies()->count()]);
        $this->assertNotContains('refund', PretendProvider::$calls);

        $refund = ['seen' => 0, 'amount' => 4000, 'reason' => 'cancelled', 'elsewhere' => false];
        $this->postJson("$url/refunds", [...$refund, 'amount' => 10201])->assertInvalid('refund');
        $this->postJson("$url/refunds", [...$refund, 'reason' => 'outside'])->assertInvalid('reason');
        $this->postJson("$url/refunds", $refund)->assertRedirect();
        // A double click.
        $this->postJson("$url/refunds", $refund)->assertInvalid(['refund' => 'another refund']);
        $this->assertSame([4000, 1000, 1], [$booking->refresh()->refunded_total, $booking->leftToGiveBack(), $booking->refunds()->count()]);

        // They agree that this is enough.
        $this->post("$url/keep", ['revision' => $booking->revision])->assertSessionHasNoErrors();
        $this->assertSame([0, 4000, []], [$booking->refresh()->leftToGiveBack(), $booking->to_give_back, $this->screen('/bookings?state=back')['bookings']['data']]);

        $old = $booking->secret;
        $this->post("$url/secret")->assertSessionHasNoErrors();
        $this->assertNull(Booking::withSecret($old));
        $this->assertNotNull(Booking::withSecret($booking->refresh()->secret));
    }

    public function test_a_refund_on_its_way_waits_no_more_and_one_that_failed_waits_again(): void
    {
        $this->signIn();
        $booking = Cancelling::cancel(self::pay(self::take(self::rooms(), '2027-06-24', 2, 3)), isByVisitor: false);
        $count = fn (): int => Booking::query()->toGiveBack()->count();
        $this->assertSame([1, 10200], [$count(), $booking->leftToGiveBack()]);
        $refund = Refunds::make($booking, 0, 10200, 'cancelled', null);

        foreach ([[RefundStatus::Pending, 0], [RefundStatus::Created, 0], [RefundStatus::Failed, 1], [RefundStatus::Done, 0]] as [$status, $waits]) {
            $refund->update(['status' => $status]);
            $this->assertSame([$waits, $waits > 0], [$count(), $booking->refresh()->leftToGiveBack() > 0]);
        }

        // The refund of a second payment gives back nothing of the first.
        $refund->delete();
        $second = $booking->payments()->create([...$booking->payments->sole()->only(['provider', 'is_test', 'amount', 'currency']), 'status' => PaymentStatus::Open, 'reference' => 'ref-2', 'closes_at' => now()->addMinutes(30)]);
        $this->travel(1)->minutes();
        Engine::settle($second);
        $this->assertSame('after_end', $booking->refresh()->problem);
        $this->postJson(self::url($booking, "/payments/$second->id/refund"), ['seen' => 0, 'elsewhere' => false])->assertRedirect();
        $this->assertSame([1, 10200, 0], [$count(), $booking->refresh()->leftToGiveBack(), $booking->refunded_total]);
        $this->postJson(self::url($booking, '/problem/done'), ['problem' => 'twice'])->assertInvalid('problem');
        $this->postJson(self::url($booking, '/problem/done'), ['problem' => 'after_end'])->assertRedirect();
        $this->assertNull($booking->refresh()->problem);
    }

    public function test_the_file_for_the_books_names_nobody_and_the_list_of_who_comes_does(): void
    {
        $this->signIn();
        $rooms = self::rooms();
        $booking = self::pay(self::take($rooms, '2027-06-24', 2, 3, ['name' => '=HYPERLINK("x")', 'phone' => '+39 333', 'email' => 'anna@example.com']));
        $this->postJson(self::url($booking, '/paid'), ['amount' => 23800, 'revision' => $booking->revision])->assertRedirect();
        self::pay(self::take($rooms, '2027-06-24', 2, 3, ['isTest' => true]));
        $this->travelTo('2027-03-04 23:30:00');
        $gone = Cancelling::cancel(self::pay(self::take($rooms, '2027-07-01', 2, 2)), isByVisitor: false);
        Refunds::make($gone, 0, 6000, 'cancelled', null);

        $file = $this->get(self::URL.'/bookings/export?from=2027-03-01&to=2027-03-31')->assertOk()->streamedContent();
        $this->assertSame([
            'number,id,day,kind,offer,first_day,last_day,vat_rate,gross,vat,net,currency',
            "B-1001,$booking->id,2027-03-01,online,Double-room,2027-06-24,2027-06-27,10.00,102.00,9.27,92.73,EUR",
            // Half past eleven in the evening is the day after in Rome.
            "B-1002,$gone->id,2027-03-05,online,Double-room,2027-07-01,2027-07-03,10.00,66.00,6.00,60.00,EUR",
            "B-1001,$booking->id,2027-03-01,desk,Double-room,2027-06-24,2027-06-27,10.00,238.00,21.64,216.36,EUR",
            "B-1002,$gone->id,2027-03-05,refund,Double-room,2027-07-01,2027-07-03,10.00,-60.00,-5.45,-54.55,EUR",
        ], explode("\n", trim($file)));
        $this->assertSame(1, substr_count($this->get(self::URL.'/bookings/export?from=2027-03-02&to=2027-03-04')->streamedContent(), "\n"));
        $this->get(self::URL.'/bookings/export?from=2027-03-04&to=2027-03-03')->assertSessionHasErrors('to');

        $answer = $this->get(self::URL.'/bookings/list')->assertOk();
        $this->assertStringContainsString('no-store', (string) $answer->headers->get('Cache-Control'));
        $rows = array_map(fn (string $line): array => str_getcsv($line, escape: ''), explode("\n", trim($answer->streamedContent())));
        $this->assertCount(2, $rows);
        // A program for tables must not compute what a visitor wrote.
        $this->assertSame(['B-1001', 'confirmed', '\'=HYPERLINK("x")', 'anna@example.com', "'+39 333", '0.00'], [$rows[1][0], $rows[1][1], $rows[1][10], $rows[1][11], $rows[1][12], $rows[1][16]]);
    }

    public function test_the_calendar_shows_what_is_taken_and_no_hold_that_is_over(): void
    {
        $this->signIn(false);
        [$rooms, $dinner] = [self::rooms(), self::dinner()];
        $stay = self::pay(self::take($rooms, '2027-05-30', 2, 4));
        $held = self::take($rooms, '2027-06-24', 2, 3);
        $table = self::take($dinner, '2027-06-19 21:30');
        ScheduleRow::query()->create(['kind' => 'closed', 'resource_id' => $rooms->resources[2]->id, 'from_date' => '2027-06-10', 'until_date' => '2027-06-11']);
        ScheduleRow::query()->create(['kind' => 'closed', 'from_date' => '2027-06-12', 'until_date' => '2027-06-12', 'opens' => '12:00', 'closes' => '14:00']);

        // Nights are looked at by the month.
        $month = $this->screen('/calendar?date=2027-06-15');
        $this->assertSame(['month', '2027-06-01', '2027-06-30', '2027-05-01', '2027-07-01'], [$month['view'], $month['dates'][0], array_last($month['dates']), $month['before'], $month['after']]);
        $this->assertSame([$stay->id, $table->id, $held->id], array_column($month['bookings'], 'id'));
        $this->assertSame([['2027-06-10', '2027-06-11'], []], [$month['resources'][2]['closed'], $month['resources'][0]['closed']]);
        $winter = $this->screen('/calendar?date=2027-11-15');
        $this->assertSame($winter['dates'], $winter['resources'][0]['closed']);
        $this->assertNotSame([], $this->screen('/calendar?view=week&date=2027-06-19')['bookings']);

        $day = $this->screen('/calendar?view=day&date=2027-06-19');
        $this->assertSame([['19:00', '20:00', '21:00', '22:00', '23:00', '00:00'], [$table->id]], [array_column($day['hours'], 'label'), array_column($day['bookings'], 'id')]);
        // The quarter of an hour in which the table is made ready is taken too.
        $this->assertSame(900, $day['bookings'][0]['places'][0]['until'] - $day['bookings'][0]['until']);
        $this->assertSame(['08:00', '20:00'], [$this->screen('/calendar?view=day&date=2027-06-21')['hours'][0]['label'], array_last($this->screen('/calendar?view=day&date=2027-06-21')['hours'])['label']]);

        $this->travel(46)->minutes();
        $this->assertSame([$stay->id, $table->id], array_column($this->screen('/calendar?date=2027-06-15')['bookings'], 'id'));
        Holds::run();
        Reservations::complete();
        $this->assertSame('2027-03-01', $this->screen('/calendar?date=2027-02-30')['date']);
        $this->assertSame('2027-03-01', $this->screen('/calendar?date[]=x&view=year')['date']);
    }

    public function test_a_mail_goes_again(): void
    {
        $this->signIn(false);
        $booking = self::take(self::dinner(), '2027-06-19 20:00');
        DB::table('booking_mails')->delete();
        $mail = DB::table('booking_mails')->insertGetId(['booking_id' => $booking->id, 'kind' => 'confirmation', 'key' => 'x', 'to' => 'x', 'language' => 'en', 'status' => 'failed', 'error' => 'No server.', 'created_at' => now()]);
        $this->assertSame([['confirmation', 'failed', 'No server.']], array_map(fn (array $row): array => [$row['kind'], $row['status'], $row['error']], $this->screen("/bookings/$booking->id")['mails']));
        $this->post(self::url($booking, "/mails/$mail/again"))->assertSessionHasNoErrors();
        $this->assertSame('waiting', DB::table('booking_mails')->value('status'));
        $this->post(self::url($booking, "/mails/$mail/again"))->assertSessionHasErrors('mail');
    }

    public function test_what_went_back_is_not_asked_at_the_desk_and_not_promised_twice(): void
    {
        $this->signIn();
        $tour = self::tour(['cancellation' => [['hours' => 24, 'percent' => 100]]]);
        $booking = self::pay(self::take($tour, '2027-06-26 10:00', 4));
        $this->assertSame(10000, $booking->paid_total);
        $this->postJson(self::url($booking, '/refunds'), ['seen' => 0, 'amount' => 2000, 'reason' => 'agreement', 'elsewhere' => false])->assertRedirect();
        $this->assertSame([2000, 0], [$booking->refresh()->refunded_total, $booking->leftToPay()]);
        $this->assertSame([0, 0], [$this->screen("/bookings/$booking->id")['booking']['left_to_pay'], $this->screen("/bookings/$booking->id")['booking']['left_to_give_back']]);
        $this->assertStringContainsString(',0.00,EUR', $this->get(self::URL.'/bookings/list')->streamedContent());

        // Of the whole amount 80.00 is left.
        $this->assertSame([10000, 8000], [Cancelling::of($booking, now()), Cancelling::comesBack($booking, now())]);
        $booking = Cancelling::cancel($booking, isByVisitor: true);
        $this->assertSame([10000, 8000], [$booking->to_give_back, $booking->leftToGiveBack()]);
        $mail = Mail::query()->where('booking_id', $booking->id)->where('kind', 'cancelled')->sole();
        $this->assertSame(['back' => 8000], $mail->data);
    }

    public function test_one_for_which_another_amount_came_is_cancelled_by_an_administrator(): void
    {
        $booking = self::take(self::rooms(), '2027-06-24', 2, 2);
        PretendProvider::$amount = 1;
        $booking = self::pay($booking);
        PretendProvider::$amount = null;
        $this->assertSame([BookingStatus::Pending, 'amount', 0], [$booking->status, $booking->problem, $booking->paid_total]);
        $this->signIn(isAdministrator: false);
        $this->assertTrue($this->screen("/bookings/$booking->id")['booking']['has_money']);
        $this->post(self::url($booking, '/cancel'), ['revision' => $booking->revision])->assertForbidden();
        $this->assertSame(BookingStatus::Pending, $booking->refresh()->status);
        $this->signIn();
        $this->post(self::url($booking, '/cancel'), ['revision' => $booking->revision])->assertSessionHasNoErrors();
        $this->assertSame(BookingStatus::Cancelled, $booking->refresh()->status);
    }

    public function test_money_written_down_to_zero_still_needs_an_administrator_to_cancel(): void
    {
        $this->signIn(isAdministrator: false);
        $this->postJson(self::URL.'/bookings', self::form(self::tour(), '2027-06-26 10:00'))->assertRedirect();
        $booking = Booking::query()->sole();
        $paid = fn (int $amount) => $this->postJson(self::url($booking, '/paid'), ['amount' => $amount, 'revision' => $booking->refresh()->revision]);
        $paid(5000)->assertRedirect();
        $paid(0)->assertRedirect();
        $this->assertSame(0, $booking->refresh()->paid_outside);
        $this->post(self::url($booking, '/cancel'), ['revision' => $booking->revision])->assertForbidden();
        $this->assertSame(BookingStatus::Confirmed, $booking->refresh()->status);
    }

    public function test_one_that_changed_since_a_person_looked_is_not_cancelled(): void
    {
        $rooms = self::rooms();
        $waits = self::take($rooms, '2027-06-24', 2, 2);
        $seen = $waits->revision;
        // Between the check of the controller and the lock.
        $waits->refresh()->tell('assigned');
        $paid = self::pay(self::take($rooms, '2027-07-10', 2, 2));
        PretendProvider::reset();

        foreach ([[$waits, $seen], [$paid, 1]] as [$booking, $revision]) {
            try {
                Cancelling::cancel($booking, isByVisitor: false, revision: $revision);
                $this->fail('It was cancelled.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('revision', $exception->errors());
            }

            $this->assertNotSame(BookingStatus::Cancelled, $booking->refresh()->status);
        }
    }

    public function test_the_evening_after_midnight_is_of_the_next_date(): void
    {
        $this->signIn();
        $bar = self::offer('bar', ['unit_minutes' => 60, 'max_people' => 2], [['name' => 'Table 1']], [['amount' => 0, 'per' => 'booking']]);
        self::hours($bar, ['opens' => '18:00', 'closes' => '02:00']);
        $late = self::take($bar, '2027-06-20 01:00');
        $day = $this->screen('/calendar?view=day&date=2027-06-19');
        $this->assertSame([$late->id], array_column($day['bookings'], 'id'));
        $this->assertSame(['23:00' => '2027-06-19', '00:00' => '2027-06-20', '01:00' => '2027-06-20'], Arr::only(array_column($day['hours'], 'date', 'label'), ['23:00', '00:00', '01:00']));
        // What begins after the last hour is not of this evening.
        $noon = self::take($bar, '2027-06-20 19:00');
        $this->assertNotContains($noon->id, array_column($this->screen('/calendar?view=day&date=2027-06-19')['bookings'], 'id'));
    }

    public function test_more_places_ask_no_more_of_the_database(): void
    {
        $this->signIn();
        $booking = self::take(self::dinner(), '2027-03-02 20:00');
        $count = function () use ($booking): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->screen("/bookings/$booking->id");
            $this->screen('/bookings/create');

            return count(DB::getQueryLog());
        };
        // Read once for the whole process, and it asks the database when a block of the site waits for an approval.
        app(BlockRegistry::class);
        $few = $count();

        foreach (range(1, 20) as $number) {
            self::offer("more-$number", [], [['name' => "More $number"]], []);
        }

        $this->assertSame($few, $count());
    }
}
