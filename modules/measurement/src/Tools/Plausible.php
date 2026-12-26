<?php

namespace Narvi\Measurement\Tools;

use App\Models\Integration;
use Illuminate\Support\Facades\Http;
use Narvi\Core\Modules\IntegrationGroup;
use Narvi\Measurement\ServiceRefused;
use stdClass;

class Plausible extends Tool implements GivesResults
{
    public static function name(): string
    {
        return 'plausible';
    }

    public function title(): string
    {
        return 'Plausible';
    }

    public function group(): IntegrationGroup
    {
        return IntegrationGroup::Statistics;
    }

    public function description(): string
    {
        return __('Visits and pages in a simple form, on your own server or in the cloud of Plausible.');
    }

    public function visitorData(): ?string
    {
        return __('The address of each page that a visitor opens, the site they came from, what they press, how long they stay and their IP address go to the Plausible server at this address.');
    }

    protected function properties(): array
    {
        return [
            'address' => ['type' => 'string', 'title' => __('Address of Plausible'), 'pattern' => self::ADDRESS, 'maxLength' => 200, 'default' => 'https://plausible.io', 'description' => __('"https://plausible.io", or that of your own server. The browser of each visitor runs the script that this address gives.')],
            'script' => ['type' => 'string', 'title' => __('Name of the script'), 'pattern' => '^pa-[A-Za-z0-9_-]{5,60}$', 'description' => __('From the installation of the site in Plausible: what is between "/js/" and ".js", such as "pa-AbC123".')],
            'site' => ['type' => 'string', 'title' => __('Domain in Plausible'), 'pattern' => '^[a-z0-9][a-z0-9./_-]{1,200}$', 'description' => __('Only to read the numbers: how Plausible calls the site, such as "example.com".')],
        ];
    }

    protected function optional(): array
    {
        return ['site'];
    }

    protected function script(stdClass $settings): string
    {
        return self::under($settings, "js/{$settings->script}.js");
    }

    protected function unsure(): string
    {
        return ' It knows this script.';
    }

    public function hosts(): array
    {
        return $this->own();
    }

    public function leaves(): array
    {
        return [];
    }

    protected function onlyForServer(): array
    {
        return ['site'];
    }

    public function secrets(): array
    {
        return ['key' => ['label' => __('Key to read the numbers'), 'required' => false, 'for' => 'address', 'hint' => __('A key of the Stats API, from the API keys in the settings of Plausible. In the cloud it needs the Business plan. Without it the panel and your AI agent have no numbers of this tool.')]];
    }

    public function counted(stdClass $settings): string
    {
        return self::under($settings, $settings->site ?? '');
    }

    public function gaps(): ?string
    {
        return __('Plausible gives an event other than a page view only once a goal of the site there has the same name, such as "Form: Submission".');
    }

    /**
     * @see https://plausible.io/docs/stats-api
     */
    public function day(Integration $connection, string $day): array
    {
        $names = array_flip($this->names());
        $rows = array_map(fn (array $row): array => [$row['dimensions'][0], 'page_view', (int) $row['metrics'][0]], $this->ask($connection, $day, 'pageviews', ['event:page']));

        foreach ($this->ask($connection, $day, 'events', ['event:page', 'event:goal']) as $row) {
            // The site can have goals of its own.
            if (isset($names[$row['dimensions'][1]])) {
                $rows[] = [$row['dimensions'][0], $names[$row['dimensions'][1]], (int) $row['metrics'][0]];
            }
        }

        return $rows;
    }

    /**
     * shortcut: the first 10000 rows. Ask for the next ones with "pagination" when a site has more in a day.
     *
     * @param  list<string>  $dimensions
     * @return list<array{dimensions: list<string>, metrics: list<int>}>
     */
    private function ask(Integration $connection, string $day, string $metric, array $dimensions): array
    {
        $settings = $connection->settings ?? new stdClass;
        $answer = Http::timeout(30)->withToken($connection->secrets['key'] ?? '')->post(self::under($settings, 'api/v2/query'), [
            'site_id' => $settings->site ?? throw new ServiceRefused('Write the domain in Plausible too: without it the key cannot read the numbers.'),
            'metrics' => [$metric], 'date_range' => [$day, $day], 'dimensions' => $dimensions,
        ]);

        return $answer->successful() && is_array($rows = $answer->json('results')) ? array_values($rows) : throw ServiceRefused::answer($this->title(), $answer, 'error');
    }
}
