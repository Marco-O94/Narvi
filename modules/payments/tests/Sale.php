<?php

namespace Narvi\Payments\Tests;

use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Narvi\Payments\Asked;
use Narvi\Payments\Payment;
use Narvi\Payments\Payments;
use Narvi\Payments\Refund;
use Narvi\Payments\RefundStatus;
use Narvi\Payments\SeenRefund;

/**
 * What a module sells that takes money and is not the shop, as small as it can be. Call Sale::tables() in the transaction of a test.
 *
 * @property int $id
 * @property bool $keeps whether its place can be kept
 */
#[Table('test_sales')]
#[Unguarded]
class Sale extends Model
{
    public $timestamps = false;

    public static function tables(): void
    {
        Schema::create('test_sales', function (Blueprint $table) {
            $table->id();
            $table->boolean('keeps')->default(true);
        });

        foreach (['shop_payments' => 'test_payments', 'shop_refunds' => 'test_refunds'] as $like => $name) {
            Schema::getConnection()->statement("create table $name (like $like including defaults)");
            Schema::table($name, fn (Blueprint $table) => $table->renameColumn('order_id', 'sale_id'));
        }

        Schema::table('test_refunds', fn (Blueprint $table) => $table->dropColumn(['lines', 'vat']));
    }

    /**
     * @return HasMany<SalePayment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(SalePayment::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    /**
     * With a page on which one can pay 100.00.
     */
    public static function paying(string $provider = 'pretend', bool $keeps = true, string $currency = 'EUR'): SalePayment
    {
        return Payments::start(Payments::add(self::query()->create(['keeps' => $keeps])->payments(), $provider, false, 10000, $currency));
    }
}

/**
 * @property int $sale_id
 * @property string $reason
 */
#[Table('test_refunds')]
class SaleRefund extends Refund
{
    /**
     * @return BelongsTo<SalePayment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(SalePayment::class);
    }
}

/**
 * @property int $sale_id
 */
#[Table('test_payments')]
class SalePayment extends Payment
{
    public static bool $atOnce = false;

    public static ?bool $klarna = null;

    public function asked(): Asked
    {
        return new Asked('it', 'A place', 'anna@example.com', '/sale/return', '/sale', klarna: self::$klarna, atOnce: self::$atOnce);
    }

    public function payable(): Sale
    {
        return Sale::query()->lockForUpdate()->findOrFail($this->sale_id);
    }

    public function keep(Model $payable): bool
    {
        return $payable instanceof Sale && $payable->keeps;
    }

    public function found(Model $payable, SeenRefund $seen, bool $mayBeTwice): SaleRefund
    {
        return $this->refunds()->create(['sale_id' => $this->sale_id, 'status' => RefundStatus::Created, 'amount' => $seen->amount, 'reason' => $mayBeTwice ? 'twice' : 'outside', 'reference' => $seen->reference, 'is_outside' => true]);
    }

    /**
     * @return Builder<self>
     */
    public function siblings(): Builder
    {
        return self::query()->where('sale_id', $this->sale_id)->orderByDesc('created_at')->orderByDesc('id');
    }

    /**
     * @return HasMany<SaleRefund, $this>
     */
    public function refunds(): HasMany
    {
        return $this->hasMany(SaleRefund::class, 'payment_id');
    }

    /**
     * Write a refund, as a module does before it calls Refunds::send().
     */
    public function giveBack(int $amount): SaleRefund
    {
        return $this->refunds()->create(['sale_id' => $this->sale_id, 'status' => RefundStatus::Created, 'amount' => $amount, 'reason' => 'other', 'checks' => 0, 'check_at' => now()->addMinutes(5)]);
    }
}
