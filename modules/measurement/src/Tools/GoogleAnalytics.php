<?php

namespace Narvi\Measurement\Tools;

use App\Models\Integration;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Http;
use Narvi\Core\Modules\IntegrationGroup;
use Narvi\Measurement\ServiceRefused;
use stdClass;
use Throwable;

class GoogleAnalytics extends Tool implements GivesResults
{
    private ?string $token = null;

    public static function name(): string
    {
        return 'google-analytics';
    }

    public function title(): string
    {
        return 'Google Analytics';
    }

    public function group(): IntegrationGroup
    {
        return IntegrationGroup::Statistics;
    }

    public function description(): string
    {
        return __('Visits, pages and orders, in Google Analytics 4. In Google, turn off "Enhanced measurement" for this site, or some events count twice.');
    }

    public function visitorData(): ?string
    {
        return __('The address of each page that a visitor opens, the site they came from, what they press, their IP address and a code that recognizes their browser go to Google. The signals for advertising stay denied.');
    }

    protected function properties(): array
    {
        return [
            'measurementId' => ['type' => 'string', 'title' => __('Measurement ID'), 'pattern' => '^G-[A-Z0-9]{4,20}$', 'description' => __('The code of the web stream in Google Analytics, such as "G-ABC123DEF4".')],
            'property' => ['type' => 'string', 'title' => __('Property ID'), 'pattern' => '^[0-9]{5,15}$', 'description' => __('Only to read the numbers: the number of the property, under Admin, Property details. Not the measurement ID.')],
        ];
    }

    protected function optional(): array
    {
        return ['property'];
    }

    protected function script(stdClass $settings): string
    {
        return "https://www.googletagmanager.com/gtag/js?id={$settings->measurementId}";
    }

    public function hosts(): array
    {
        return ['https://www.googletagmanager.com', 'https://*.google-analytics.com', 'https://*.google.com'];
    }

    public function leaves(): array
    {
        return ['_ga'];
    }

    protected function onlyForServer(): array
    {
        return ['property'];
    }

    public function secrets(): array
    {
        return ['key' => ['label' => __('Key to read the numbers'), 'required' => false, 'hint' => __('The whole content of the JSON key of a service account that is a viewer of the property. The Google Analytics Data API must be on in its Google Cloud project. Without it the panel and your AI agent have no numbers of this tool.')]];
    }

    public function counted(stdClass $settings): string
    {
        return $settings->property ?? '';
    }

    public function gaps(): ?string
    {
        return __('Google may leave out rare rows, and changes the numbers of the last days.');
    }

    /**
     * @see https://developers.google.com/analytics/devguides/reporting/data/v1/rest/v1beta/properties/runReport
     */
    public function day(Integration $connection, string $day): array
    {
        $property = $connection->settings->property ?? throw new ServiceRefused('Write the property ID too: without it the key cannot read the numbers.');
        $names = array_flip($this->names());

        // shortcut: the 100000 rows with the most events, each a page and an event. Ask for the next ones with "offset" when a site has more in a day.
        $answer = Http::timeout(30)->withToken($this->token ??= $this->token($connection))->post("https://analyticsdata.googleapis.com/v1beta/properties/$property:runReport", [
            'dateRanges' => [['startDate' => $day, 'endDate' => $day]],
            'dimensions' => [['name' => 'pagePath'], ['name' => 'eventName']],
            'metrics' => [['name' => 'eventCount']],
            'dimensionFilter' => ['filter' => ['fieldName' => 'eventName', 'inListFilter' => ['values' => array_keys($names)]]],
            'orderBys' => [['metric' => ['metricName' => 'eventCount'], 'desc' => true]],
            'limit' => 100000,
        ]);

        if (! $answer->successful()) {
            throw ServiceRefused::answer($this->title(), $answer, 'error.message');
        }

        return array_map(
            fn (array $row): array => [$row['dimensionValues'][0]['value'], $names[$row['dimensionValues'][1]['value']], (int) $row['metricValues'][0]['value']],
            array_values($answer->json('rows') ?? []),
        );
    }

    /**
     * What opens the numbers for an hour, in exchange for the key.
     *
     * @see https://developers.google.com/identity/protocols/oauth2/service-account
     */
    private function token(Integration $connection): string
    {
        $key = json_decode($connection->secrets['key'] ?? '', true);
        $address = 'https://oauth2.googleapis.com/token';

        try {
            $signed = JWT::encode([
                'iss' => $key['client_email'], 'scope' => 'https://www.googleapis.com/auth/analytics.readonly', 'aud' => $address, 'iat' => time(), 'exp' => time() + 3600,
            ], $key['private_key'], 'RS256');
        } catch (Throwable) {
            throw new ServiceRefused('The Google key is not the JSON file of a service account, or a part of it is missing. Download it again and paste all of it.');
        }

        $answer = Http::timeout(15)->asForm()->post($address, ['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $signed]);

        return is_string($token = $answer->json('access_token')) && $token !== '' ? $token : throw ServiceRefused::answer('Google', $answer, 'error_description');
    }
}
