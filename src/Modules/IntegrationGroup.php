<?php

namespace Narvi\Core\Modules;

/**
 * Where the panel shows an integration, in this order.
 */
enum IntegrationGroup: string
{
    case Statistics = 'statistics';
    case Advertising = 'advertising';
    case ProductFeeds = 'product_feeds';
    case SearchEngines = 'search_engines';
    case Payments = 'payments';

    public function title(): string
    {
        return match ($this) {
            self::Statistics => 'Statistics',
            self::Advertising => 'Advertising',
            self::ProductFeeds => 'Product feeds',
            self::SearchEngines => 'Search engines',
            self::Payments => 'Payments',
        };
    }
}
