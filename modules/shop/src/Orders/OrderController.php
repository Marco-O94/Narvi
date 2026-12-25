<?php

namespace Narvi\Shop\Orders;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Site\PageController;
use App\Models\Page;
use App\PublicPage;
use App\Site;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Narvi\Payments\HostedProvider;
use Narvi\Payments\Klarna;
use Narvi\Payments\Money;
use Narvi\Payments\PaymentStatus;
use Narvi\Payments\Providers;
use Narvi\Payments\ProviderUnreachable;
use Narvi\Payments\Stripe;
use Narvi\Shop\Blocks;
use Narvi\Shop\Checkout\CheckoutController;
use Narvi\Shop\Checkout\Vat;
use Narvi\Shop\Checkout\Way;
use Narvi\Shop\Payments\Payment;
use Narvi\Shop\Payments\Payments;
use Narvi\Shop\PublicController;
use Narvi\Shop\Shop;
use Symfony\Component\HttpFoundation\Response;

/**
 * The pages of an order for who bought it. Whoever knows the secret in the address sees it, so nothing measures these pages and nothing keeps them.
 */
class OrderController extends Controller
{
    /** The words beside what amounts() gives. */
    public const array AMOUNTS = ['discount', 'shipping', 'total'];

    /** In the session: the order that this browser just came back to from the provider. */
    private const string RETURNED = 'shop.returned';

    /** In the session: the paid order to thank for. */
    private const string PAID = 'shop.paid';

    public function show(Request $request, PublicPage $public): Response
    {
        $order = Order::withSecret((string) $request->route('secret'));

        if ($order === null) {
            return app(PageController::class)($request);
        }

        $payment = $order->payments()->first();
        $hasReturned = $request->session()->get(self::RETURNED) === $order->id;

        if ($order->status === OrderStatus::Pending && $payment !== null && in_array($payment->status, [PaymentStatus::Open, PaymentStatus::Processing], true)) {
            Payments::ask($payment);
            $order->refresh();
            $payment->refresh();
        }

        if ($hasReturned && $order->status === OrderStatus::Paid) {
            return $this->toThanks($request, $order);
        }

        $isWaiting = $order->status === OrderStatus::Pending && $payment !== null && ($payment->status === PaymentStatus::Processing || ($hasReturned && $payment->status === PaymentStatus::Open));
        $state = match (true) {
            $isWaiting => $payment->status === PaymentStatus::Processing ? 'processing' : 'waiting',
            $order->status === OrderStatus::Pending && in_array($payment?->status, [PaymentStatus::Failed, PaymentStatus::Expired, PaymentStatus::Review], true) => $payment->status === PaymentStatus::Review ? 'review' : 'failed',
            default => $order->status->value,
        };
        $choices = ! $isWaiting && Payments::canTryAgain($order) ? Shop::providers($request) : [];
        $language = $order->language;
        $words = Blocks::words('order', $language);

        return $public->show($request, new Page(['path' => $order->path(), 'title' => $words['title'], 'language' => $language, 'noindex' => true]), 'modules/shop/site/order', [
            'order' => [
                ...$this->shown($order, $language),
                'state' => $state,
                'stateText' => $words['states'][self::isCollected($order) ? 'collected' : $state],
                // The page asks again by itself.
                'isWaiting' => $state === 'waiting',
            ],
            'providers' => app(Providers::class)->choices($choices, $language, isset($choices[Stripe::NAME]) && Payment::klarna($order) === true),
            'pay' => $choices === [] ? null : $order->path('/pay'),
            'withdraw' => $order->canBeWithdrawn() ? $order->path('/withdraw') : null,
            'giveUp' => $order->status === OrderStatus::Pending && ! $isWaiting && $payment?->status !== PaymentStatus::Review ? $order->path('/give-up') : null,
            'words' => $words,
        ], measured: false);
    }

    /**
     * Where the provider sends the visitor back. Nothing in this address is believed: the server asks the provider.
     */
    public function return(Request $request): Response
    {
        $order = Order::withSecret((string) $request->route('secret'));

        if ($order === null) {
            return app(PageController::class)($request);
        }

        if (($payment = $order->payments()->first()) !== null) {
            Payments::ask($payment);
        }

        $request->session()->put(self::RETURNED, $order->id);

        return $order->refresh()->status === OrderStatus::Paid ? $this->toThanks($request, $order) : redirect($order->path(), 303);
    }

    public function pay(Request $request, Providers $providers): Response
    {
        $order = Order::withSecret((string) $request->route('secret'));

        if ($order === null) {
            return app(PageController::class)($request);
        }

        $connected = Shop::providers($request);
        $choice = $request->input('provider');
        $provider = is_string($choice) ? Providers::behind($choice) : '';

        if (! is_string($choice) || ! isset($connected[$provider]) || $providers->of($provider)?->isTest($connected[$provider]) !== $order->is_test) {
            throw self::refusal('cannot_pay', $order);
        }

        if ($choice === Klarna::NAME && Payment::klarna($order) !== true) {
            throw ValidationException::withMessages(['form' => HostedProvider::word('no_klarna', $order->language)])->redirectTo($order->path());
        }

        try {
            $payment = Payments::tryAgain($order, $choice);
        } catch (ProviderUnreachable) {
            throw self::refusal('no_answer', $order);
        }

        $request->session()->forget(self::RETURNED);

        if ($payment === null && $order->refresh()->status === OrderStatus::Pending) {
            throw self::refusal('cannot_pay', $order);
        }

        return $payment === null ? redirect($order->path(), 303) : CheckoutController::handOver($payment);
    }

    public function giveUp(Request $request): Response
    {
        $order = Order::withSecret((string) $request->route('secret'));

        if ($order === null) {
            return app(PageController::class)($request);
        }

        try {
            $isOver = Payments::giveUp($order);
        } catch (ProviderUnreachable) {
            throw self::refusal('no_answer', $order);
        }

        // The cart still has everything. An order that was paid in the meantime says so on its page.
        return redirect($isOver ? Shop::path($order->language, 'cart') : $order->path(), 303);
    }

    /**
     * For the order that this browser just paid. The address says nothing of it, so the page is measured like any other: a tool there can read the whole page, so
     * it says nothing of who bought and has no address with the secret.
     */
    public function thanks(Request $request, PublicPage $public): Response
    {
        $order = Order::query()->firstWhere('id', $request->session()->get(self::PAID));
        $language = (string) PublicController::languageOf($request->route('language'));

        if ($order === null || $order->paid_at === null) {
            return redirect(Site::home($language), 303);
        }

        $words = [...Blocks::words('thanks', $language), ...Arr::only(Blocks::words('order', $language), ['quantity', ...self::AMOUNTS])];

        return $public->show($request, new Page(['path' => Shop::path($language, 'thanks'), 'title' => $words['title'], 'language' => $language, 'noindex' => true]), 'modules/shop/site/thanks', [
            'order' => Arr::only($this->shown($order, $language), ['number', 'isTest', 'lines', 'amounts']),
            'href' => Shop::path($language, 'thanks/order'),
            'account' => Shop::path($language, 'account'),
            // "purchase" for the tools in the browser. The server says it too, with the same number. A test is none.
            'event' => $order->number === null ? null : Payments::purchase($order),
            'words' => $words,
        ]);
    }

    /**
     * From the thanks to the page of that order.
     */
    public function thanked(Request $request): RedirectResponse
    {
        $order = Order::query()->firstWhere('id', $request->session()->get(self::PAID));

        return redirect($order?->path() ?? Site::home((string) PublicController::languageOf($request->route('language'))), 303);
    }

    /**
     * What is added to the prices of the goods, and the VAT inside, as a visitor reads it.
     *
     * @param  int|null  $shipping  null when nobody chose a way
     * @param  list<array{rate: int, goods: int, shipping: int, gross: int, vat: int}>  $vat
     * @return array{discount: string|null, shipping: string|null, total: string, vat: list<string>}
     */
    public static function amounts(int $discount, ?int $shipping, int $total, array $vat, string $currency, string $language): array
    {
        $price = fn (int $amount): string => Money::shown($amount, $currency, $language);

        return [
            'discount' => $discount === 0 ? null : $price(-$discount),
            'shipping' => $shipping === 0 ? Blocks::word('order.free', $language) : ($shipping === null ? null : $price($shipping)),
            'total' => $price($total),
            // "22 %" or "5,5 %", as the language writes it.
            'vat' => array_map(fn (array $row): string => Blocks::word('order.vat', $language, ['rate' => self::percent($row['rate'], $language), 'amount' => $price($row['vat'])]), $vat),
        ];
    }

    public static function nameOf(Order $order, string $language): string
    {
        return $order->number === null ? Blocks::word('order.title', $language) : Blocks::word('order.number', $language, ['number' => $order->number]);
    }

    public static function dayOf(Order $order, string $language): string
    {
        return Blocks::day($order->placed_at->copy()->setTimezone(Shop::settings()['timezone']), $language);
    }

    /**
     * How it stands, for a list. The page of the order looks closer.
     */
    public static function stateOf(Order $order): string
    {
        $isUnderWay = $order->status === OrderStatus::Pending && $order->payments()->where('status', PaymentStatus::Processing)->exists();

        return match (true) {
            $isUnderWay => 'processing',
            self::isCollected($order) => 'collected',
            default => $order->status->value,
        };
    }

    /**
     * Handed over in the shop, so nothing is on its way.
     */
    private static function isCollected(Order $order): bool
    {
        return $order->status === OrderStatus::Shipped && ($order->shipping['kind'] ?? null) === 'pickup';
    }

    /**
     * Where it is sent, a line each. None for a pickup.
     *
     * @return list<string>
     */
    public static function address(Order $order, string $language): array
    {
        $address = $order->addresses()->where('kind', 'shipping')->first()?->data;

        return $address === null ? [] : array_values(array_filter([
            $address['name'], $address['company'], $address['line1'], $address['line2'],
            trim("{$address['postcode']} {$address['city']} ".($address['region'] === null ? '' : "({$address['region']})")),
            Vat::countries($language, [(string) $address['country']])[$address['country']],
        ]));
    }

    private static function percent(int $rate, string $language): string
    {
        // Hundredths, as the cents of an amount.
        $text = rtrim(rtrim(Money::decimal($rate, 'EUR'), '0'), '.');

        return str_starts_with($language, 'en') ? $text : str_replace('.', ',', $text);
    }

    private function toThanks(Request $request, Order $order): RedirectResponse
    {
        $request->session()->forget(self::RETURNED);
        $request->session()->put(self::PAID, $order->id);

        return redirect(Shop::path($order->language, 'thanks'), 303);
    }

    /**
     * @return array<string, mixed>
     */
    private function shown(Order $order, string $language): array
    {
        $price = fn (int $amount): string => Money::shown($amount, $order->currency, $language);
        $payment = $order->paidBy();

        return [
            'number' => $order->number,
            'isTest' => $order->is_test,
            'day' => self::dayOf($order, $language),
            'email' => $order->email,
            'lines' => $order->lines->map(fn (OrderLine $line): array => [
                'id' => $line->id,
                'title' => $line->title,
                'options' => $line->options,
                'image' => $line->picture,
                'quantity' => $line->quantity,
                'price' => $price($line->unit_price),
                'total' => $price($line->total),
                'note' => $line->available_on === null ? null : Blocks::word('cart.later', $language, ['day' => Blocks::day($line->available_on, $language)]),
            ])->all(),
            'amounts' => self::amounts($order->discount_total, $order->shipping === null ? null : $order->shipping_total, $order->total, $order->vat, $order->currency, $language),
            'paidWith' => $payment === null ? null : app(Providers::class)->paidWith($payment->provider, $language, $payment->method),
            'refunded' => $order->refunded_total === 0 ? null : $price($order->refunded_total),
            'way' => $order->shipping === null ? null : Way::shown($order->shipping, $language),
            'address' => self::address($order, $language),
        ];
    }

    private static function refusal(string $word, Order $order): ValidationException
    {
        return ValidationException::withMessages(['form' => Blocks::word("order.$word", $order->language)])->redirectTo($order->path());
    }
}
