<?php

namespace Narvi\Shop;

use App\Models\Setting;
use Closure;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * What holds for the whole shop.
 */
final class Shop
{
    private const string SETTING = 'shop';

    /**
     * Whether a visitor can buy on this site. Everything that would claim it asks here, such as a feed. The page of a product
     * and its "Offer" say only the price and the stock, which are true without a checkout.
     */
    public static function sells(): bool
    {
        // The cart and the checkout are not built: whoever builds them changes this line.
        return false;
    }

    /**
     * @return array{currency: string, price_days: int, price_limit: int|null, timezone: string} "price_days" are those of the lowest price that a reduction shows,
     *                                                                                           and "price_limit" the percentage of a change above which the price of an agent waits for a person: null for none. "timezone" is where a day begins and ends for the visitors
     */
    public static function settings(): array
    {
        /** @var array{currency: string, price_days: int, price_limit: int|null, timezone: string} */
        return [...['currency' => 'EUR', 'price_days' => 30, 'price_limit' => 20, 'timezone' => 'UTC'], ...(array) Setting::read(self::SETTING)];
    }

    /**
     * @param  array{currency: string, price_days: int, price_limit: int|null, timezone: string}  $settings
     */
    public static function save(array $settings): void
    {
        Setting::write(self::SETTING, $settings);
    }

    /**
     * Write and give the answer, or for a dry run give the same answer and leave no trace.
     *
     * @template T
     *
     * @param  Closure(): T  $write
     * @return T
     */
    public static function attempt(bool $dryRun, Closure $write): mixed
    {
        DB::beginTransaction();

        try {
            $answer = $write();
            $dryRun ? DB::rollBack() : DB::commit();

            return $answer;
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }
    }
}
