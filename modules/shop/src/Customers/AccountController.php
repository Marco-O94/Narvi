<?php

namespace Narvi\Shop\Customers;

use App\Http\Controllers\Controller;
use App\Models\Page;
use App\PublicPage;
use App\Site;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Narvi\Payments\Money;
use Narvi\Shop\Blocks;
use Narvi\Shop\Checkout\CheckoutController;
use Narvi\Shop\Checkout\Vat;
use Narvi\Shop\Mails\Mail;
use Narvi\Shop\Orders\Order;
use Narvi\Shop\Orders\OrderAddress;
use Narvi\Shop\Orders\OrderController;
use Narvi\Shop\Orders\OrderLine;
use Narvi\Shop\Payments\Refund;
use Narvi\Shop\PublicController;
use Narvi\Shop\Shop;
use Symfony\Component\HttpFoundation\Response;

/**
 * The account of who buys, and the way back to their orders for who has none. Nothing here knows the people of the panel, and nothing there knows these.
 */
class AccountController extends Controller
{
    /** The orders that one page or one mail lists. shortcut: older ones are only in the file of all data, add pages when somebody buys that often. */
    private const int ORDERS = 100;

    private const int MAILED = 20;

    public function show(Request $request, PublicPage $public): Response
    {
        $language = self::languageOf($request);
        $customer = Customer::of($request);

        if ($customer === null) {
            return $this->ask($request, $public, 'account', $language);
        }

        $words = [...Blocks::words('account', $language), ...Arr::only(Blocks::words('checkout', $language), ['country', 'choose', 'name', 'company', 'line1', 'line2', 'postcode', 'city', 'region', 'province'])];

        return $this->page($request, $public, 'account', $language, $words, [
            'email' => $customer->email,
            'orders' => Customer::shown($customer->orders()->getQuery())->limit(self::ORDERS)->get()->map(fn (Order $order): array => [
                'href' => $order->path(),
                'name' => OrderController::nameOf($order, $language),
                'day' => OrderController::dayOf($order, $language),
                'state' => $state = OrderController::stateOf($order),
                'stateText' => Blocks::word("order.states.$state", $language),
                'total' => Money::shown($order->total, $order->currency, $language),
            ])->all(),
            'countries' => CheckoutController::listed(Vat::countries($language, CheckoutController::billing())),
            'values' => array_filter(Arr::dot(['address' => $request->old('address') ?? $customer->address ?? []]), is_string(...)),
            'address' => Shop::path($language, 'account'),
            'isSaved' => $request->session()->get('shop.saved') === true,
            'words' => $words,
        ]);
    }

    /**
     * For a buyer without an account: the addresses of their orders go to the email that they ordered with.
     */
    public function find(Request $request, PublicPage $public): Response
    {
        return $this->ask($request, $public, 'find', self::languageOf($request));
    }

    public function sendOrders(Request $request): Response
    {
        $language = self::languageOf($request);
        $email = self::email($request, 'find-order', $language);
        $orders = Customer::shown(Order::query()->where('email_hash', Order::emailHash($email)))->limit(self::MAILED)->get();

        // Each to the address written on the order, not to the typed one: two spellings can have the same hash.
        foreach ($orders->groupBy(fn (Order $order): string => (string) $order->email) as $to => $own) {
            Mail::add('orders', (string) Str::uuid(), (string) $to, $language, data: ['orders' => $own->modelKeys()]);
        }

        return $this->sent($language, 'find-order');
    }

    public function sendLink(Request $request): Response
    {
        $language = self::languageOf($request);
        $email = self::email($request, 'account', $language);
        $token = SignInLink::add($email, $language);
        Mail::add('sign_in', hash('sha256', $token), $email, $language, data: ['path' => Shop::path($language, "account/enter/$token")]);

        return $this->sent($language, 'account');
    }

    /**
     * Only a button: programs that check mails open each link, and none of them may use it up.
     */
    public function door(Request $request, PublicPage $public): Response
    {
        $language = self::languageOf($request);
        $link = SignInLink::at((string) $request->route('token'));

        return $this->page($request, $public, 'enter', $language, $words = Blocks::words('enter', $language), [
            'email' => $link?->email,
            'action' => "/{$request->path()}",
            'account' => Shop::path($language, 'account'),
            'words' => $words,
        ]);
    }

    public function enter(Request $request): Response
    {
        // With a link that is too old the page of the account asks for the email again.
        Customer::enter($request, (string) $request->route('token'));

        return redirect(Shop::path(self::languageOf($request), 'account'), 303);
    }

    public function save(Request $request): Response
    {
        $language = self::languageOf($request);
        $customer = Customer::of($request);

        if ($customer !== null) {
            $given = array_filter(Arr::except((array) $request->input('address'), 'country'));
            // Nothing typed forgets it.
            $values = $given === [] ? null : self::check($request, CheckoutController::billingRules($request, 'address'), $language, 'account')['address'];
            $customer->update(['address' => $values === null ? null : CheckoutController::address($values, $values['country'])]);
            $request->session()->flash('shop.saved', true);
        }

        return redirect(Shop::path($language, 'account'), 303);
    }

    /**
     * Everything that the shop holds about them, as a file.
     */
    public function data(Request $request): Response
    {
        $customer = Customer::of($request);

        if ($customer === null) {
            return redirect(Shop::path(self::languageOf($request), 'account'), 303);
        }

        return new JsonResponse([
            'account' => [...$customer->only(['email', 'address', 'language']), 'created_at' => $customer->created_at?->toIso8601String(), 'signed_in_at' => $customer->signed_in_at->toIso8601String()],
            'orders' => $customer->orders()->with(['lines', 'addresses', 'refunds', 'withdrawals'])->get()->map(fn (Order $order): array => [
                ...$order->only(['number', 'email', 'phone', 'note', 'language', 'country', 'currency', 'items_total', 'discount_total', 'discount_code', 'shipping_total', 'total', 'vat', 'refunded_total', 'carrier', 'tracking']),
                'status' => $order->status->value,
                'address' => Site::url($order->path()),
                ...array_map(fn (string $at): ?string => $order->{$at}?->toIso8601String(), array_combine($days = ['placed_at', 'paid_at', 'shipped_at', 'ended_at'], $days)),
                'addresses' => $order->addresses->mapWithKeys(fn (OrderAddress $address): array => [$address->kind => $address->data])->all(),
                'lines' => $order->lines->map(fn (OrderLine $line): array => $line->only(['sku', 'title', 'options', 'quantity', 'unit_price', 'total', 'discount', 'paid', 'vat_rate']))->all(),
                'refunds' => $order->refunds->map(fn (Refund $refund): array => [...$refund->only(['amount', 'reason']), 'status' => $refund->status->value, 'done_at' => $refund->done_at?->toIso8601String()])->all(),
                'withdrawals' => $order->withdrawals->map(fn (Withdrawal $withdrawal): array => [...$withdrawal->only(['name', 'email']), 'articles' => $withdrawal->what(), 'sent_at' => $withdrawal->sent_at->toIso8601String()])->all(),
            ])->all(),
        ], headers: ['Content-Disposition' => 'attachment; filename="account.json"']);
    }

    public function leave(Request $request): Response
    {
        if ($request->input('everywhere') === '1') {
            Customer::of($request)?->update(['session_key' => Str::random(40)]);
        }

        Customer::leave($request);

        return redirect(Shop::path(self::languageOf($request), 'account'), 303);
    }

    /**
     * The orders stay, because the shop must keep them, and belong to nobody's account.
     */
    public function delete(Request $request): Response
    {
        $customer = Customer::of($request);

        if ($customer !== null) {
            SignInLink::query()->where('email_hash', $customer->email_hash)->delete();
            $customer->delete();
        }

        Customer::leave($request);

        return redirect(Site::home(self::languageOf($request)), 303);
    }

    private function ask(Request $request, PublicPage $public, string $part, string $language): Response
    {
        $words = [...Arr::only(Blocks::words('ask', $language), ['email', 'send']), ...Blocks::words("ask.$part", $language)];

        return $this->page($request, $public, 'ask', $language, $words, [
            'action' => Shop::path($language, $part === 'account' ? 'account/link' : 'find-order'),
            // Where the other of the two is.
            'other' => Shop::path($language, $part === 'account' ? 'find-order' : 'account'),
            'isSent' => $request->session()->get('shop.asked') === true,
            'words' => $words,
        ]);
    }

    /**
     * @param  array<string, mixed>  $words
     * @param  array<string, mixed>  $props
     */
    private function page(Request $request, PublicPage $public, string $name, string $language, array $words, array $props): Response
    {
        return $public->show($request, new Page(['path' => "/{$request->path()}", 'title' => $words['title'], 'language' => $language, 'noindex' => true]), "modules/shop/site/$name", $props, measured: false);
    }

    private static function email(Request $request, string $below, string $language): string
    {
        return self::check($request, ['email' => CheckoutController::EMAIL], $language, $below)['email'];
    }

    /**
     * @param  array<string, list<mixed>>  $rules
     * @param  string  $below  the page with the form. The browser may not say which one that was
     * @return array<string, mixed>
     */
    public static function check(Request $request, array $rules, string $language, string $below): array
    {
        try {
            return Validator::make($request->all(), $rules, CheckoutController::messages($language))->validate();
        } catch (ValidationException $exception) {
            throw $exception->redirectTo(Shop::path($language, $below));
        }
    }

    /**
     * The same answer whether or not there is anything for this email, or the form would tell strangers who buys here.
     */
    private function sent(string $language, string $below): Response
    {
        session()->flash('shop.asked', true);

        return redirect(Shop::path($language, $below), 303);
    }

    private static function languageOf(Request $request): string
    {
        return (string) PublicController::languageOf($request->route('language'));
    }
}
