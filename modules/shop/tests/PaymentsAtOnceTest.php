<?php

namespace Narvi\Shop\Tests;

use App\Events\EventConfirmed;
use Closure;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Narvi\Core\Modules\Modules;
use Narvi\Payments\PaymentMessage;
use Narvi\Payments\Providers;
use Narvi\Payments\SeenStatus;
use Narvi\Payments\Tests\PretendProvider;
use Narvi\Shop\Orders\Order;
use Narvi\Shop\Orders\OrderStatus;
use Narvi\Shop\Payments\Payments;
use Narvi\Shop\Payments\Refunds;
use Tests\AtOnce;

require_once __DIR__.'/SellingTestCase.php';

/**
 * What several processes do to one order at the same moment.
 */
class PaymentsAtOnceTest extends SellingTestCase
{
    use AtOnce;

    private Order $order;

    protected function setUp(): void
    {
        parent::setUp();
        PretendProvider::$level = 0;
        self::publicCoat();
        $this->add('COAT-M', 2)->assertSessionHasNoErrors();
        $this->order = $this->order();
    }

    public function test_the_same_message_four_times_at_once_pays_once(): void
    {
        $this->order->update(['visit' => ['tools' => ['demo/counter'], 'address' => 'https://example.com/', 'ip' => null, 'agent' => 'x', 'cookies' => []]]);
        $payment = $this->order->payments->sole();

        $answers = $this->atOnce('message', array_fill(0, 4, ['evt_1', $payment->id]));
        $this->assertSame([200, 200, 200, 200], array_column($answers, 'status'));
        $this->assertSame([0, 0, 0, 1], collect($answers)->pluck('purchases')->sort()->values()->all());

        $this->order->refresh();
        $this->assertSame([OrderStatus::Paid, 1001, null, null], [$this->order->status, $this->order->number, $this->order->problem, $this->order->visit]);
        $this->assertSame(['placed', 'paid'], $this->order->history()->pluck('what')->all());
        $this->assertSame(1, $this->order->mails()->where('kind', 'confirmation')->count());
        $this->assertSame(1, PaymentMessage::query()->whereNotNull('handled_at')->count());
        $this->assertDatabaseHas('shop_variants', ['sku' => 'COAT-M', 'stock' => 1]);
    }

    public function test_two_refunds_that_saw_the_same_are_one(): void
    {
        PretendProvider::$status = SeenStatus::Paid;
        Payments::settle($this->order->payments->sole());

        $answers = $this->atOnce('refund', [[$this->order->id], [$this->order->id]]);
        sort($answers);
        $this->assertSame(['done', 'refused'], $answers);
        $this->assertSame([500, 1], [$this->order->refresh()->refunded_total, $this->order->refunds()->count()]);
    }

    /**
     * @return Closure(): array{status: int, purchases: int}
     */
    public static function message(Application $app, string $id, string $payment): Closure
    {
        self::prepare($app);
        PretendProvider::$status = SeenStatus::Paid;
        $purchases = 0;
        Event::listen(function (EventConfirmed $event) use (&$purchases): void {
            $purchases++;
        });

        return function () use ($app, $id, $payment, &$purchases): array {
            $answer = $app->make(Kernel::class)->handle(Request::create('/shop/payments/pretend/messages', 'POST', ['id' => $id, 'payment' => $payment]));

            return ['status' => $answer->getStatusCode(), 'purchases' => $purchases];
        };
    }

    /**
     * @return Closure(): string
     */
    public static function refund(Application $app, int $order): Closure
    {
        self::prepare($app);

        return function () use ($order): string {
            try {
                return Refunds::make(Order::query()->findOrFail($order), 0, [], 0, 500, 'agreement', null)->status->value;
            } catch (ValidationException) {
                return 'refused';
            }
        };
    }

    private static function prepare(Application $app): void
    {
        $app->make(Modules::class)->load($app, 'shop');
        $app->make(Providers::class)->add('pretend', PretendProvider::class);
        [PretendProvider::$level, PretendProvider::$delay] = [0, 200];
    }
}
