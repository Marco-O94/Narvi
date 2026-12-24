<?php

namespace Narvi\Measurement\Tools;

use App\Models\Integration;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Narvi\Core\Modules\IntegrationGroup;
use Narvi\Measurement\ServiceRefused;
use stdClass;

class Umami extends Tool implements GivesResults
{
    public static function name(): string
    {
        return 'umami';
    }

    public function title(): string
    {
        return 'Umami';
    }

    public function group(): IntegrationGroup
    {
        return IntegrationGroup::Statistics;
    }

    public function description(): string
    {
        return 'Visits and pages in a simple form, on your own server or in the cloud of Umami.';
    }

    public function visitorData(): ?string
    {
        return 'The address of each page that a visitor opens, the site they came from, what they press, the size of their screen and their IP address go to the Umami server at this address.';
    }

    protected function properties(): array
    {
        return [
            'address' => ['type' => 'string', 'title' => 'Address of Umami', 'pattern' => self::ADDRESS, 'maxLength' => 200, 'default' => 'https://cloud.umami.is', 'description' => '"https://cloud.umami.is", or that of your own server. The browser of each visitor runs the script that this address gives.'],
            'website' => ['type' => 'string', 'title' => 'Website ID', 'pattern' => '^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$', 'description' => 'The ID of this site in Umami, under Settings, Websites.'],
        ];
    }

    protected function script(stdClass $settings): string
    {
        return self::under($settings, 'script.js');
    }

    public function hosts(): array
    {
        $own = $this->own();

        // The cloud takes the events at another address.
        return $own === ['https://cloud.umami.is'] ? [...$own, 'https://gateway.umami.is'] : $own;
    }

    public function leaves(): array
    {
        return [];
    }

    public function secrets(): array
    {
        return ['key' => ['label' => 'Key to read the numbers', 'required' => false, 'for' => 'address', 'hint' => 'An API key of Umami 3, from its settings. Without it the panel and your AI agent have no numbers of this tool.']];
    }

    public function counted(stdClass $settings): string
    {
        return self::under($settings, $settings->website);
    }

    public function gaps(): ?string
    {
        return 'Umami says on which page something happened only for page views: the rest are numbers of the whole site.';
    }

    /**
     * @see https://docs.umami.is/docs/api/website-stats
     */
    public function day(Integration $connection, string $day): array
    {
        $names = array_flip($this->names());
        $rows = array_map(fn (array $row): array => [$row['name'], 'page_view', (int) $row['pageviews']], $this->ask($connection, $day, 'metrics/expanded', 'path'));

        foreach ($this->ask($connection, $day, 'metrics', 'event') as $row) {
            if (isset($names[$row['x']])) {
                $rows[] = [null, $names[$row['x']], (int) $row['y']];
            }
        }

        return $rows;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function ask(Integration $connection, string $day, string $what, string $type): array
    {
        $settings = $connection->settings ?? new stdClass;
        $address = $this->isCloud($settings) ? 'https://api.umami.is/v1' : self::under($settings, 'api');
        $start = CarbonImmutable::parse($day, 'UTC');
        $answer = Http::timeout(30)->withToken($connection->secrets['key'] ?? '')->get("$address/websites/$settings->website/$what", [
            'type' => $type, 'startAt' => $start->getTimestampMs(), 'endAt' => $start->addDay()->getTimestampMs() - 1, 'limit' => 10000,
        ]);

        return $answer->successful() && is_array($rows = $answer->json()) && array_is_list($rows) ? $rows : throw ServiceRefused::answer($this->title(), $answer, 'error.message');
    }

    private function isCloud(stdClass $settings): bool
    {
        return rtrim($settings->address, '/') === 'https://cloud.umami.is';
    }
}
