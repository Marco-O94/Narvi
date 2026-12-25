<?php

namespace Narvi\Shop\Tests;

use App\Models\Page;
use App\Site;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail as Mailer;
use Inertia\Testing\AssertableInertia as Assert;
use Narvi\Payments\PaymentStatus;
use Narvi\Payments\SeenStatus;
use Narvi\Payments\Tests\PretendProvider;
use Narvi\Shop\Blocks;
use Narvi\Shop\Customers\SignInLink;
use Narvi\Shop\Customers\Withdrawal;
use Narvi\Shop\Mails\Mail;
use Narvi\Shop\Orders\Order;
use Narvi\Shop\Orders\OrderStatus;
use Narvi\Shop\Orders\Tidy;
use Narvi\Shop\Payments\Payments;
use Narvi\Shop\Payments\Refunds;
use Narvi\Shop\Shop;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

require_once __DIR__.'/SellingTestCase.php';

class MailTest extends SellingTestCase
{
    /**
     * @param  array<string, mixed>  $values
     */
    private function paid(array $values = []): Order
    {
        self::publicCoat(['variants' => [['sku' => 'COAT-M', 'options' => ['M'], 'stock' => 9]]]);
        $this->add('COAT-M', 2);
        $order = $this->order($values);
        PretendProvider::$status = SeenStatus::Paid;
        Payments::settle($order->payments()->firstOrFail());

        return $order->refresh();
    }

    /**
     * @return list<Email> what left since the last time
     */
    private function sent(): array
    {
        Mail::sendAll();
        $transport = Mailer::mailer('array')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);
        $messages = $transport->messages()->map(fn (SentMessage $message) => $message->getOriginalMessage())->all();
        $transport->flush();

        return array_values(array_filter($messages, fn (RawMessage $message): bool => $message instanceof Email));
    }

    public function test_a_paid_order_is_confirmed_with_what_the_law_asks(): void
    {
        $guarantee = Page::factory()->create(['title' => 'Guarantee', 'path' => '/guarantee'])->id;
        self::selling(['orders_email' => 'orders@example.com', 'guarantee_page' => $guarantee, 'vat_note' => 'A note on VAT.', 'seller' => ['name' => 'Rossi srl', 'address' => "Via Po 1\nTorino", 'email' => 'shop@example.com', 'phone' => '+39 011', 'tax_number' => 'IT123']]);
        $order = $this->paid(['note' => '<b>Ring</b> [twice](https://evil.example)', 'shipping' => [...self::ADDRESS, 'name' => '<img src=x>']]);
        [$toBuyer, $toShop] = $this->sent();

        $this->assertSame('Anna@Example.com', $toBuyer->getTo()[0]->getAddress());
        $this->assertSame('shop@example.com', $toBuyer->getReplyTo()[0]->getAddress());
        $this->assertSame("Order $order->number is confirmed", $toBuyer->getSubject());
        $text = (string) $toBuyer->getTextBody();

        foreach (['2 × Wool coat, Size: M (COAT-M): €200.00', 'of which VAT 22%: €36.07', 'A note on VAT.', 'Paid with: Pretend', 'Courier', 'Via Roma 1', 'within 14 days', 'You pay to send', 'https://example.com'.$order->path('/withdraw'), 'https://example.com/guarantee', 'Rossi srl', '+39 011', 'IT123', 'not an invoice', 'shop@example.com'] as $needed) {
            $this->assertStringContainsString($needed, $text);
        }

        $html = (string) $toBuyer->getHtmlBody();
        $this->assertStringContainsString('&lt;img src=x&gt;', $html);
        $this->assertStringNotContainsString('<img', $html);
        // The conditions as they were at the order, also when the page changes later.
        $file = $toBuyer->getAttachments()[0];
        $this->assertSame('conditions.txt', $file->getFilename());
        $this->assertSame([DB::table('shop_terms')->where('hash', $order->terms_hash)->value('text')], [$file->getBody()]);
        $this->assertStringContainsString('# ', $file->getBody());

        $this->assertSame('orders@example.com', $toShop->getTo()[0]->getAddress());
        $this->assertStringContainsString('[twice](https://evil.example)', (string) $toShop->getTextBody());
        $this->assertStringContainsString('&lt;b&gt;Ring&lt;/b&gt;', (string) $toShop->getHtmlBody());
        $this->assertStringContainsString("https://example.com/admin/shop/orders/$order->id", (string) $toShop->getTextBody());
        $this->assertSame([], $this->sent());
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function languages(): array
    {
        return ['English' => ['en', 'See the order', 'Sign in'], 'Italian' => ['it', 'Vedi l’ordine', 'Entra'], 'one without words' => ['fr', 'See the order', 'Sign in']];
    }

    #[DataProvider('languages')]
    public function test_each_mail_is_written_in_the_language_of_the_buyer(string $language, string $see, string $enter): void
    {
        $order = $this->paid();
        $order->update(['language' => $language]);
        Mail::query()->delete();
        $withdrawal = Withdrawal::query()->create(['order_id' => $order->id, 'number' => '1001', 'name' => 'Anna', 'email' => 'anna@example.com', 'lines' => [['line' => $order->lines->firstOrFail()->id, 'quantity' => 1]], 'language' => $language, 'sent_at' => now()]);
        $data = [
            'refunded' => ['amount' => 1000, 'currency' => 'EUR'], 'withdrawal' => ['withdrawal' => $withdrawal->id], 'shop_withdrawal' => ['withdrawal' => $withdrawal->id],
            'orders' => ['orders' => [$order->id]], 'sign_in' => ['path' => '/shop/account/enter/abc'],
        ];

        $messages = [];

        foreach (Mail::KINDS as $kind) {
            foreach ($kind === 'shop_problem' ? Order::PROBLEMS : [null] as $problem) {
                // An order about which this mail is true.
                $isWaiting = in_array($kind, ['processing', 'payment_failed'], true);
                $order->update(['status' => $isWaiting ? OrderStatus::Pending : OrderStatus::Paid, 'pay_until' => $isWaiting ? now()->addDay() : null, 'problem' => $problem]);
                $order->payments()->update(['status' => $kind === 'processing' ? PaymentStatus::Processing : ($isWaiting ? PaymentStatus::Failed : PaymentStatus::Paid)]);
                Mail::add($kind, "$kind$problem", 'anna@example.com', $language, $order, $problem === null ? $data[$kind] ?? null : ['problem' => $problem]);
                array_push($messages, ...$this->sent());
            }
        }

        $this->assertSame([], Mail::query()->where('status', '!=', 'sent')->pluck('kind', 'error')->all());
        $this->assertCount(count(Mail::KINDS) - 1 + count(Order::PROBLEMS), $messages);
        $all = '';

        foreach ($messages as $message) {
            $all .= $message->getSubject()."\n".$message->getTextBody()."\n";
            $this->assertStringNotContainsString('Anna', (string) $message->getSubject());
        }

        // Every word is there, and each value was filled in.
        $this->assertStringNotContainsString('site.mail', $all);
        $this->assertDoesNotMatchRegularExpression('/(?<=\s):[a-z]+/', $all);
        $this->assertStringContainsString($see, $all);
        $this->assertStringContainsString("$enter: https://example.com/shop/account/enter/abc", $all);
    }

    public function test_each_change_of_an_order_tells_the_buyer_once(): void
    {
        $order = $this->paid();
        $this->assertSame(['confirmation', 'shop_order'], array_map(fn (Mail $mail): string => $mail->kind, Mail::query()->orderBy('id')->get()->all()));
        $this->sent();

        $order->send('DHL', 'https://track.example/1');
        $order->move(OrderStatus::Paid, ['undone' => true]);
        // It had not left yet.
        $this->assertSame([], $this->sent());

        $order->send('DHL', 'javascript:alert(1)');
        $text = implode('', array_map(fn (Email $mail): string => (string) $mail->getTextBody(), $this->sent()));
        $this->assertStringContainsString('Sent with: DHL', $text);
        $this->assertStringContainsString('To follow it: javascript:alert(1)', $text);

        $order->flag('dispute');
        $this->assertSame(['shop@example.com'], array_map(fn (Email $mail): string => $mail->getTo()[0]->getAddress(), $this->sent()));
    }

    public function test_a_mail_that_was_late_asks_nobody_to_pay_again_what_is_paid(): void
    {
        $order = $this->paid();
        Mail::query()->delete();
        $order->update(['status' => OrderStatus::Pending, 'pay_until' => now()->addDay()]);
        $order->payments()->update(['status' => PaymentStatus::Processing]);
        $order->tell('processing');
        $order->payments()->update(['status' => PaymentStatus::Failed]);
        $order->tell('payment_failed', ['payment' => 'x']);
        $this->travel(5)->hours();
        // The first one is not true any more, and the second says until when, not for how long.
        [$mail] = $all = $this->sent();
        $this->assertCount(1, $all);
        $this->assertStringContainsString('You can pay again until '.Blocks::day($order->pay_until ?? now(), 'en'), (string) $mail->getTextBody());

        $failed = Mail::query()->sole();
        $order->tell('payment_failed', ['payment' => 'y']);
        $order->move(OrderStatus::Paid);
        $this->assertSame(['confirmation', 'shop_order'], array_values(array_diff(Mail::query()->orderBy('id')->pluck('kind')->all(), ['payment_failed'])));
        $this->assertCount(2, $this->sent());
        $this->assertSame([$failed->id], Mail::query()->where('kind', 'payment_failed')->pluck('id')->all());
        $this->signIn();
        $this->post("/admin/shop/orders/$order->id/mails/$failed->id/again")->assertSessionHasErrors('mail');
    }

    public function test_a_payment_that_did_not_arrive_is_told_also_when_the_order_cannot_be_paid_any_more(): void
    {
        self::publicCoat(['variants' => [['sku' => 'COAT-M', 'options' => ['M'], 'stock' => 9]]]);
        $this->add('COAT-M', 2);
        $order = $this->order();
        $see = function (SeenStatus $status) use ($order): void {
            PretendProvider::$status = $status;
            Payments::settle($order->payments()->firstOrFail());
        };
        $isLate = function (): void {
            [$mail] = $all = $this->sent();
            $this->assertCount(1, $all);
            $this->assertStringContainsString('This order cannot be paid any more', (string) $mail->getTextBody());
            $this->assertStringNotContainsString('pay again', (string) $mail->getTextBody());
        };
        $see(SeenStatus::Processing);
        $this->sent();
        $see(SeenStatus::Failed);

        // The schedule stood still for two days, and then the order ended before the mail went.
        $this->travel(2)->days();
        Payments::checkAll();
        $this->assertSame(OrderStatus::Expired, $order->refresh()->status);
        $isLate();
        $this->signIn();
        $mail = Mail::query()->where('kind', 'payment_failed')->sole();
        $this->post("/admin/shop/orders/$order->id/mails/$mail->id/again")->assertSessionHasNoErrors();
        $isLate();

        // Money that may still come is not said to be lost.
        $order->payments()->update(['check_at' => now()->addHour()]);
        $this->post("/admin/shop/orders/$order->id/mails/$mail->id/again")->assertSessionHasErrors('mail');
    }

    public function test_the_buyer_hears_that_the_last_try_to_pay_failed(): void
    {
        self::publicCoat(['variants' => [['sku' => 'COAT-M', 'options' => ['M'], 'stock' => 9]]]);
        $this->add('COAT-M', 2);
        $order = $this->order();

        foreach (range(1, 4) as $try) {
            $this->travel(1)->minutes();
            $this->assertNotNull(Payments::tryAgain($order, 'pretend'));
        }

        foreach ([SeenStatus::Processing, SeenStatus::Failed] as $status) {
            PretendProvider::$status = $status;
            Payments::settle($order->payments()->firstOrFail());
        }

        $this->assertSame(OrderStatus::Pending, $order->refresh()->status);
        [$mail] = $all = $this->sent();
        $this->assertCount(1, $all);
        $this->assertStringContainsString('This order cannot be paid any more', (string) $mail->getTextBody());
    }

    public function test_a_refund_names_the_articles_that_it_is_for(): void
    {
        $order = $this->paid();
        $this->sent();
        Refunds::make($order, 0, [['line' => $order->lines->sole()->id, 'quantity' => 1, 'restock' => false]], 0, 0, 'withdrawal', null);
        $text = (string) $this->sent()[0]->getTextBody();
        $this->assertStringContainsString('We gave €100.00 back to you.', $text);
        $this->assertStringContainsString('1 × Wool coat, Size: M (COAT-M)', $text);

        Refunds::make($order, 1, [], 0, 500, 'agreement', null);
        $this->assertStringNotContainsString('Wool coat', (string) $this->sent()[0]->getTextBody());
    }

    public function test_a_test_says_so_and_an_order_that_was_never_paid_says_nothing(): void
    {
        $this->signIn();
        self::connect(isLive: false);
        $this->paid();
        $this->assertStringStartsWith('[Test] ', (string) $this->sent()[0]->getSubject());

        PretendProvider::$status = SeenStatus::Open;
        $this->add('COAT-M');
        $this->order()->move(OrderStatus::Cancelled);
        $this->assertSame([], $this->sent());
    }

    public function test_a_mail_server_that_is_down_stops_no_order_and_is_tried_again(): void
    {
        $this->breakMailer(new TransportException('550 no such user anna@example.com', 550));
        Log::shouldReceive('error')->times(12)->withArgs(fn (string $message, array $context): bool => ! str_contains($message.json_encode($context), 'example.com'));
        $order = $this->paid();
        $this->assertSame(OrderStatus::Paid, $order->status);

        foreach ([0, 1, 5, 25, 125, 625] as $minutes) {
            if ($minutes > 0) {
                $this->travel($minutes)->minutes();
                $this->travel(-1)->seconds();
                $tries = Mail::query()->sum('tries');
                Mail::sendAll();
                $this->assertEquals($tries, Mail::query()->sum('tries'));
                $this->travel(1)->seconds();
            }

            Mail::sendAll();
        }

        $mail = Mail::query()->where('kind', 'confirmation')->sole();
        $this->assertSame(['failed', 6, 'The mail server refused it, with the code 550.'], [$mail->status, $mail->tries, $mail->error]);
        $this->assertSame(OrderStatus::Paid, $order->refresh()->status);

        $this->signIn(false);
        $this->get('/admin/shop/orders')->assertInertia(fn (Assert $page) => $page->where('orders.data.0.has_failed_mail', true));
        $this->post("/admin/shop/orders/$order->id/mails/$mail->id/again")->assertSessionHasNoErrors();
        $this->post("/admin/shop/orders/$order->id/mails/$mail->id/again")->assertSessionHasErrors('mail');
        Mailer::forgetMailers();
        config(['mail.default' => 'array']);
        $this->assertCount(1, $this->sent());
        $this->assertSame('sent', $mail->refresh()->status);

        $this->travel(31)->days();
        Tidy::run();
        $this->assertDatabaseCount('shop_mails', 0);
    }

    public function test_nobody_reads_an_address_or_a_link_in_the_database(): void
    {
        $this->paid();
        $token = SignInLink::add('anna@example.com', 'en');
        Mail::add('sign_in', 'x', 'anna@example.com', 'en', data: ['path' => "/shop/account/enter/$token"]);
        $stored = strtolower((string) json_encode([DB::table('shop_mails')->get(), DB::table('shop_sign_in_links')->get()]));
        // Not only "anna": four letters can turn up by chance in the encrypted text.
        $this->assertStringNotContainsString('anna@example', $stored);
        $this->assertStringNotContainsString(strtolower($token), $stored);
    }

    public function test_a_shop_that_cannot_send_mails_does_not_sell(): void
    {
        $this->assertSame([], Shop::missing());
        $this->app->detectEnvironment(fn (): string => 'production');
        config(['mail.default' => 'log']);
        $this->assertSame(['mail'], Shop::missing());
        config(['mail.default' => 'smtp']);
        $this->assertSame([], Shop::missing());

        DB::table('shop_counters')->where('name', Mail::LAST_RUN)->delete();
        $this->assertSame(['scheduler'], Shop::missing());
        Mail::sendAll();
        $this->assertSame([], Shop::missing());
        $this->travel(61)->minutes();
        $this->assertSame(['scheduler'], Shop::missing());

        $this->assertSame(['guarantee', 'phone', 'withdraw', 'message'], Shop::advice());
        Site::current()->save(['footer' => [(object) ['id' => 'f', 'type' => 'core/text', 'version' => 1, 'props' => (object) ['text' => '[Withdraw](/shop/withdraw)'], 'children' => []]]]);
        $this->assertSame(['guarantee', 'phone', 'message'], Shop::advice());
    }

    private function breakMailer(TransportException $exception): void
    {
        $transport = $this->createStub(TransportInterface::class);
        $transport->method('send')->willThrowException($exception);
        Mailer::extend('broken', fn (): TransportInterface => $transport);
        config(['mail.mailers.broken' => ['transport' => 'broken'], 'mail.default' => 'broken']);
    }
}
