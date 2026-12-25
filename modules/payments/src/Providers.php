<?php

namespace Narvi\Payments;

use App\Models\Integration;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Contracts\Foundation\Application;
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
     * @param  bool  $klarna  whether Klarna is offered for it
     */
    public function label(string $name, string $language, bool $klarna = false): string
    {
        $provider = $this->of($name);

        return ($provider instanceof Stripe ? $provider->label($language, $klarna) : $provider?->label($language)) ?? $name;
    }

    /**
     * What one reads of a payment that was made. Of Stripe only the name: nobody knows here whether it was by card or in another way.
     */
    public function paidWith(string $name, string $language): string
    {
        return $name === Stripe::NAME ? 'Stripe' : $this->label($name, $language);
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
