<?php

namespace Narvi\Shop;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * What a person buys. A product without choices has one, so every reader has one case. Only Product::write() changes one, but for the
 * prices: see Price::change().
 *
 * @property int $id
 * @property int $product_id
 * @property string $sku its identity in every channel and in every order. It never changes, and is never used again: a variant that is taken away stays in the table
 * @property int $position
 * @property list<string> $options one value for each of the options of the product, in the same order
 * @property string|null $gtin
 * @property string|null $mpn
 * @property string|null $picture an image of the media library, when it looks different from the others
 * @property int $stock
 * @property string $when_sold_out one of WHEN_SOLD_OUT: what happens at a stock of 0
 * @property string|null $available_on as YYYY-MM-DD, the day on which a preorder or a backorder is sent
 * @property int|null $measure how much is in it, in "measure_unit"
 * @property string|null $measure_unit one of the keys of UNITS
 * @property string|null $currency
 * @property int|null $price in the smallest unit of the currency, with VAT. Null until an administrator sets it
 * @property int|null $sale_price
 * @property Carbon|null $sale_from
 * @property Carbon|null $sale_until the first moment without the reduction
 * @property array{price: int, sale_price: int|null, sale_from: string|null, sale_until: string|null}|null $confirmed the last price that a person set or confirmed. Only Price::change() writes it
 * @property-read Product $product
 */
#[Table('shop_variants')]
#[Fillable(['sku', 'position', 'options', 'gtin', 'mpn', 'picture', 'stock', 'when_sold_out', 'available_on', 'measure', 'measure_unit', 'currency', 'price', 'sale_price', 'sale_from', 'sale_until'])]
class Variant extends Model
{
    use SoftDeletes;

    public const array WHEN_SOLD_OUT = ['stop', 'preorder', 'backorder'];

    /** What each unit is of the one that a price per unit is for, as the law and the channels want it. */
    public const array UNITS = [
        'mg' => ['kg', 1_000_000], 'g' => ['kg', 1000], 'kg' => ['kg', 1],
        'ml' => ['l', 1000], 'cl' => ['l', 100], 'l' => ['l', 1],
        'cm' => ['m', 100], 'm' => ['m', 1],
        'sqcm' => ['sqm', 10_000], 'sqm' => ['sqm', 1],
        'piece' => ['piece', 1],
    ];

    /** What Product::write() takes for each. */
    public const array FIELDS = ['sku', 'options', 'gtin', 'mpn', 'picture', 'stock', 'when_sold_out', 'available_on', 'measure', 'measure_unit'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'position' => 0, 'options' => '[]', 'gtin' => null, 'mpn' => null, 'picture' => null, 'stock' => 0, 'when_sold_out' => 'stop', 'available_on' => null,
        'measure' => null, 'measure_unit' => null, 'currency' => null, 'price' => null, 'sale_price' => null, 'sale_from' => null, 'sale_until' => null,
    ];

    protected static function booted(): void
    {
        self::updating(function (self $variant): void {
            if ($variant->isDirty('sku')) {
                throw new LogicException('The sku of a variant never changes.');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['options' => 'array', 'confirmed' => 'array', 'sale_from' => 'datetime', 'sale_until' => 'datetime'];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return HasMany<Price, $this> the oldest first, as Price::earlier() wants them
     */
    public function prices(): HasMany
    {
        return $this->hasMany(Price::class)->orderBy('id');
    }

    /**
     * @return HasOne<WaitingPrice, $this>
     */
    public function waiting(): HasOne
    {
        return $this->hasOne(WaitingPrice::class);
    }

    /**
     * What visitors are asked at a moment, the one source of it for a page, its structured data, a feed and, later, a cart. Null without a price.
     *
     * "earlier" is the price that a reduction is announced from, the lowest of the days before it. Null means that none may be announced: show "amount" alone.
     * "until" is when the reduction ends, only with an "earlier" and when somebody said it.
     *
     * @param  int|null  $days  Shop::settings()['price_days'], for a caller with many variants
     * @return array{currency: string, amount: int, earlier: int|null, until: Carbon|null}|null
     */
    public function offer(?CarbonInterface $at = null, ?int $days = null): ?array
    {
        if ($this->price === null || $this->currency === null) {
            return null;
        }

        $at ??= now();
        $amount = $this->amount($at);
        // Only then, because few variants have a reduction and all have a history.
        $earlier = $this->isReduced($at) ? Price::earlier($this->prices, $at, $days ?? Shop::settings()['price_days']) : null;
        $earlier = $earlier > $amount ? $earlier : null;

        return ['currency' => $this->currency, 'amount' => $amount, 'earlier' => $earlier, 'until' => $earlier === null ? null : $this->sale_until];
    }

    /**
     * The "amount" of offer() alone, for a list: it asks the database for nothing.
     */
    public function amount(?CarbonInterface $at = null): ?int
    {
        return $this->isReduced($at) ? $this->sale_price : $this->price;
    }

    /**
     * Those with a reduction at this moment, as isReduced() says it of one.
     *
     * @param  Builder<self>  $variants
     */
    #[Scope]
    protected function reduced(Builder $variants): void
    {
        $variants->whereNotNull('sale_price')->where('sale_from', '<=', now())->where(fn (Builder $query) => $query->whereNull('sale_until')->orWhere('sale_until', '>', now()));
    }

    public function isReduced(?CarbonInterface $at = null): bool
    {
        $at ??= now();

        return $this->sale_price !== null && $this->sale_from <= $at && ($this->sale_until === null || $this->sale_until > $at);
    }

    /**
     * The price of a kilogram, a litre, a metre, a square metre or a piece, for an amount that offer() gives.
     *
     * @return array{amount: int, unit: string}|null
     */
    public function perUnit(int $amount): ?array
    {
        if ($this->measure === null || ! isset(self::UNITS[$this->measure_unit])) {
            return null;
        }

        [$unit, $parts] = self::UNITS[$this->measure_unit];

        return ['amount' => intdiv(2 * $amount * $parts + $this->measure, 2 * $this->measure), 'unit' => $unit];
    }

    /**
     * True to the stock. A preorder or a backorder whose day has passed promises nothing any more.
     *
     * @return 'in_stock'|'out_of_stock'|'preorder'|'backorder'
     */
    public function availability(): string
    {
        return match (true) {
            $this->stock > 0 => 'in_stock',
            in_array($this->when_sold_out, ['preorder', 'backorder'], true) && $this->owes() => $this->when_sold_out,
            default => 'out_of_stock',
        };
    }

    /**
     * Whether more can be ordered than there is, to be sent on a day that is still to come.
     */
    public function owes(): bool
    {
        return $this->when_sold_out !== 'stop' && $this->available_on > now()->toDateString();
    }

    /**
     * The title of the product with what is different here, such as "Coat, M, Red". Null in a language that the product does not have.
     */
    public function titleIn(string $language): ?string
    {
        $title = $this->product->textsIn($language)['title'] ?? null;

        return $title === null ? null : implode(', ', [$title, ...array_map(fn (string $value): string => $this->product->word($value, $language), $this->options)]);
    }

    /**
     * The address that opens the product with this variant selected. The sku and not the options, whose words change with the language.
     */
    public function pathIn(string $language): ?string
    {
        $path = $this->product->pathIn($language);

        return $path === null || $this->product->sold()->count() < 2 ? $path : "$path?".http_build_query(['sku' => $this->sku]);
    }

    /**
     * Colour, size, material, pattern, gender and age group, from the options and from what holds for the whole product: by the names of Product::DETAILS.
     *
     * @return array<string, string>
     */
    public function detailsIn(string $language): array
    {
        $details = $this->product->details;

        foreach ($this->product->options as $index => $option) {
            if ($option['kind'] !== null && isset($this->options[$index])) {
                $details[$option['kind']] = $this->options[$index];
            }
        }

        return [...$details, ...array_map(fn (string $value): string => $this->product->word($value, $language), Arr::only($details, Product::KINDS))];
    }

    /**
     * As people and agents read it. Money is in the smallest unit of the currency.
     *
     * @return array<string, mixed>
     */
    public function shown(): array
    {
        return [
            ...$this->only(self::FIELDS),
            'availability' => $this->availability(),
            'currency' => $this->currency,
            ...Price::shown($this->only(['price', 'sale_price', 'sale_from', 'sale_until'])),
            'earlier_price' => $this->offer()['earlier'] ?? null,
            'waiting_price' => $this->waiting?->asked(),
        ];
    }
}
