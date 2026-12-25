<?php

namespace Narvi\Payments;

use App\Models\Integration;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Klarna is a choice of its own for who pays, and no provider: the page of Stripe then takes nothing else. Here is whether they may. Stripe knows the amounts that Klarna takes in each country, and
 * has the last word.
 *
 * @see https://docs.stripe.com/payments/klarna
 */
final class Klarna
{
    /** The choice in a form, and the means of payment at Stripe. */
    public const string NAME = 'klarna';

    /** The countries of the buyers, by the currency in which Klarna serves them. */
    private const array COUNTRIES = [
        'EUR' => ['AT', 'BE', 'DE', 'ES', 'FI', 'FR', 'GR', 'IE', 'IT', 'NL', 'PT'],
        'AUD' => ['AU'], 'CAD' => ['CA'], 'CHF' => ['CH'], 'CZK' => ['CZ'], 'DKK' => ['DK'], 'GBP' => ['GB'], 'NOK' => ['NO'], 'NZD' => ['NZ'], 'PLN' => ['PL'], 'RON' => ['RO'], 'SEK' => ['SE'],
        'USD' => ['US'],
    ];

    /**
     * Whether somebody may choose Klarna for this. Ask it outside a transaction, because it may ask Stripe.
     *
     * @param  Integration|null  $stripe  how it is connected, null while it is not
     * @param  bool  $fits  whether what is sold may be paid with it, which only its module knows: no company buys it, it is paid in full, and it comes soon
     * @param  string|null  $country  of who pays, when it is known
     * @return bool|null null when nobody chose yet, as in a connection of 0.2.0: Stripe then goes by its Dashboard. A module that must never offer it by accident takes only true for a yes
     */
    public static function offers(?Integration $stripe, bool $fits, string $currency, ?string $country): ?bool
    {
        $setting = $stripe->settings->klarna ?? null;

        if ($stripe === null || $setting === null) {
            return null;
        }

        $countries = self::COUNTRIES[$currency] ?? [];

        return $setting === 'yes' && $fits && ($country === null ? $countries !== [] : in_array($country, $countries, true)) && self::state($stripe) !== 'off';
    }

    /**
     * Whether Klarna is on in the Dashboard of Stripe, as it was within the last hour.
     *
     * @return 'on'|'off'|'unknown'
     */
    public static function state(Integration $stripe): string
    {
        /** @var 'on'|'off'|'unavailable'|'unknown' $state */
        $state = Cache::get(self::key($stripe)) ?? self::look($stripe);

        return $state === 'unavailable' ? 'off' : $state;
    }

    /**
     * Ask Stripe now. A key may lack the permission for this and still take money, so no answer says anything about the connection.
     *
     * @see https://docs.stripe.com/api/payment_method_configurations/list
     *
     * @return 'on'|'off'|'unavailable'|'unknown' "unavailable" when it is on, but not for this account
     */
    public static function look(Integration $stripe): string
    {
        try {
            $answer = Http::connectTimeout(3)->timeout(3)->withoutRedirecting()->acceptJson()->withToken($stripe->savedSecrets()['key'] ?? '')
                ->withHeaders(['Stripe-Version' => Stripe::VERSION])->get('https://api.stripe.com/v1/payment_method_configurations', ['limit' => 100]);
            $all = $answer->successful() ? $answer->json('data') : null;
        } catch (ConnectionException) {
            $all = null;
        }

        // Those of an application that is connected to the account have its name.
        $used = array_find(is_array($all) ? $all : [], fn (mixed $one): bool => is_array($one) && ($one['is_default'] ?? null) === true && ($one['active'] ?? null) === true && ($one['application'] ?? null) === null);
        $state = match ([$used['klarna']['display_preference']['value'] ?? null, $used['klarna']['available'] ?? null]) {
            ['on', true] => 'on',
            ['on', false] => 'unavailable',
            ['off', true], ['off', false] => 'off',
            default => 'unknown',
        };
        Cache::put(self::key($stripe), $state, now()->addHour());

        return $state;
    }

    private static function key(Integration $stripe): string
    {
        return "payments.klarna.$stripe->id.{$stripe->connected_at?->getTimestamp()}";
    }
}
