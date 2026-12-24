<?php

namespace Narvi\Shop;

use App\Http\Controllers\Controller;
use App\Listing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Narvi\Shop\Customers\Withdrawal;

/**
 * Who withdrew. Those that belong to no order are only here: a person looks for the order.
 */
class WithdrawalsController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('modules/shop/withdrawals', [
            'withdrawals' => Listing::page($request, Withdrawal::query()->with('order.lines')->orderByRaw('handled_at is not null')->orderByDesc('id'), [], self::shown(...)),
        ]);
    }

    public function handled(Request $request, Withdrawal $withdrawal): RedirectResponse
    {
        if ($withdrawal->handled_at === null) {
            $withdrawal->update(['handled_at' => now(), 'handled_by' => $request->user()?->id]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('The withdrawal is settled.')]);

        return $withdrawal->order_id === null ? redirect()->route('shop.withdrawals.index') : redirect()->route('shop.orders.show', $withdrawal->order_id);
    }

    /**
     * @return array<string, mixed>
     */
    public static function shown(Withdrawal $withdrawal): array
    {
        return [
            ...$withdrawal->only(['id', 'number', 'name', 'email', 'lines']),
            'what' => $withdrawal->what(),
            'sent_at' => $withdrawal->sent_at->toIso8601String(),
            'is_handled' => $withdrawal->handled_at !== null,
            'order' => $withdrawal->order_id === null ? null : route('shop.orders.show', $withdrawal->order_id, absolute: false),
            'url' => route('shop.withdrawals.handled', $withdrawal, absolute: false),
        ];
    }
}
