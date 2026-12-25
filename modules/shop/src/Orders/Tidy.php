<?php

namespace Narvi\Shop\Orders;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Narvi\Payments\PaymentMessage;
use Narvi\Payments\PaymentStatus;
use Narvi\Shop\Checkout\Cart;
use Narvi\Shop\Checkout\Reservation;
use Narvi\Shop\Customers\SignInLink;
use Narvi\Shop\Customers\Withdrawal;
use Narvi\Shop\Mails\Mail;
use Narvi\Shop\Selling;

/**
 * Deletes, once a day, what the shop no longer needs. docs/modules.md says to the owner what stays and for how long.
 */
final class Tidy
{
    /** The days that an order stays which nobody paid, or which was only a test. None once the module is off. */
    private const int UNPAID_DAYS = 30;

    /** The days that a mail stays after it was sent or given up. */
    private const int MAIL_DAYS = 30;

    /** The years that a withdrawal stays which belongs to no order. The others go with theirs. */
    private const int WITHDRAWAL_YEARS = 2;

    public static function run(): void
    {
        SignInLink::query()->where('expires_at', '<=', now())->delete();
        Mail::query()->where('status', '!=', 'waiting')->where('created_at', '<=', now()->subDays(self::MAIL_DAYS))->delete();
        Withdrawal::query()->whereNull('order_id')->where('sent_at', '<=', now()->subYears(self::WITHDRAWAL_YEARS))->delete();

        Cart::query()->where('touched_at', '<=', now()->subDays(Cart::DAYS))->delete();
        Reservation::query()->where('expires_at', '<=', now())->delete();
        PaymentMessage::tidy();
        self::deleteUnsold(now()->subDays(self::UNPAID_DAYS));

        Order::query()->whereNull('anonymised_at')->where('placed_at', '<=', now()->subYears(Selling::current()['keep_years']))->chunkById(500, fn ($orders) => $orders->each(fn (Order $order) => $order->anonymise()));
    }

    /**
     * The orders that nobody paid, and those that were only a test, up to a moment.
     */
    private static function deleteUnsold(CarbonInterface $until): void
    {
        Order::query()->whereIn('status', [OrderStatus::Expired, OrderStatus::Cancelled])->whereNull('paid_at')->whereNull('problem')
            // Money came for it all the same, or may still come, and the books want to know.
            ->whereDoesntHave('payments', fn (Builder $payments) => $payments->whereIn('status', [PaymentStatus::Paid, PaymentStatus::Review])->orWhere(fn (Builder $payments) => $payments->where('status', PaymentStatus::Expired)->where('check_at', '>', now()->subDay())))
            ->where('ended_at', '<=', $until)->delete();
        Order::query()->where('is_test', true)->where('placed_at', '<=', $until)->delete();
    }

    /**
     * What must not stay while the module is off, when nothing of it runs. The paid orders stay, because the shop must keep them, and so do the withdrawals and
     * the accounts.
     */
    public static function turnOff(): void
    {
        DB::table('shop_carts')->delete();
        SignInLink::query()->delete();
        // Those that lead somewhere for half an hour, or that nobody waits for any more.
        Mail::query()->whereIn('kind', ['sign_in', 'orders'])->orWhere('status', '!=', 'waiting')->delete();
        self::deleteUnsold(now());
        Order::query()->whereNotNull('visit')->update(['visit' => null]);
    }
}
