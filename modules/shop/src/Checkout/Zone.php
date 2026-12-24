<?php

namespace Narvi\Shop\Checkout;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Countries to which the delivery costs the same. A country is in one of them at most.
 *
 * @property int $id
 * @property string $name only the panel shows it
 * @property list<string> $countries
 * @property-read Collection<int, Way> $ways
 */
#[Table('shop_shipping_zones')]
#[Fillable(['name', 'countries'])]
class Zone extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['countries' => 'array'];
    }

    /**
     * @return HasMany<Way, $this>
     */
    public function ways(): HasMany
    {
        return $this->hasMany(Way::class)->orderBy('price')->orderBy('id');
    }
}
