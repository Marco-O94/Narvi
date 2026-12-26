<?php

namespace Narvi\Shop\Tests;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\Fluent\AssertableJson;
use Inertia\Testing\AssertableInertia as Assert;
use Narvi\Core\Modules\Modules;
use Narvi\Payments\SeenStatus;
use Narvi\Payments\Tests\PretendProvider;
use Narvi\Shop\Blocks;
use Narvi\Shop\Checkout\Cart;
use Narvi\Shop\Checkout\OnlyWhenOpen;
use Narvi\Shop\Customers\Customer;
use Narvi\Shop\Customers\SignInLink;
use Narvi\Shop\Customers\Withdrawal;
use Narvi\Shop\Mails\Letter;
use Narvi\Shop\Mails\Mail;
use Narvi\Shop\Orders\Order;
use Narvi\Shop\Orders\OrderStatus;
use Narvi\Shop\Orders\Tidy;
use Narvi\Shop\Payments\Payments;
use Narvi\Shop\Payments\Refunds;
use Narvi\Shop\Product;

require_once __DIR__.'/SellingTestCase.php';

class CustomerTest extends SellingTestCase
{
    private const array DETAILS = ['name' => 'Anna Rossi', 'company' => null, 'line1' => 'Via Roma 1', 'line2' => null, 'postcode' => '20121', 'city' => 'Milano', 'region' => 'MI', 'country' => 'IT'];

    protected function setUp(): void
    {
        parent::setUp();
        self::publicCoat(['variants' => [['sku' => 'COAT-M', 'options' => ['M'], 'stock' => 9]]]);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function paid(array $values = []): Order
    {
        $this->add('COAT-M', 2);
        $order = $this->order($values);
        PretendProvider::$status = SeenStatus::Paid;
        Payments::settle($order->payments()->firstOrFail());
        PretendProvider::$status = SeenStatus::Open;

        return $order->refresh();
    }

    /**
     * The address in the mail that was asked for.
     */
    private function door(string $email = 'anna@example.com', string $start = ''): string
    {
        $this->post("$start/shop/account/link", ['email' => $email])->assertRedirect("$start/shop/account")->assertSessionHasNoErrors();

        return Mail::query()->where('kind', 'sign_in')->latest('id')->firstOrFail()->data['path'];
    }

    public function test_a_link_in_a_mail_opens_the_account_once(): void
    {
        $order = $this->paid();
        $this->someoneElse();
        $door = $this->door();
        $this->get('/shop/account')->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertHeader('X-Robots-Tag', 'noindex')
            ->assertInertia(fn (Assert $page) => $page->component('modules/shop/site/ask')->where('isSent', true)->missing('measurement'));
        $this->assertDatabaseMissing('shop_sign_in_links', ['token_hash' => basename($door)]);

        // Programs that check mails open each link.
        $this->get($door)->assertInertia(fn (Assert $page) => $page->component('modules/shop/site/enter')->where('email', 'anna@example.com'));
        $this->get($door)->assertInertia(fn (Assert $page) => $page->where('email', 'anna@example.com'));
        $this->assertDatabaseCount('shop_customers', 0);
        $before = session()->getId();
        $this->post($door)->assertRedirect('/shop/account');
        $this->assertNotSame($before, session()->getId());
        $this->get('/shop/account')->assertInertia(fn (Assert $page) => $page->component('modules/shop/site/account')->where('email', 'anna@example.com')->has('orders', 1)->where('orders.0.href', $order->path())
            ->where('orders.0.state', 'paid')->where('orders.0.stateText', Blocks::word('order.states.paid', 'en')));

        $this->flushSession();
        $this->post($door)->assertRedirect('/shop/account');
        $this->get($door)->assertInertia(fn (Assert $page) => $page->where('email', null));
        $this->get('/shop/account')->assertInertia(fn (Assert $page) => $page->component('modules/shop/site/ask'));

        $late = $this->door();
        $this->travel(31)->minutes();
        $this->post($late);
        $this->get('/shop/account')->assertInertia(fn (Assert $page) => $page->component('modules/shop/site/ask'));
        Tidy::run();
        $this->assertDatabaseCount('shop_sign_in_links', 0);
    }

    public function test_a_customer_is_nobody_in_the_panel(): void
    {
        Setting::write(Setting::REGISTRATION_OPEN, false);
        $people = User::query()->count();
        $this->post($this->door());
        $this->assertSame(1, Customer::query()->count());
        $this->assertSame($people, User::query()->count());
        $this->assertGuest();
        $seen = 0;

        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'admin') && in_array('GET', $route->methods(), true)) {
                $path = preg_replace('/\{[^}]+\}/', '1', $route->uri());
                $status = $this->get("/$path")->getStatusCode();
                $this->assertContains($status, [302, 401, 403, 404], (string) $path);
                $seen++;
            }
        }

        $this->assertGreaterThan(30, $seen);
        $this->get('/admin')->assertRedirect(route('login'));
        $this->assertNull(request()->user());

        foreach (Route::getRoutes()->getRoutesByName() as $name => $route) {
            if (str_starts_with($name, 'shop.buy.')) {
                $this->assertSame([], array_values(array_filter($route->gatherMiddleware(), fn (mixed $one): bool => is_string($one) && preg_match('/^(auth|guest|verified|approved)/', $one) === 1)), $name);
            }
        }
    }

    public function test_signing_out_of_the_shop_leaves_the_panel_open(): void
    {
        $this->signIn();
        $this->post($this->door());
        $this->withSession(['shop.paid' => 5, 'shop.withdrawal' => ['name' => 'Anna']]);
        $this->add('COAT-M');
        $before = session()->getId();
        $this->post('/shop/account/leave')->assertRedirect('/shop/account')->assertCookieExpired(Cart::COOKIE);
        $this->assertAuthenticated();
        // The next one at this browser sees nothing of it.
        $this->assertNull(session('shop'));
        $this->assertNotSame($before, session()->getId());
        $this->get('/shop/account')->assertInertia(fn (Assert $page) => $page->component('modules/shop/site/ask'));

        $this->post($this->door());
        $other = session('shop.customer');
        $this->post('/shop/account/leave', ['everywhere' => '1']);
        // The session of another device.
        $this->withSession(['shop.customer' => $other])->get('/shop/account')->assertInertia(fn (Assert $page) => $page->component('modules/shop/site/ask'));
    }

    public function test_the_address_of_the_account_fills_in_the_checkout(): void
    {
        $this->post($this->door());
        $this->post('/shop/account/details', ['address' => [...self::DETAILS, 'region' => 'Milano']])->assertRedirect('/shop/account')->assertSessionHasErrors(['address.region' => 'Write the two letters of the province, such as MI.']);
        $this->post('/shop/account/details', ['address' => [...self::DETAILS, 'region' => 'mi']])->assertSessionHasNoErrors();
        $this->assertSame(self::DETAILS, Customer::query()->sole()->address);
        $this->assertStringNotContainsString('Roma', (string) DB::table('shop_customers')->value('address'));
        $this->add('COAT-M');
        $this->get('/shop/checkout?country=IT')->assertInertia(fn (Assert $page) => $page->where('account', null)->where('old', fn ($old) => $old['email'] === 'anna@example.com' && $old['shipping.city'] === 'Milano' && $old['billing.country'] === 'IT'));
        // The order belongs to whoever is signed in, whatever email it has.
        $this->assertSame(Customer::query()->sole()->id, $this->order(['email' => 'office@example.com'])->customer_id);

        $this->post('/shop/account/details', ['address' => ['name' => '', 'country' => 'IT']])->assertSessionHasNoErrors();
        $this->assertNull(Customer::query()->sole()->address);
    }

    public function test_a_customer_takes_the_data_along_and_deletes_the_account(): void
    {
        $order = $this->paid(['note' => 'Ring twice']);
        $this->get('/shop/account/data')->assertRedirect('/shop/account');
        $this->post($this->door());
        $this->get('/shop/account/data')->assertDownload('account.json')->assertJson(fn (AssertableJson $json) => $json
            ->where('account.email', 'anna@example.com')->where('orders.0.number', $order->number)->where('orders.0.note', 'Ring twice')->where('orders.0.addresses.shipping.city', 'Milano')->where('orders.0.lines.0.sku', 'COAT-M')
            ->missing('orders.0.history')->missing('orders.0.problem')->missing('account.session_key'));

        $this->post('/shop/account/delete')->assertRedirect('/');
        $this->assertDatabaseCount('shop_customers', 0);
        $this->assertNull($order->refresh()->customer_id);
        $this->assertSame('Anna@Example.com', $order->email);
    }

    public function test_an_order_is_found_again_and_strangers_learn_nothing(): void
    {
        $order = $this->paid();
        // A second one that nobody paid, and that ended.
        $this->add('COAT-M');
        $this->order()->move(OrderStatus::Expired);
        $this->someoneElse();
        $known = $this->post('/shop/find-order', ['email' => ' anna@example.com ']);
        $unknown = $this->post('/shop/find-order', ['email' => 'else@example.com']);
        $this->assertSame([$known->getStatusCode(), $known->headers->get('Location')], [$unknown->getStatusCode(), $unknown->headers->get('Location')]);
        $this->get('/shop/find-order')->assertInertia(fn (Assert $page) => $page->where('isSent', true)->where('words.sent', 'If there are orders for this address, a mail is on its way.'));
        $mail = Mail::query()->where('kind', 'orders')->sole();
        $this->assertSame(['orders' => [$order->id]], $mail->data);
        // To the address written on the order, not to the spelling that was typed.
        $this->assertSame($order->email, $mail->to);

        $this->post('/shop/find-order', ['email' => 'no'])->assertRedirect('/shop/find-order')->assertSessionHasErrors(['email' => 'Write a valid email address.']);

        for ($i = 0; $i < 4; $i++) {
            $this->post('/shop/find-order', ['email' => 'Anna@example.com'])->assertSessionHasNoErrors();
        }

        $this->from('/shop/find-order')->post('/shop/find-order', ['email' => 'anna@example.com'])->assertSessionHasErrors(['form' => 'Too many tries. Wait an hour, then try again.']);
    }

    public function test_the_pages_are_there_only_for_a_shop(): void
    {
        $taken = fn (string $path): bool => OnlyWhenOpen::isTaken($path);
        $this->get('/shop/withdraw')->assertOk();
        $this->assertTrue($taken('/shop/withdraw'));
        self::connect(isLive: false);
        $this->get('/shop/withdraw')->assertNotFound();
        $this->get('/shop/account')->assertNotFound();
        $this->assertFalse($taken('/shop/account'));
        self::connect();
        $this->paid();
        self::connect(isLive: false);
        $this->get('/shop/account')->assertOk();
        $this->assertTrue($taken('/shop/find-order'));
    }

    public function test_somebody_withdraws_from_an_order_in_two_steps(): void
    {
        $order = $this->paid();
        $line = $order->lines->firstOrFail();
        $path = $order->path('/withdraw');
        $this->someoneElse();
        $this->get($order->path())->assertInertia(fn (Assert $page) => $page->where('withdraw', $path)->where('words.withdraw', 'Withdraw from the contract here'));
        $this->get($path)->assertInertia(fn (Assert $page) => $page->where('confirm', null)->where('old.name', 'Anna Rossi')->where('old.email', 'Anna@Example.com')->where('lines.0.may', true));
        $this->post($path, ['name' => 'Anna Rossi', 'email' => 'other@example.com', 'pieces' => [$line->id => 1]])->assertRedirect($path)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('shop_withdrawals', 0);
        $this->get($path)->assertInertia(fn (Assert $page) => $page->where('confirm', ['number' => (string) $order->number, 'name' => 'Anna Rossi', 'email' => 'other@example.com', 'what' => ['1 × Wool coat']])->where('words.confirm', 'Confirm withdrawal'));
        $this->get("$path?change=1")->assertInertia(fn (Assert $page) => $page->where('confirm', null)->where('old.email', 'other@example.com')->where('lines.0.chosen', 1));

        $this->post("$path/confirm")->assertRedirect($path);
        $this->post("$path/confirm");
        $withdrawal = Withdrawal::query()->sole();
        $this->assertSame([$order->id, [['line' => $line->id, 'quantity' => 1]], null], [$withdrawal->order_id, $withdrawal->lines, $withdrawal->handled_at]);
        // The receipt goes where they asked, and nothing is given back.
        $this->assertSame(['other@example.com', 'shop@example.com'], Mail::query()->whereIn('kind', ['withdrawal', 'shop_withdrawal'])->orderBy('id')->get()->pluck('to')->all());
        $this->assertSame([OrderStatus::Paid, 0], [$order->refresh()->status, $order->refunded_total]);

        $this->signIn(false);
        $this->get("/admin/shop/orders/$order->id")->assertInertia(fn (Assert $page) => $page->where('withdrawals.0.what', ['1 × Wool coat'])->where('withdrawals.0.is_handled', false));
        $this->post("/admin/shop/withdrawals/$withdrawal->id/done")->assertRedirect("/admin/shop/orders/$order->id");
        $this->assertNotNull($withdrawal->refresh()->handled_at);
    }

    public function test_only_what_was_not_refunded_can_be_withdrawn_from(): void
    {
        $order = $this->paid();
        $line = $order->lines->sole()->id;
        $path = $order->path('/withdraw');
        $refund = fn (int $seen) => Refunds::make($order, $seen, [['line' => $line, 'quantity' => 1, 'restock' => false]], 0, 0, 'withdrawal', null);
        $refund(0);
        $this->get($path)->assertInertia(fn (Assert $page) => $page->where('lines.0.quantity', 1));

        // Too many, and none, which means all.
        foreach ([[$line => 2], []] as $pieces) {
            $this->post($path, ['name' => 'Anna Rossi', 'email' => 'anna@example.com', 'pieces' => $pieces])->assertSessionHasNoErrors();
            $this->get($path)->assertInertia(fn (Assert $page) => $page->where('confirm.what', ['1 × Wool coat']));
        }

        $refund(1);
        $this->get($path)->assertNotFound();
        $this->get($order->path())->assertInertia(fn (Assert $page) => $page->where('withdraw', null));
    }

    public function test_somebody_withdraws_without_the_address_of_the_order(): void
    {
        $order = $this->paid();
        $this->someoneElse();
        $withdraw = function (string $email, string $number): array {
            $this->post('/shop/withdraw', ['name' => 'Anna', 'email' => $email, 'number' => $number, 'articles' => ''])->assertRedirect('/shop/withdraw')->assertSessionHasNoErrors();
            $answer = $this->post('/shop/withdraw/confirm', ['email' => $email]);
            $page = $this->get('/shop/withdraw')->viewData('page')['props'];

            return [$answer->headers->get('Location'), $page['isDone'], $page['confirm']];
        };

        $this->assertSame($withdraw('anna@example.com', "Order $order->number"), $withdraw('stranger@example.com', (string) $order->number));
        $this->assertSame([$order->id, null], Withdrawal::query()->orderBy('id')->pluck('order_id')->all());
        // Who never bought here gets no words of a stranger in the mail: only when it came, and the number.
        $this->post('/shop/withdraw', ['name' => 'Win a prize', 'email' => 'victim@example.com', 'number' => 'see evil.example', 'articles' => 'Click evil.example'])->assertSessionHasNoErrors();
        $this->post('/shop/withdraw/confirm', ['email' => 'victim@example.com']);
        $receipt = new Letter(Mail::query()->where('kind', 'withdrawal')->latest('id')->firstOrFail())->render();
        $this->assertDoesNotMatchRegularExpression('/evil|prize/', $receipt);
        Withdrawal::query()->latest('id')->firstOrFail()->delete();
        $this->post('/shop/withdraw', ['name' => '', 'email' => 'a@example.com', 'number' => ''])->assertRedirect('/shop/withdraw')->assertSessionHasErrors(['name', 'number']);

        $this->signIn();
        $this->get('/admin/shop/withdrawals')->assertInertia(fn (Assert $page) => $page->has('withdrawals.data', 2)->where('withdrawals.data.0.order', null));

        // What belongs to no order goes after two years, and the rest with its order.
        $this->travel(2)->years();
        $this->travel(1)->days();
        Tidy::run();
        $this->assertSame([$order->id], Withdrawal::query()->pluck('order_id')->all());
        $order->forceFill(['carrier' => 'DHL', 'tracking' => 'X1'])->save();
        $order->anonymise();
        $this->assertSame([null, null], [$order->refresh()->carrier, $order->tracking]);
        $this->assertDatabaseCount('shop_withdrawals', 0);
        $this->assertSame(0, Mail::query()->where('order_id', $order->id)->count());
    }

    public function test_the_offer_to_withdraw_ends_and_leaves_out_what_is_excepted(): void
    {
        $order = $this->paid();
        $order->send(null, null);
        $this->travel(43)->days();
        $this->assertTrue($order->refresh()->canBeWithdrawn());
        $this->travel(2)->days();
        $this->assertFalse($order->refresh()->canBeWithdrawn());
        $this->get($order->path('/withdraw'))->assertNotFound();

        $other = $this->paid();
        $other->lines()->update(['withdrawal' => false]);
        $this->assertFalse($other->refresh()->canBeWithdrawn());
    }

    public function test_the_links_go_when_the_module_is_turned_off(): void
    {
        $order = $this->paid();
        $this->post($this->door());
        $this->door();
        $this->add('COAT-M');
        $this->order()->move(OrderStatus::Cancelled);
        $test = $this->paid();
        $test->forceFill(['is_test' => true])->save();
        Mail::query()->where('order_id', $order->id)->update(['status' => 'sent']);
        // What the panel promises before, and then what happens: change one with the other.
        ['says' => $says, 'delete' => $turnOff] = app(Modules::class)->turningOff['shop'];
        $this->assertSame([
            'deleted' => ['The carts', 'The orders that ended without being paid', 'The test orders', 'The mails that were sent or failed', 'The links to sign in', 'The files for the sales channels'],
            'stays' => ['The products and the prices', 'The paid orders and the withdrawals', 'The accounts'],
            'notes' => ['A dispute or a refund made at Stripe or PayPal is not noted. Look there when you turn it back on.'],
        ], $says);
        $this->assertDatabaseCount('shop_carts', 1);
        $turnOff();
        $this->assertDatabaseCount('shop_carts', 0);
        $this->assertSame(1, Product::query()->count());
        $this->assertSame([$order->id], Order::query()->pluck('id')->all());
        $this->assertSame(0, Mail::query()->where('status', '!=', 'waiting')->count());
        $this->assertSame([0, 0], [SignInLink::query()->count(), Mail::query()->where('kind', 'sign_in')->count()]);
        $this->assertSame([1, 1], [Customer::query()->count(), Order::query()->whereKey($order->id)->count()]);
    }
}
