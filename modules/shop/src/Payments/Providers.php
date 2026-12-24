<?php

namespace Narvi\Shop\Payments;

use App\Models\Integration;
use Illuminate\Http\Request;
use Narvi\Shop\Shop;

/**
 * The services that can take the money. A singleton, filled when the module starts.
 */
final class Providers
{
    /** @var array<string, class-string<PaymentProvider>> */
    private array $classes = [];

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
     * What an administrator connected, with real or with test keys. Not one whose keys cannot be read any more, because APP_KEY changed: nobody can pay with it.
     *
     * @return array<string, Integration> by the name of the provider
     */
    public function connected(): array
    {
        if ($this->classes === []) {
            return [];
        }

        $names = array_combine(array_map(fn (string $name): string => "shop/$name", array_keys($this->classes)), array_keys($this->classes));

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

    /**
     * Those with which this visitor can pay now. The ones with test keys are only for an administrator, while the shop is closed to the others.
     *
     * @return array<string, Integration>
     */
    public function for(Request $request): array
    {
        return match (true) {
            Shop::sells() => $this->live(),
            Shop::opensFor($request) => $this->connected(),
            default => [],
        };
    }
}
