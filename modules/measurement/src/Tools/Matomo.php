<?php

namespace Narvi\Measurement\Tools;

use App\Models\Integration;
use Illuminate\Support\Facades\Http;
use Narvi\Core\Modules\IntegrationGroup;
use Narvi\Measurement\ServiceRefused;
use stdClass;

class Matomo extends Tool implements GivesResults
{
    public static function name(): string
    {
        return 'matomo';
    }

    public function title(): string
    {
        return 'Matomo';
    }

    public function group(): IntegrationGroup
    {
        return IntegrationGroup::Statistics;
    }

    public function description(): string
    {
        return __('Visits, pages and orders, on your own server or in the cloud of Matomo.');
    }

    public function visitorData(): ?string
    {
        return __('The address of each page that a visitor opens, the site they came from, what they press and their IP address go to the Matomo server at this address. Its owner decides who reads them.');
    }

    protected function properties(): array
    {
        return [
            'address' => ['type' => 'string', 'title' => __('Address of Matomo'), 'pattern' => self::ADDRESS, 'maxLength' => 200, 'description' => __('Where your Matomo is, such as "https://stats.example.com". The browser of each visitor runs the script that this address gives.')],
            'site' => ['type' => 'integer', 'title' => __('Number of the site'), 'minimum' => 1, 'maximum' => 1000000, 'description' => __('The ID of this site in Matomo, under Administration, Websites.')],
            'cookies' => ['type' => 'boolean', 'default' => false, 'description' => __('Recognize a visitor who comes back. Without it Matomo leaves no cookie and does not read the features of the browser.')],
        ];
    }

    protected function optional(): array
    {
        return ['cookies'];
    }

    protected function script(stdClass $settings): string
    {
        return self::under($settings, 'matomo.js');
    }

    protected function tryIt(Integration $connection): array
    {
        $settings = $connection->settings ?? new stdClass;
        $answer = Http::timeout(10)->asForm()->post(self::under($settings, 'matomo.php'), [
            'idsite' => $settings->site, 'rec' => 1, 'send_image' => 0, 'url' => url('/'), 'e_c' => 'Narvi', 'e_a' => 'test',
        ]);

        return [
            'ok' => $answer->successful(),
            'sent' => "The event \"test\" of the category \"Narvi\", for the site {$settings->site}. It counts as one visit.",
            'received' => $answer->successful() ? 'Matomo took it.' : "Matomo answered with the error {$answer->status()}. Check the address and the number of the site.",
        ];
    }

    public function hosts(): array
    {
        return $this->own();
    }

    public function leaves(): array
    {
        return ['_pk_', 'mtm_'];
    }

    public function leavesNothing(): bool
    {
        return ! ($this->settings()['cookies'] ?? false);
    }

    public function secrets(): array
    {
        return ['key' => ['label' => __('Key to read the numbers'), 'required' => false, 'for' => 'address', 'hint' => __('An auth token, from Personal, Security in Matomo, best of a user who can only see this site. Without it the panel and your AI agent have no numbers of this tool.')]];
    }

    public function counted(stdClass $settings): string
    {
        return self::under($settings, "?idSite=$settings->site");
    }

    public function gaps(): ?string
    {
        return __('Matomo says on which page something happened only for page views: the rest are numbers of the whole site. Links to other sites, checkouts and orders are only in Matomo.');
    }

    /**
     * @see https://developer.matomo.org/api-reference/api
     */
    public function day(Integration $connection, string $day): array
    {
        $rows = [];

        foreach ($this->report($connection, $day, 'Actions.getPageUrls') as $row) {
            // The row "Others", without an address, adds up the pages that Matomo does not keep one by one.
            $rows[] = [$row['url'] ?? null, 'page_view', (int) $row['nb_hits']];
        }

        foreach ($this->report($connection, $day, 'Events.getAction') as $row) {
            // The script of Matomo gives our own names as the action.
            if (($this->names()[$row['label']] ?? null) === 'trackEvent') {
                $rows[] = [null, $row['label'], (int) $row['nb_events']];
            }
        }

        return $rows;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function report(Integration $connection, string $day, string $method): array
    {
        $settings = $connection->settings ?? new stdClass;
        // In the body: an address with the token would be in the log of that server.
        $answer = Http::timeout(30)->asForm()->post(self::under($settings, 'index.php'), [
            'module' => 'API', 'method' => $method, 'idSite' => $settings->site, 'period' => 'day', 'date' => $day,
            'flat' => $method === 'Actions.getPageUrls' ? 1 : 0, 'filter_limit' => -1, 'format' => 'JSON', 'token_auth' => $connection->secrets['key'] ?? '',
        ]);

        // It answers 200 to an error too.
        if (! $answer->successful() || ! is_array($answer->json()) || $answer->json('result') === 'error') {
            throw ServiceRefused::answer($this->title(), $answer, 'message');
        }

        return array_values($answer->json());
    }
}
