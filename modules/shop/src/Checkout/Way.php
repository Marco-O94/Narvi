<?php

namespace Narvi\Shop\Checkout;

use App\Site;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Narvi\Shop\Blocks;

/**
 * How an order reaches who bought it: a delivery to the countries of a zone, or a pickup at the shop, which is free. Amounts are in whole cents, with VAT.
 *
 * @property int $id
 * @property int|null $zone_id null for a pickup
 * @property string $kind "delivery" or "pickup"
 * @property array<string, string> $names by language, always in that of the site
 * @property int $price
 * @property int|null $free_from the goods, without the discount, from which it costs nothing
 * @property int|null $days_min
 * @property int|null $days_max
 * @property string|null $place the address and the hours of a pickup
 * @property bool $is_active
 */
#[Table('shop_shipping_ways')]
#[Fillable(['zone_id', 'kind', 'names', 'price', 'free_from', 'days_min', 'days_max', 'place', 'is_active'])]
class Way extends Model
{
    public $timestamps = false;

    /** @var array<string, mixed> */
    protected $attributes = ['price' => 0, 'is_active' => true];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['names' => 'array', 'is_active' => 'boolean'];
    }

    public function isPickup(): bool
    {
        return $this->kind === 'pickup';
    }

    /**
     * @param  int  $goods  what the articles cost after the discount
     */
    public function costs(int $goods, ?Discount $discount): int
    {
        return $this->isPickup() || $discount?->kind === 'shipping' || ($this->free_from !== null && $goods >= $this->free_from) ? 0 : $this->price;
    }

    /**
     * What an order copies of it.
     *
     * @return array{kind: string, name: string, days_min: int|null, days_max: int|null, place: string|null}
     */
    public function copy(string $language): array
    {
        return ['kind' => $this->kind, 'name' => $this->names[$language] ?? $this->names[Site::current()->language] ?? (string) array_first($this->names), ...$this->only(['days_min', 'days_max', 'place'])];
    }

    /**
     * As a visitor reads it.
     *
     * @param  array<string, mixed>  $copy  from copy()
     * @return array{name: string, days: string|null, place: string|null}
     */
    public static function shown(array $copy, string $language): array
    {
        $days = implode('–', array_unique(array_filter([$copy['days_min'], $copy['days_max']], fn (?int $day): bool => $day !== null)));

        return ['name' => $copy['name'], 'days' => $days === '' ? null : Blocks::word('order.days', $language, ['days' => $days]), 'place' => $copy['place']];
    }
}
