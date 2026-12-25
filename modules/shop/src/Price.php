<?php

namespace Narvi\Shop;

use App\RevisionConflict;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Narvi\Payments\Money;

/**
 * What was asked for a variant from "since" until the next row, or until now. A row is never changed: the lowest price of the
 * last days, which the law asks for next to a reduction, cannot be worked out later from anything else.
 *
 * Only change() sets a price, and only record() writes a row.
 *
 * @property int $id
 * @property int $variant_id
 * @property string $currency
 * @property int $price
 * @property int|null $sale_price
 * @property Carbon|null $sale_from
 * @property Carbon|null $sale_until the first moment without the reduction
 * @property bool $is_public whether visitors could see it. A price that nobody was offered is not an earlier price
 * @property Carbon $since
 */
#[Table('shop_prices', timestamps: false)]
#[Fillable(['variant_id', 'currency', 'price', 'sale_price', 'sale_from', 'sale_until', 'is_public', 'since'])]
class Price extends Model
{
    /** What a variant has too, as it is now. */
    private const array FIELDS = ['price', 'sale_price', 'sale_from', 'sale_until'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['sale_from' => 'datetime', 'sale_until' => 'datetime', 'is_public' => 'boolean', 'since' => 'datetime'];
    }

    /**
     * The rules of one row of change(). The moments have their offset from UTC, so nobody has to guess the time zone.
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        $moment = ['bail', 'nullable', 'date_format:Y-m-d\TH:i:sP,Y-m-d\TH:i:sp'];

        return [
            'prices' => ['required', 'array', 'list', 'max:200'],
            'prices.*' => ['array:sku,revision,'.implode(',', self::FIELDS)],
            'prices.*.sku' => ['bail', 'required', 'string', 'distinct', 'max:50', 'not_regex:/\x00/'],
            'prices.*.revision' => ['required', 'integer:strict'],
            'prices.*.price' => ['sometimes', 'required', 'integer:strict', 'between:1,999999999'],
            'prices.*.sale_price' => ['nullable', 'integer:strict', 'between:1,999999999'],
            'prices.*.sale_from' => $moment,
            'prices.*.sale_until' => $moment,
        ];
    }

    /**
     * Change the prices of some variants, all or none. What a row leaves out stays, and "sale_price" null ends the reduction.
     *
     * A person changes them at once. What an agent asks waits for a person when it is above the limit of the shop, counted from the last price
     * of a person, and on a public product also while only a person may publish. The first price of a variant is above any limit, so a draft
     * cannot be published with one that nobody confirmed.
     *
     * @param  list<array{sku: string, revision: int, price?: int, sale_price?: int|null, sale_from?: string|null, sale_until?: string|null}>  $rows  checked with rules(). "revision" is that of the product
     * @return list<array{sku: string, currency: string, old: array<string, int|string|null>, new: array<string, int|string|null>, earlier_price: int|null, waits: bool, product: array{id: int, revision: int}}>
     *
     * @throws ValidationException
     */
    public static function change(array $rows, bool $byAgent, bool $personPublishes = false): array
    {
        return DB::transaction(function () use ($rows, $byAgent, $personPublishes): array {
            $settings = Shop::settings();
            $variants = Variant::query()->whereIn('sku', array_column($rows, 'sku'))->whereHas('product')->get()->keyBy('sku');
            // In one order, or two calls could wait for each other.
            $products = Product::query()->whereKey($variants->pluck('product_id')->unique())->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $variants = Variant::query()->whereKey($variants->pluck('id'))->with('prices')->get()->keyBy('sku');
            $errors = [];
            $changed = [];
            $answers = [];

            foreach ($rows as $index => $row) {
                if (! isset($variants[$row['sku']])) {
                    $errors["prices.$index.sku"] = __('No variant has the code :sku.', ['sku' => $row['sku']]);

                    continue;
                }

                RevisionConflict::check('product', $row['revision'], $products[$variants[$row['sku']]->product_id]->revision, 'shop_get_product');
            }

            foreach ($errors === [] ? $rows : [] as $index => $row) {
                $variant = $variants[$row['sku']];
                $product = $products[$variant->product_id];
                // A reduction that is over is not one to go on with, or to compare with.
                if ($variant->sale_until !== null && $variant->sale_until <= now()) {
                    $variant->fill(['sale_price' => null, 'sale_from' => null, 'sale_until' => null]);
                }

                $old = $variant->only(self::FIELDS);
                $variant->fill(['currency' => $settings['currency'], ...self::merged($variant, $row)]);

                if (($error = self::refusal($variant, $product->published_at !== null, $settings)) !== null) {
                    $errors["prices.$index.{$error[0]}"] = $error[1];

                    continue;
                }

                $isChanged = $variant->isDirty();
                $waits = $isChanged && $byAgent && (($personPublishes && $product->published_at !== null) || self::isAbove($settings['price_limit'], $variant->confirmed, $variant->only(self::FIELDS)));

                if ($waits) {
                    WaitingPrice::query()->updateOrCreate(['variant_id' => $variant->id], $variant->only(self::FIELDS));
                } elseif ($isChanged) {
                    $variant->save();
                    WaitingPrice::query()->whereKey($variant->id)->delete();
                    $changed[$product->id] = $product;
                } elseif ($byAgent) {
                    // It took back what it asked for. The panel sends every variant of the product, so there it says nothing.
                    WaitingPrice::query()->whereKey($variant->id)->delete();
                }

                if (! $byAgent) {
                    // Also a price that did not change: the person read it and saved it.
                    Variant::query()->whereKey($variant->id)->toBase()->update(['confirmed' => json_encode(self::shown($variant->only(self::FIELDS)))]);
                }

                $answers[] = ['variant' => $variant, 'old' => $old, 'waits' => $waits];
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            foreach ($changed as $product) {
                $product->increment('revision');
                self::record($product);
            }

            return array_map(fn (array $answer): array => [
                'sku' => $answer['variant']->sku,
                'currency' => $settings['currency'],
                'old' => self::shown($answer['old']),
                'new' => self::shown($answer['variant']->only(self::FIELDS)),
                // Of the history with what was written just now, unless it waits.
                'earlier_price' => $answer['waits'] ? null : $answer['variant']->unsetRelation('prices')->offer(days: $settings['price_days'])['earlier'] ?? null,
                'waits' => $answer['waits'],
                'product' => ['id' => $answer['variant']->product_id, 'revision' => $products[$answer['variant']->product_id]->revision],
            ], $answers);
        });
    }

    /**
     * Write a row for each variant of the product whose price, or whether visitors see it, is not what the last row says.
     */
    public static function record(Product $product): void
    {
        $variants = Variant::withTrashed()->where('product_id', $product->id)->whereNotNull('price')->get();
        $last = self::query()->whereIn('variant_id', $variants->modelKeys())->distinct('variant_id')->orderBy('variant_id')->orderByDesc('id')->get()->keyBy('variant_id');

        $state = fn (self $price): array => [$price->currency, $price->is_public, self::shown($price->only(self::FIELDS))];

        foreach ($variants as $variant) {
            $row = new self(['variant_id' => $variant->id, ...$variant->only(['currency', ...self::FIELDS]), 'is_public' => $product->published_at !== null && ! $variant->trashed()]);
            $before = $last->get($variant->id);

            if ($before === null ? $row->is_public : $state($before) !== $state($row)) {
                $row->fill(['since' => now()])->save();
            }
        }
    }

    /**
     * The lowest price of the days before the reduction that visitors see at a moment. Null when there is no reduction then, or when
     * nobody was offered another price before it: then none may be announced.
     *
     * The reduction begins when visitors first saw it, whatever dates were typed, also when the product was hidden for less than these days
     * since. A price that rises and then "drops" gives the lower one.
     *
     * @param  iterable<self>  $prices  all those of a variant, the oldest first
     */
    public static function earlier(iterable $prices, CarbonInterface $at, int $days): ?int
    {
        $now = $at->getTimestamp();
        // What visitors were asked, one part after the other: a row can hold the days before, during and after a reduction.
        $parts = array_values(array_filter(self::parts($prices), fn (array $part): bool => $part['from'] <= $now));
        $current = array_pop($parts);

        if ($current === null || ! $current['sale'] || $current['to'] <= $now) {
            return null;
        }

        $start = $current['from'];

        while (($before = array_last($parts)) !== null && $before['sale'] && $before['amount'] === $current['amount'] && $start - $before['to'] < $days * 86400) {
            $start = array_pop($parts)['from'];
        }

        $amounts = array_column(array_filter($parts, fn (array $part): bool => $part['to'] > $start - $days * 86400), 'amount');

        return $amounts === [] ? null : min($amounts);
    }

    /**
     * @param  iterable<self>  $prices
     * @return list<array{from: int, to: int, amount: int, sale: bool}> only what was public
     */
    private static function parts(iterable $prices): array
    {
        $prices = [...$prices];
        $parts = [];

        foreach ($prices as $index => $price) {
            $from = $price->since->getTimestamp();
            $to = isset($prices[$index + 1]) ? $prices[$index + 1]->since->getTimestamp() : PHP_INT_MAX;
            $saleFrom = $price->sale_price === null ? $to : max($from, min($to, $price->sale_from?->getTimestamp() ?? $from));
            $saleTo = $price->sale_price === null ? $to : max($saleFrom, min($to, $price->sale_until?->getTimestamp() ?? $to));

            foreach ($price->is_public ? [
                ['from' => $from, 'to' => $saleFrom, 'amount' => $price->price, 'sale' => false],
                ['from' => $saleFrom, 'to' => $saleTo, 'amount' => (int) $price->sale_price, 'sale' => true],
                ['from' => $saleTo, 'to' => $to, 'amount' => $price->price, 'sale' => false],
            ] : [] as $part) {
                if ($part['from'] < $part['to']) {
                    $parts[] = $part;
                }
            }
        }

        return $parts;
    }

    /**
     * What the variant has after this row of a change.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private static function merged(Variant $variant, array $row): array
    {
        $values = [...$variant->only(self::FIELDS), ...Arr::only($row, self::FIELDS)];

        if ($values['sale_price'] === null) {
            return [...$values, 'sale_from' => null, 'sale_until' => null];
        }

        $moment = fn (mixed $value): ?CarbonInterface => $value === null ? null : Date::parse($value)->setTimezone(config('app.timezone'))->startOfSecond();

        return [...$values, 'sale_from' => $moment($values['sale_from']) ?? now()->startOfSecond(), 'sale_until' => $moment($values['sale_until'])];
    }

    /**
     * @param  array{currency: string, price_days: int, price_limit: int|null, timezone: string}  $settings
     * @return array{string, string}|null the field and why
     */
    private static function refusal(Variant $variant, bool $isPublic, array $settings): ?array
    {
        if ($variant->price === null) {
            return ['price', __('Write the price.')];
        }

        if ($variant->sale_price === null || ! $variant->isDirty(self::FIELDS)) {
            return null;
        }

        if ($variant->sale_price >= $variant->price) {
            return ['sale_price', __('The sale price must be lower than the price.')];
        }

        if ($variant->sale_until !== null && ($variant->sale_until <= max($variant->sale_from, now()))) {
            return ['sale_until', __('The reduction must end after it begins, and not in the past.')];
        }

        $begins = $variant->sale_from?->isFuture() ? $variant->sale_from : now();
        $row = new self([...$variant->only(['currency', ...self::FIELDS]), 'is_public' => $isPublic, 'since' => now()]);
        $earlier = self::earlier([...$variant->prices, $row], $begins, $settings['price_days']);

        return $earlier === null || $variant->sale_price < $earlier ? null : ['sale_price', __('This is not a reduction: in the :days days before it the lowest price was :price. Give a sale price below that, or change the price.', [
            'days' => $settings['price_days'], 'price' => Money::text($earlier, $settings['currency']),
        ])];
    }

    /**
     * Whether what visitors pay, now or when a reduction begins or ends, or the price without the reduction, moves by more than this percentage.
     * Not from the price just before this one, or many small changes would pass.
     *
     * @param  array<string, mixed>|null  $confirmed  the last that a person set or confirmed, null when none did
     * @param  array<string, mixed>  $new
     */
    private static function isAbove(?int $limit, ?array $confirmed, array $new): bool
    {
        if ($limit === null || $confirmed === null) {
            return $limit !== null;
        }

        $old = (new Variant($confirmed))->only(self::FIELDS);
        $now = now();
        $moments = array_filter([$old['sale_from'], $old['sale_until'], $new['sale_from'], $new['sale_until']], fn (?CarbonInterface $moment): bool => $moment > $now);

        return array_any(
            [[$old['price'], $new['price']], ...array_map(fn (CarbonInterface $at): array => [(new Variant($old))->amount($at), (new Variant($new))->amount($at)], [$now, ...$moments])],
            fn (array $pair): bool => abs($pair[1] - $pair[0]) * 100 > $limit * $pair[0],
        );
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, int|string|null>
     */
    public static function shown(array $values): array
    {
        return array_map(fn (mixed $value): mixed => $value instanceof CarbonInterface ? $value->toIso8601String() : $value, Arr::only($values, self::FIELDS));
    }
}
