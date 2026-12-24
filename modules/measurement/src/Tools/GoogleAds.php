<?php

namespace Narvi\Measurement\Tools;

use Narvi\Core\Modules\IntegrationGroup;
use stdClass;

class GoogleAds extends Tool
{
    public static function name(): string
    {
        return 'google-ads';
    }

    public function title(): string
    {
        return 'Google Ads';
    }

    public function group(): IntegrationGroup
    {
        return IntegrationGroup::Advertising;
    }

    public function description(): string
    {
        return 'Which of your ads on Google lead to a message, a call or an order.';
    }

    public function visitorData(): ?string
    {
        return 'The address of each page that a visitor opens, which ad they came from, their messages and orders without their content, their IP address and a code that recognizes their browser go to Google, which can use them for its own advertising.';
    }

    protected function properties(): array
    {
        $label = fn (string $what): array => ['type' => 'string', 'pattern' => '^[A-Za-z0-9_-]{5,60}$', 'description' => "The label of the conversion for $what: what follows the slash in \"AW-123456789/AbC-dEf\". Without one it is not a conversion."];

        return [
            'conversionId' => ['type' => 'string', 'title' => 'Conversion ID', 'pattern' => '^AW-[0-9]{5,20}$', 'description' => 'The code of the account in Google Ads, such as "AW-123456789".'],
            'formLabel' => $label('a form that was sent'),
            'contactLabel' => $label('a press on a telephone number, an email or a chat'),
            'purchaseLabel' => $label('an order'),
            'personalised' => ['type' => 'boolean', 'default' => false, 'description' => 'Also let Google show your ads again to who visited the site. It sends every page and product that they see.'],
        ];
    }

    protected function optional(): array
    {
        return ['formLabel', 'contactLabel', 'purchaseLabel', 'personalised'];
    }

    /** Only what it gets as it is set up. */
    public function names(): array
    {
        $settings = $this->settings() ?? [];
        $labels = array_filter(['contact_click' => $settings['contactLabel'] ?? null, 'form_sent' => $settings['formLabel'] ?? null, 'purchase' => $settings['purchaseLabel'] ?? null]);

        $isPersonalised = $settings['personalised'] ?? false;
        // For the audiences it hears of an order too, under another name.
        $names = [...parent::names(), ...$isPersonalised && ! isset($labels['purchase']) ? ['purchase' => 'purchase'] : []];

        return array_filter($names, fn (string $sent, string $name): bool => $sent === 'conversion' ? isset($labels[$name]) : $isPersonalised, ARRAY_FILTER_USE_BOTH);
    }

    protected function script(stdClass $settings): string
    {
        return "https://www.googletagmanager.com/gtag/js?id={$settings->conversionId}";
    }

    public function hosts(): array
    {
        return ['https://www.googletagmanager.com', 'https://www.googleadservices.com', 'https://googleads.g.doubleclick.net', 'https://ad.doubleclick.net', 'https://pagead2.googlesyndication.com', 'https://www.google.com'];
    }

    public function leaves(): array
    {
        return ['_gcl_', '_gac_'];
    }
}
