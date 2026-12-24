<?php

namespace Narvi\Shop\Customers;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Site\PageController;
use App\Models\Page;
use App\PublicPage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Narvi\Shop\Blocks;
use Narvi\Shop\Checkout\CheckoutController;
use Narvi\Shop\Mails\Mail;
use Narvi\Shop\Orders\Order;
use Narvi\Shop\Orders\OrderLine;
use Narvi\Shop\PublicController;
use Narvi\Shop\Shop;
use Symfony\Component\HttpFoundation\Response;

/**
 * The function to withdraw from a contract that a shop on the web must have since 19 June 2026 (article 11a of 2011/83/EU, in Italy 54-bis of the consumer code):
 * who and which order, then a second page with one button, then a receipt with the moment. It asks no reason, refuses nothing as too late and refunds nothing: a
 * person judges.
 */
class WithdrawController extends Controller
{
    /** In the session: what the first page said, until the second confirms it. */
    private const string SAID = 'shop.withdrawal';

    public function show(Request $request, PublicPage $public): Response
    {
        [$order, $language, $below] = self::asked($request);

        if ($language === null) {
            return app(PageController::class)($request);
        }

        $said = $request->session()->get(self::SAID);
        $said = is_array($said) && $said['below'] === $below ? $said : null;
        $words = Blocks::words('withdraw', $language);
        $path = Shop::path($language, $below);
        // What was chosen before, for who changes it: 0 would mean the whole order.
        $chosen = $request->old('pieces') ?? array_column($said['lines'] ?? [], 'quantity', 'line');
        $chosen = is_array($chosen) ? array_filter($chosen, is_numeric(...)) : [];

        return $public->show($request, new Page(['path' => $path, 'title' => $words['title'], 'language' => $language, 'noindex' => true]), 'modules/shop/site/withdraw', [
            'address' => $path,
            // The second page. "change" goes back to the first.
            'confirm' => $said === null || $request->query->has('change') ? null : [
                ...array_intersect_key($said, ['number' => 0, 'name' => 0, 'email' => 0]),
                'what' => self::unsaved($said, $order)->what(),
            ],
            'isDone' => $request->session()->get('shop.withdrawn') === true,
            'number' => $order?->number,
            'isKnown' => $order !== null,
            'lines' => $order === null ? [] : $order->lines->reject(fn (OrderLine $line): bool => $line->withdrawal && $order->leftOf($line) < 1)->values()
                ->map(fn (OrderLine $line): array => [...$line->only(['id', 'title']), 'quantity' => $order->leftOf($line), 'may' => $line->withdrawal, 'chosen' => (int) ($chosen[$line->id] ?? 0)])->all(),
            'old' => [
                'number' => '', 'articles' => '',
                'name' => $order?->addresses()->where('kind', 'billing')->first()->data['name'] ?? '', 'email' => $order->email ?? '',
                ...array_filter([...$said ?? [], ...(array) $request->old()], is_string(...)),
            ],
            'words' => $words,
        ], measured: false);
    }

    /**
     * The first page. Nothing happened yet.
     */
    public function ask(Request $request): Response
    {
        [$order, $language, $below] = self::asked($request);

        if ($language === null) {
            return app(PageController::class)($request);
        }

        $values = AccountController::check($request, [
            'name' => CheckoutController::line(100), 'email' => CheckoutController::EMAIL,
            ...$order === null
                ? ['number' => CheckoutController::line(40), 'articles' => ['bail', 'nullable', 'string', 'regex:/^[^\x00]*$/Du', 'max:500']]
                : ['pieces' => ['nullable', 'array'], 'pieces.*' => ['nullable', 'integer', 'between:0,99']],
        ], $language, $below);

        $lines = $order === null ? null : self::chosen($order, (array) ($values['pieces'] ?? []));
        $request->session()->put(self::SAID, [
            'below' => $below, 'name' => $values['name'], 'email' => $values['email'],
            'number' => $order === null ? $values['number'] : (string) ($order->number ?? '-'), 'articles' => $values['articles'] ?? null, 'lines' => $lines,
        ]);

        return redirect(Shop::path($language, $below), 303);
    }

    /**
     * The second page: now it counts. The answer is the same when no order has this number and this email, or the form would tell strangers who bought.
     */
    public function confirm(Request $request): Response
    {
        [$order, $language, $below] = self::asked($request);

        if ($language === null) {
            return app(PageController::class)($request);
        }

        // Once: the second click finds nothing to confirm.
        $said = $request->session()->pull(self::SAID);

        if (is_array($said) && $said['below'] === $below) {
            DB::transaction(function () use ($said, $order, $language): void {
                $withdrawal = self::unsaved($said, $order ?? self::orderOf($said['number'], $said['email']));
                $withdrawal->fill(['language' => $language, 'sent_at' => now()])->save();
                Mail::add('withdrawal', "$withdrawal->id", $withdrawal->email, $language, $withdrawal->order, ['withdrawal' => $withdrawal->id]);
                Mail::tellShop('shop_withdrawal', "$withdrawal->id", $withdrawal->order, ['withdrawal' => $withdrawal->id]);
            });
            $request->session()->flash('shop.withdrawn', true);
        }

        return redirect(Shop::path($language, $below), 303);
    }

    /**
     * @return array{Order|null, string|null, string} the order whose secret is in the address, the language, and the address below /shop. No language when there is no
     *                                                such page
     */
    private static function asked(Request $request): array
    {
        $secret = $request->route('secret');

        if ($secret === null) {
            return [null, PublicController::languageOf($request->route('language')), 'withdraw'];
        }

        $order = Order::withSecret((string) $secret);
        // The receipt is on the same page, and the days may end in the meantime.
        $isHere = $order !== null && ($order->canBeWithdrawn() || $request->session()->has('shop.withdrawn'));

        return [$order, $isHere ? $order->language : null, "orders/$secret/withdraw"];
    }

    /**
     * The pieces that somebody chose of an order, or all that is left of those that they may give back when they chose none.
     *
     * @param  array<int|string, mixed>  $pieces  by the id of the line
     * @return list<array{line: int, quantity: int}>
     */
    private static function chosen(Order $order, array $pieces): array
    {
        $lines = $order->lines->filter(fn (OrderLine $line): bool => $line->withdrawal && $order->leftOf($line) > 0);
        $chosen = $lines->map(fn (OrderLine $line): array => ['line' => $line->id, 'quantity' => min($order->leftOf($line), (int) ($pieces[$line->id] ?? 0))])->where('quantity', '>', 0);

        return array_values(($chosen->isEmpty() ? $lines->map(fn (OrderLine $line): array => ['line' => $line->id, 'quantity' => $order->leftOf($line)]) : $chosen)->all());
    }

    /**
     * @param  array<string, mixed>  $said
     */
    private static function unsaved(array $said, ?Order $order): Withdrawal
    {
        $withdrawal = new Withdrawal([...array_intersect_key($said, ['number' => 0, 'name' => 0, 'email' => 0, 'articles' => 0, 'lines' => 0]), 'order_id' => $order?->id]);

        return $withdrawal->setRelation('order', $order);
    }

    private static function orderOf(string $number, string $email): ?Order
    {
        return preg_match('/\d{1,15}/', $number, $match) === 1
            ? Order::query()->where('number', (int) $match[0])->where('email_hash', Order::emailHash($email))->whereNotNull('paid_at')->first() : null;
    }
}
