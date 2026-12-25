<?php

namespace Narvi\Shop\Checkout;

use App\Http\Controllers\Controller;
use App\Measurement;
use App\Models\Page;
use App\PublicPage;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator as Validate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Narvi\Payments\Klarna;
use Narvi\Payments\Money;
use Narvi\Payments\PaymentStatus;
use Narvi\Payments\Providers;
use Narvi\Payments\Stripe;
use Narvi\Shop\Blocks;
use Narvi\Shop\Customers\Customer;
use Narvi\Shop\Orders\OrderController;
use Narvi\Shop\Payments\Payment;
use Narvi\Shop\Payments\Payments;
use Narvi\Shop\PublicController;
use Narvi\Shop\Selling;
use Narvi\Shop\Shop;
use Symfony\Component\HttpFoundation\Response;

class CheckoutController extends Controller
{
    /** The rules of an email. */
    public const array EMAIL = ['bail', 'required', 'string', 'max:254', 'email:rfc', 'regex:/^\P{Cc}*$/Du'];

    private const array ADDRESS = ['name', 'company', 'line1', 'line2', 'postcode', 'city', 'region'];

    public function show(Request $request, PublicPage $public): Response
    {
        $language = (string) PublicController::languageOf($request->route('language'));
        $cart = Cart::of($request);
        $delivered = Delivery::countries();
        $pickups = Delivery::pickups();
        // Who comes to the shop is always there, also when nothing is sent to its country.
        $home = (string) Selling::current()['country'];
        $countries = Vat::countries($language, array_values(array_unique([...$delivered, ...$pickups === [] ? [] : [$home]])));
        $country = $request->query('country') ?? $cart->country ?? strtoupper((string) last(explode('-', $language)));
        $country = is_string($country) && isset($countries[$country]) ? $country : (count($countries) === 1 ? array_key_first($countries) : null);
        $offer = $cart === null ? null : Checkout::offer($cart, $language, $country, self::whole($request->query('way')) ?? $cart->way_id);

        if ($offer === null || ! $offer->canBeOrdered()) {
            // The cart says what is wrong.
            return redirect(Shop::path($language, 'cart'), 303);
        }

        $items = $offer->items;
        $totals = $offer->totals;

        if ($totals->total > Checkout::MOST) {
            throw ValidationException::withMessages(['form' => Blocks::word('checkout.amount', $language)])->redirectTo(Shop::path($language, 'cart'));
        }

        $rates = array_unique(array_column($items, 'vatRate'));
        $open = array_keys(array_filter(Vat::charged($rates, $delivered), fn (array $charged): bool => array_diff($rates, array_keys($charged)) === []));
        $pages = Selling::pages($language);
        $currency = CartController::currency($items);
        $customer = Customer::of($request);
        $known = $customer === null ? [] : ['email' => $customer->email, ...$customer->address === null ? [] : ['shipping' => $customer->address, 'billing' => $customer->address]];
        // What a visitor without JavaScript typed before the server refused it, or else what the account knows.
        $typed = (array) $request->old() ?: $known;
        $connected = Shop::providers($request);
        // A company that is typed only now is known when the order is placed: Stripe then does not show Klarna.
        $klarna = Klarna::offers(
            $connected[Stripe::NAME] ?? null,
            blank(data_get($typed, 'billing.company') ?? data_get($typed, 'shipping.company')) && ! array_any($items, fn (Item $item): bool => $item->availableOn !== null),
            $currency,
            $offer->way?->isPickup() ? null : $country,
        );
        $words = [...Arr::except(Blocks::words('checkout', $language), ['errors', 'pages']), ...Arr::only(Blocks::words('order', $language), OrderController::AMOUNTS)];

        return $public->show($request, new Page(['path' => Shop::path($language, 'checkout'), 'title' => $words['title'], 'language' => $language, 'noindex' => true]), 'modules/shop/site/checkout', [
            'lines' => array_map(fn (Item $item): array => CartController::shown($item, $language), $items),
            'amounts' => OrderController::amounts($totals->discount, $offer->way === null ? null : $totals->shipping, $totals->total, $totals->vat, $currency, $language),
            'countries' => self::listed($countries),
            'country' => $country,
            'delivers' => $open === [] ? null : Blocks::word('checkout.delivers', $language, ['countries' => implode(', ', array_intersect_key($countries, array_flip($open)))]),
            'ways' => array_map(fn (Way $way): array => [
                'id' => $way->id,
                'isPickup' => $way->isPickup(),
                'price' => ($price = $way->costs($totals->items - $totals->discount, $offer->discount)) === 0 ? Blocks::word('order.free', $language) : Money::shown($price, $currency, $language),
                ...Way::shown($way->copy($language), $language),
            ], $offer->ways),
            'way' => $offer->way?->id,
            'refused' => match (true) {
                $country === null => null,
                $offer->staying !== [] => Blocks::word('checkout.cannot_send', $language, ['country' => $countries[$country], 'articles' => implode(', ', $offer->staying)]),
                $offer->ways === [] => Blocks::word('checkout.no_way', $language),
                default => null,
            },
            'codeProblem' => $offer->problem,
            'billingCountries' => self::listed(Vat::countries($language, self::billing())),
            'pages' => array_map(fn (string $name, Page $page): array => ['name' => Blocks::word("checkout.pages.$name", $language), 'href' => $page->path], array_keys($pages), $pages),
            'providers' => OrderController::providers($connected, $language, $klarna),
            'seen' => $offer->seen,
            'address' => Shop::path($language, 'checkout'),
            'cart' => Shop::path($language, 'cart'),
            'words' => $words,
            // Where somebody signs in, so that their address is there. Null for who did.
            'account' => $customer === null ? Shop::path($language, 'account') : null,
            // "checkout_start" for the tools that measure, once for this content of the cart.
            'event' => [
                'items' => array_map(fn (Item $item): array => ['sku' => $item->sku, 'quantity' => $item->quantity, 'value' => $item->unit], $items),
                'value' => $totals->items - $totals->discount, 'currency' => $currency,
            ],
            'old' => array_filter(Arr::dot(Arr::only($typed, ['email', 'phone', 'note', 'other_billing', 'provider', 'shipping', 'billing'])), is_string(...)),
        ]);
    }

    public function place(Request $request, Providers $providers, Measurement $measurement): Response
    {
        $language = (string) PublicController::languageOf($request->route('language'));
        $cart = Cart::of($request);

        if ($cart === null) {
            return redirect(Shop::path($language, 'cart'), 303);
        }

        $connected = Shop::providers($request);
        $isPickup = in_array(self::whole($request->input('way')), array_column(Delivery::pickups(), 'id'), true);

        try {
            $values = $this->check($request, array_keys($connected), $isPickup, $language)->validate();
            $shipping = $isPickup ? null : self::address($values['shipping'], $values['country']);

            if ($shipping !== null && Vat::isOutside($values['country'], (string) $shipping['postcode'])) {
                throw ValidationException::withMessages(['shipping.postcode' => Blocks::word('checkout.errors.outside', $language)]);
            }

            $payment = Checkout::place(
                $cart,
                [
                    'email' => $values['email'], 'phone' => $values['phone'] ?? null, 'note' => $values['note'] ?? null, 'country' => $values['country'], 'way' => (int) $values['way'], 'shipping' => $shipping,
                    'billing' => $shipping === null || $request->boolean('other_billing') ? self::address($values['billing'], $values['billing']['country']) : $shipping,
                    'customer' => Customer::of($request)?->id,
                ],
                $values['provider'],
                $providers->of($values['provider'])?->isTest($connected[$values['provider']]) ?? true,
                $language,
                $values['seen'],
                Selling::terms($language),
                $measurement->visit($request),
            );
        } catch (ValidationException $exception) {
            throw $exception->redirectTo(Shop::path($language, 'checkout').'?'.http_build_query(array_filter($request->only(['country', 'way']), is_scalar(...))));
        }

        return self::handOver(Payments::start($payment));
    }

    /**
     * Send the visitor to the page of the provider, or to that of the order when there is none. That one is opened as a new document: the checkout is measured
     * and the order is not.
     */
    public static function handOver(Payment $payment): Response
    {
        return $payment->status === PaymentStatus::Open && $payment->url !== null ? Inertia::location($payment->url) : Inertia::location($payment->order->path());
    }

    /**
     * @param  list<string>  $providers
     */
    private function check(Request $request, array $providers, bool $isPickup, string $language): Validator
    {
        return Validate::make($request->all(), [
            'email' => self::EMAIL,
            'phone' => self::line(30, false),
            'note' => ['bail', 'nullable', 'string', 'regex:/^[^\x00]*$/Du', 'max:500'],
            'country' => ['bail', 'required', 'string', Rule::in(Selling::countries())],
            'way' => ['bail', 'required', 'integer'],
            ...$isPickup ? [] : self::addressRules($request, 'shipping', 'country'),
            ...$isPickup || $request->boolean('other_billing') ? self::billingRules($request, 'billing') : [],
            'provider' => ['bail', 'required', 'string', Rule::in($providers)],
            'accept' => ['accepted'],
            'seen' => ['required', 'string'],
        ], self::messages($language));
    }

    /**
     * What a visitor reads beside a field that is refused.
     *
     * @return array<string, string>
     */
    public static function messages(string $language): array
    {
        $words = Blocks::words('checkout.errors', $language);

        return [
            'required' => $words['required'], 'integer' => $words['required'], 'max' => $words['max'], 'email' => $words['email'], 'regex' => $words['regex'], 'in' => $words['required'], 'accepted' => $words['accepted'],
            // Only an Italian address needs one.
            '*.region.required' => $words['province'], '*.region.regex' => $words['province'],
        ];
    }

    /**
     * @return list<string>
     */
    public static function line(int $max, bool $isRequired = true): array
    {
        return ['bail', $isRequired ? 'required' : 'nullable', 'string', 'regex:/^\P{Cc}*$/Du', "max:$max"];
    }

    /**
     * An address that can be anywhere where an invoice goes, with its country.
     *
     * @return array<string, list<mixed>>
     */
    public static function billingRules(Request $request, string $name): array
    {
        return [...self::addressRules($request, $name, "$name.country"), "$name.country" => ['bail', 'required', 'string', Rule::in(self::billing())]];
    }

    /**
     * @param  string  $country  the field that has it
     * @return array<string, list<mixed>>
     */
    private static function addressRules(Request $request, string $name, string $country): array
    {
        $isItaly = $request->input($country) === 'IT';

        return [
            $name => ['required', 'array'],
            "$name.name" => self::line(100), "$name.company" => self::line(100, false), "$name.line1" => self::line(100), "$name.line2" => self::line(100, false),
            "$name.postcode" => self::line(16), "$name.city" => self::line(100),
            "$name.region" => ['bail', Rule::requiredIf($isItaly), 'nullable', 'string', ...$isItaly ? ['regex:/^[A-Za-z]{2}$/D'] : ['regex:/^\P{Cc}*$/Du', 'max:100']],
        ];
    }

    /**
     * @param  array<string, string>  $countries  as Vat::countries() gives them
     * @return list<array{code: string, name: string}>
     */
    public static function listed(array $countries): array
    {
        return array_map(fn (string $code, string $name): array => ['code' => $code, 'name' => $name], array_keys($countries), $countries);
    }

    private static function whole(mixed $value): ?int
    {
        return is_scalar($value) && ($number = filter_var($value, FILTER_VALIDATE_INT)) !== false ? $number : null;
    }

    /**
     * Where an invoice can go: also where nothing is sent.
     *
     * @return list<string>
     */
    public static function billing(): array
    {
        return array_values(array_unique([...Selling::countries(), ...Vat::EU]));
    }

    /**
     * @param  array<string, string|null>  $values
     * @return array<string, string|null>
     */
    public static function address(array $values, string $country): array
    {
        $address = array_combine(self::ADDRESS, array_map(fn (string $name): ?string => $values[$name] ?? null, self::ADDRESS));

        return [...$address, 'region' => $country === 'IT' ? strtoupper((string) $address['region']) : $address['region'], 'country' => $country];
    }
}
