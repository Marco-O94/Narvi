<?php

namespace Narvi\Payments;

use App\Models\Integration;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Str;
use Narvi\Core\Modules\Modules;

/**
 * The services that can take the money, and the modules for which they do.
 */
#[Singleton]
final class Providers
{
    /** Those that both services take with two decimals. */
    public const array CURRENCIES = ['EUR', 'CZK', 'DKK', 'PLN', 'SEK', 'GBP', 'CHF', 'NOK', 'USD'];

    /** Kept from when only the shop took money: 0.2.0 and every connected site know their integrations by these names. */
    private const string MODULE = 'shop';

    private const array OWN = [Stripe::NAME => Stripe::class, PayPal::NAME => PayPal::class];

    /** @var array<string, class-string<PaymentProvider>> */
    private array $classes = self::OWN;

    /** @var array<string, class-string<Payment>> by module */
    private array $owners = [];

    public function __construct(private readonly Modules $modules, private readonly Application $app) {}

    /**
     * Say that a module takes money. It calls this in the boot() of its provider. Only with the first one can an administrator connect the services, and are their
     * messages heard.
     *
     * @param  class-string<Payment>  $payment  its model
     */
    public function serve(string $module, string $payment): void
    {
        if ($this->owners === []) {
            foreach (self::OWN as $name => $class) {
                $this->modules->integration(self::MODULE, $name, $class);
            }

            if (! $this->app->routesAreCached()) {
                require __DIR__.'/../routes/web.php';
            }
        }

        $this->owners[$module] = $payment;
    }

    /**
     * @param  string  $name  its integration is "shop/<name>"
     * @param  class-string<PaymentProvider>  $class
     */
    public function add(string $name, string $class): void
    {
        $this->classes[$name] = $class;
    }

    public function of(string $name): ?PaymentProvider
    {
        return isset($this->classes[$name]) ? app($this->classes[$name]) : null;
    }

    /**
     * What a visitor reads who chooses how to pay.
     *
     * @param  string  $choice  a provider, or Klarna
     */
    public function label(string $choice, string $language): string
    {
        return $choice === Klarna::NAME ? HostedProvider::word('klarna', $language) : $this->of($choice)?->label($language) ?? $choice;
    }

    /**
     * What a visitor can choose between. Klarna stands beside the card.
     *
     * @param  array<string, Integration>  $connected
     * @param  bool  $klarna  whether Klarna::offers() says yes
     * @return list<array{name: string, label: string}>
     */
    public function choices(array $connected, string $language, bool $klarna): array
    {
        $names = array_merge(...array_map(fn (string $name): array => $klarna && $name === Stripe::NAME ? [$name, Klarna::NAME] : [$name], array_keys($connected)));

        return array_map(fn (string $name): array => ['name' => $name, 'label' => $this->label($name, $language)], $names);
    }

    /**
     * The provider that takes the money of a choice.
     */
    public static function behind(string $choice): string
    {
        return $choice === Klarna::NAME ? Stripe::NAME : $choice;
    }

    /**
     * What one reads of a payment that was made.
     *
     * @param  string|null  $method  that of the payment. Without it only the name of Stripe is said: nobody knows here whether it was by card or in another way
     */
    public function paidWith(string $name, string $language, ?string $method = null): string
    {
        return match (true) {
            $name !== Stripe::NAME => $this->label($name, $language),
            $method === Klarna::NAME => $this->label($method, $language),
            $method === 'card' => $this->label($name, $language),
            $method !== null => 'Stripe ('.Str::headline($method).')',
            default => 'Stripe',
        };
    }

    /**
     * The payment that a provider means, of any module that is on. Null when it is of another site with the same account, or of a module that is off.
     *
     * @param  array<string, string|null>  $names  by column, the surest first
     */
    public function find(string $provider, array $names): ?Payment
    {
        foreach (array_filter($names, filled(...)) as $column => $value) {
            foreach ($this->owners as $payment) {
                if (($found = $payment::query()->where('provider', $provider)->where($column, $value)->first()) !== null) {
                    return $found;
                }
            }
        }

        return null;
    }

    /**
     * What an administrator connected, with real or with test keys. Not one whose keys cannot be read any more, because APP_KEY changed: nobody can pay with it.
     *
     * @return array<string, Integration> by the name of the provider
     */
    public function connected(): array
    {
        $names = array_combine(array_map(fn (string $name): string => self::MODULE."/$name", array_keys($this->classes)), array_keys($this->classes));

        return Integration::query()->whereIn('name', array_keys($names))->whereNotNull('connected_at')->orderBy('name')->get()
            ->filter(fn (Integration $connection): bool => $connection->getRawOriginal('secrets') === null || rescue(fn (): bool => $connection->secrets !== null, false, report: false))
            ->keyBy(fn (Integration $connection): string => $names[$connection->name])->all();
    }

    /**
     * Those that take real money.
     *
     * @return array<string, Integration>
     */
    public function live(): array
    {
        return array_filter($this->connected(), fn (Integration $connection, string $name): bool => ! app($this->classes[$name])->isTest($connection), ARRAY_FILTER_USE_BOTH);
    }
}
