<?php

namespace Narvi\Shop;

use App\Http\Controllers\Controller;
use App\Listing;
use App\Models\User;
use App\StoredText;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Narvi\Payments\Money;
use Narvi\Payments\PaymentStatus;
use Narvi\Payments\Providers;
use Narvi\Payments\ProviderUnreachable;
use Narvi\Payments\RefundStatus;
use Narvi\Shop\Checkout\Vat;
use Narvi\Shop\Mails\Mail;
use Narvi\Shop\Orders\Order;
use Narvi\Shop\Orders\OrderEntry;
use Narvi\Shop\Orders\OrderLine;
use Narvi\Shop\Orders\OrderStatus;
use Narvi\Shop\Payments\Payment;
use Narvi\Shop\Payments\Payments;
use Narvi\Shop\Payments\Refund;
use Narvi\Shop\Payments\Refunds;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The orders in the panel. Everybody approved sees them and marks what was sent. Only administrators give money back, and they type the password first.
 */
class OrdersController extends Controller
{
    public const array STATES = ['send', 'sent', 'problem', 'all', 'test'];

    public function index(Request $request): Response
    {
        $state = $request->query('state');
        $state = in_array($state, self::STATES, true) ? $state : 'send';
        $search = $request->query('search');
        $search = is_string($search) ? trim(str_replace("\0", '', mb_scrub($search))) : '';

        $orders = Order::query()->with('addresses')->withExists(['mails as has_failed_mail' => fn (Builder $mails) => $mails->where('status', 'failed')])->orderByDesc('id');

        match (true) {
            // The email is encrypted, so only a whole one is found.
            str_contains($search, '@') => $orders->where('email_hash', Order::emailHash($search)),
            $search !== '' => $orders->where('number', preg_match('/^#?(\d{1,15})$/', $search, $match) === 1 ? (int) $match[1] : 0),
            default => self::in($orders, $state),
        };

        return Inertia::render('modules/shop/orders', [
            'orders' => Listing::page($request, $orders, [], fn (Order $order): array => [
                ...self::row($order),
                'name' => $order->addresses->firstWhere('kind', 'billing')?->data['name'],
                'has_failed_mail' => (bool) $order->getAttribute('has_failed_mail'),
                'url' => route('shop.orders.show', $order, absolute: false),
            ]),
            // A search looks at all of them.
            'state' => $search === '' ? $state : 'all',
            'counts' => array_map(fn (string $state): int => self::in(Order::query(), $state)->count(), array_combine(self::STATES, self::STATES)),
            'mayExport' => $request->user()?->can('administer') === true,
        ]);
    }

    public function show(Request $request, Order $order, Providers $providers): Response
    {
        $names = User::query()->whereKey($order->history->pluck('user_id')->filter()->unique()->all())->pluck('name', 'id');
        $paidBy = $order->paidBy();

        return Inertia::render('modules/shop/order', [
            'order' => [
                ...self::row($order),
                ...$order->only(['email', 'phone', 'note', 'language', 'items_total', 'discount_total', 'discount_code', 'shipping_total', 'standard_shipping', 'vat_total', 'vat', 'shipping', 'carrier', 'tracking']),
                'shipped_at' => $order->shipped_at?->toIso8601String(),
                'is_anonymised' => $order->anonymised_at !== null,
                'addresses' => $order->addresses->mapWithKeys(fn ($address): array => [$address->kind => [...$address->data, 'country' => Vat::countries(app()->getLocale(), [(string) $address->data['country']])[$address->data['country']]]]),
                'lines' => $order->lines->map(fn (OrderLine $line): array => $line->only(['id', 'sku', 'title', 'options', 'quantity', 'unit_price', 'total', 'discount', 'paid', 'vat_rate', 'withdrawal', 'available_on', 'taken', 'restocked'])),
            ],
            'payments' => $order->payments->map(fn (Payment $payment): array => [
                ...$payment->only(['id', 'provider', 'status', 'amount', 'currency', 'received', 'received_currency', 'charge']),
                'error' => StoredText::inPanel($payment->error),
                'title' => $providers->paidWith($payment->provider, app()->getLocale(), $payment->method),
                'created_at' => $payment->created_at?->toIso8601String(),
                'paid_at' => $payment->paid_at?->toIso8601String(),
                // Money that is no part of the order can only go back as a whole.
                'extra' => $payment->status->isFinal() && ! $payment->is($paidBy)
                    ? max(0, (int) $payment->received - (int) $order->refunds->where('payment_id', $payment->id)->where('status', '!=', RefundStatus::Failed)->sum('amount')) : 0,
            ]),
            'refunds' => $order->refunds->load('payment')->map(fn (Refund $refund): array => [
                ...$refund->only(['id', 'status', 'amount', 'shipping', 'lines', 'free_amount', 'reason', 'is_outside']),
                'error' => StoredText::inPanel($refund->error),
                'currency' => $refund->payment->received_currency ?? $order->currency,
                'is_of_order' => $refund->payment_id === $paidBy?->id,
                'created_at' => $refund->created_at?->toIso8601String(),
                'done_at' => $refund->done_at?->toIso8601String(),
            ]),
            'mails' => $order->mails->map(fn (Mail $mail): array => [
                ...$mail->only(['id', 'kind', 'status']), 'error' => StoredText::inPanel($mail->error), 'at' => ($mail->sent_at ?? $mail->created_at)->toIso8601String(),
            ]),
            'withdrawals' => $order->withdrawals->map(WithdrawalsController::shown(...)),
            'history' => $order->history->map(fn (OrderEntry $entry): array => [
                ...$entry->only(['id', 'what', 'data']), 'at' => $entry->at->toIso8601String(), 'user' => $names[$entry->user_id] ?? null,
            ]),
            'isPaid' => $paidBy !== null,
            'mayRefund' => $request->user()?->can('administer') === true,
            'isLocked' => self::isLocked($request),
        ]);
    }

    /**
     * Behind the middleware that asks for the password: whoever is here typed it.
     */
    public function unlock(Order $order): RedirectResponse
    {
        return redirect()->route('shop.orders.show', $order);
    }

    public function ship(Request $request, Order $order): RedirectResponse
    {
        $values = $request->validate(['carrier' => ['nullable', 'string', 'max:100'], 'tracking' => ['nullable', 'string', 'max:300']]);

        return $this->change($order, OrderStatus::Paid, fn (Order $order) => $order->send($values['carrier'] ?? null, $values['tracking'] ?? null, $request->user()?->id), __('Marked as sent.'));
    }

    public function unship(Request $request, Order $order): RedirectResponse
    {
        return $this->change($order, OrderStatus::Shipped, fn (Order $order) => $order->move(OrderStatus::Paid, ['undone' => true], $request->user()?->id), __('Marked as not sent.'));
    }

    /**
     * A person looked at the problem.
     */
    public function endProblem(Request $request, Order $order): RedirectResponse
    {
        DB::transaction(function () use ($request, $order): void {
            $order = Order::locked($order->id);

            // Another one can have come since the page was opened.
            if ($order->problem !== $request->input('problem')) {
                throw ValidationException::withMessages(['problem' => __('The problem is another one now. Look at the order again.')]);
            }

            $order->update(['problem' => null]);
            $order->tell('problem_ended', ['problem' => $request->input('problem')], $request->user()?->id);
        });

        return $this->done($order, __('The problem is settled.'));
    }

    public function sendAgain(Order $order, Mail $mail): RedirectResponse
    {
        if ($mail->status === 'waiting') {
            throw ValidationException::withMessages(['mail' => __('This mail is waiting to go already.')]);
        }

        if (! $mail->isCurrent()) {
            throw ValidationException::withMessages(['mail' => __('What this mail says is not true any more, so it does not go again.')]);
        }

        $mail->sendAgain();

        return $this->done($order, __('The mail goes within a minute or two.'));
    }

    public function refund(Request $request, Order $order): RedirectResponse
    {
        $values = $request->validate([
            'seen' => ['required', 'integer:strict', 'min:0'],
            'reason' => ['required', Rule::in(Refunds::REASONS)],
            'pieces' => ['present', 'array', 'max:50'],
            'pieces.*.line' => ['required', 'integer:strict', 'distinct'],
            'pieces.*.quantity' => ['required', 'integer:strict', 'between:1,99'],
            'pieces.*.restock' => ['required', 'boolean:strict'],
            'shipping' => ['nullable', 'integer:strict', 'between:0,99999999'],
            'free' => ['nullable', 'integer:strict', 'between:0,99999999'],
            'elsewhere' => ['required', 'boolean:strict'],
        ], [
            'shipping.integer' => __('Write an amount, such as :example.', ['example' => Money::decimal(500, $order->currency)]),
            'free.integer' => __('Write an amount, such as :example.', ['example' => Money::decimal(500, $order->currency)]),
        ]);

        /** @var list<array{line: int, quantity: int, restock: bool}> $pieces */
        $pieces = array_values(array_map(fn (array $piece): array => ['line' => $piece['line'], 'quantity' => $piece['quantity'], 'restock' => $piece['restock']], $values['pieces']));

        return $this->said($order, Refunds::make($order, $values['seen'], $pieces, $values['shipping'] ?? 0, $values['free'] ?? 0, $values['reason'], $request->user()?->id, $values['elsewhere']));
    }

    public function giveBack(Request $request, Order $order, Payment $payment): RedirectResponse
    {
        $values = $request->validate(['seen' => ['required', 'integer:strict', 'min:0'], 'elsewhere' => ['required', 'boolean:strict']]);

        return $this->said($order, Refunds::giveBack($payment, $values['seen'], $request->user()?->id, $values['elsewhere']));
    }

    public function cancel(Request $request, Order $order): RedirectResponse
    {
        $refund = Refunds::cancel($order, $request->user()?->id);

        return $refund === null ? $this->done($order, __('The order is cancelled.')) : $this->said($order, $refund);
    }

    /**
     * Another address for the page of the order, when a customer passed the old one on.
     */
    public function renew(Request $request, Order $order): RedirectResponse
    {
        DB::transaction(function () use ($request, $order): void {
            $order = Order::locked($order->id);

            if ($order->status === OrderStatus::Pending || $order->anonymised_at !== null) {
                // The provider still sends the visitor back to the present one.
                throw ValidationException::withMessages(['secret' => __('The address can change once the order is paid or has ended.')]);
            }

            $order->update(['secret' => $secret = Str::random(48), 'secret_hash' => hash('sha256', $secret)]);
            $order->tell('secret', userId: $request->user()?->id);
        });

        return $this->done($order, __('The page of the order has another address.'));
    }

    public function ask(Order $order, Payment $payment): RedirectResponse
    {
        try {
            Payments::settle($payment);
        } catch (ProviderUnreachable $unreachable) {
            throw ValidationException::withMessages(['ask' => (string) StoredText::inPanel($unreachable->getMessage())]);
        }

        return $this->done($order, $payment->status === PaymentStatus::Paid ? __('The provider has the money.') : __('The provider was asked.'));
    }

    public function askRefund(Order $order, Refund $refund): RedirectResponse
    {
        Refunds::check($refund);

        return $this->said($order, $refund->refresh());
    }

    /**
     * A row for each order and each rate of VAT, and one with minus signs for each refund, on its own day. Nobody is named in it.
     */
    public function export(Request $request): StreamedResponse
    {
        $days = $request->validate(['from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from']]);
        $zone = Shop::settings()['timezone'];
        $between = [CarbonImmutable::parse($days['from'], $zone)->utc(), CarbonImmutable::parse($days['to'], $zone)->addDay()->utc()];

        return response()->streamDownload(function () use ($between, $zone): void {
            $file = fopen('php://output', 'w') ?: throw new \LogicException('PHP cannot write its answer.');
            $write = fn (array $cells) => fputcsv($file, $cells, escape: '');
            $write(['number', 'day', 'kind', 'country', 'vat_rate', 'goods', 'delivery', 'gross', 'vat', 'net', 'currency']);
            $rows = function (Order $order, string $kind, ?\DateTimeInterface $at, array $vat, string $sign) use ($write, $zone): void {
                foreach ($vat as $row) {
                    $amount = fn (int $cents): string => ($cents === 0 ? '' : $sign).Money::decimal($cents, $order->currency);
                    $write([$order->number, CarbonImmutable::instance($at ?? now())->setTimezone($zone)->toDateString(), $kind, $order->country, Money::decimal($row['rate'], 'EUR'), $amount($row['goods']), $amount($row['shipping']), $amount($row['gross']), $amount($row['vat']), $amount($row['gross'] - $row['vat']), $order->currency]);
                }
            };

            foreach (Order::query()->whereNotNull('number')->where('paid_at', '>=', $between[0])->where('paid_at', '<', $between[1])->lazyById(500) as $order) {
                $rows($order, 'order', $order->paid_at, $order->vat, '');
            }

            foreach (Refund::query()->where('status', RefundStatus::Done)->where('done_at', '>=', $between[0])->where('done_at', '<', $between[1])->lazyById(500) as $refund) {
                $order = Order::query()->findOrFail($refund->order_id);

                if ($order->number !== null) {
                    $rows($order, 'refund', $refund->done_at, $refund->vat, '-');
                }
            }
        }, "orders-{$days['from']}-{$days['to']}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Those to send, for the list and for the dashboard.
     *
     * @param  Builder<Order>  $orders
     * @return Builder<Order>
     */
    public static function in(Builder $orders, string $state): Builder
    {
        return match ($state) {
            'send' => $orders->where('is_test', false)->where('status', OrderStatus::Paid),
            'sent' => $orders->where('is_test', false)->where('status', OrderStatus::Shipped),
            'problem' => $orders->whereNotNull('problem'),
            'test' => $orders->where('is_test', true),
            default => $orders->where('is_test', false),
        };
    }

    /**
     * @return array<string, mixed>
     */
    public static function row(Order $order): array
    {
        return [
            ...$order->only(['id', 'number', 'status', 'is_test', 'country', 'currency', 'total', 'refunded_total', 'problem']),
            'placed_at' => $order->placed_at->toIso8601String(),
        ];
    }

    /**
     * @param  Closure(Order): mixed  $change
     */
    private function change(Order $order, OrderStatus $from, Closure $change, string $message): RedirectResponse
    {
        DB::transaction(function () use ($order, $from, $change): void {
            $order = Order::locked($order->id);

            if ($order->status !== $from) {
                throw ValidationException::withMessages(['status' => __('Somebody changed the order in the meantime. Look at it again.')]);
            }

            $change($order);
        });

        return $this->done($order, $message);
    }

    private function said(Order $order, Refund $refund): RedirectResponse
    {
        return $this->done($order, match ($refund->status) {
            RefundStatus::Done => __('The money goes back to the buyer.'),
            RefundStatus::Pending => __('The provider has the refund. It can take some days.'),
            RefundStatus::Created => __('The provider did not answer. The site asks again for the same refund by itself.'),
            RefundStatus::Failed => __('The money did not go back. The order says why.'),
        }, match ($refund->status) {
            RefundStatus::Failed => 'error',
            RefundStatus::Created => 'warning',
            default => 'success',
        });
    }

    private function done(Order $order, string $message, string $type = 'success'): RedirectResponse
    {
        Inertia::flash('toast', ['type' => $type, 'message' => $message]);

        return redirect()->route('shop.orders.show', $order);
    }
}
