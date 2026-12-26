<?php

namespace Narvi\Measurement\Tools;

use App\Models\Integration;
use Illuminate\Support\Facades\Http;
use Narvi\Core\Modules\IntegrationGroup;
use Narvi\Measurement\ServiceRefused;
use stdClass;

class PostHog extends Tool implements GivesResults
{
    public static function name(): string
    {
        return 'posthog';
    }

    public function title(): string
    {
        return 'PostHog';
    }

    public function group(): IntegrationGroup
    {
        return IntegrationGroup::Statistics;
    }

    public function description(): string
    {
        return __('How a product is used, in the cloud of PostHog. Most sites need less than this.');
    }

    public function visitorData(): ?string
    {
        return __('The address of each page that a visitor opens, the site they came from, what they press and their IP address go to PostHog. With the recordings also what they see, scroll and press on each page, and its whole address.');
    }

    protected function properties(): array
    {
        return [
            'region' => ['type' => 'string', 'enum' => ['eu', 'us'], 'description' => __('Where PostHog keeps the data of this project: the European Union or the United States.')],
            'projectKey' => ['type' => 'string', 'title' => __('Project key'), 'pattern' => '^phc_[A-Za-z0-9]{3,100}$', 'description' => __('The public key of the project, which starts with "phc_". Not a personal key.')],
            'cookies' => ['type' => 'boolean', 'default' => false, 'description' => __('Recognize a visitor who comes back. Without it nothing is left in the browser, and "cookieless" must be on in the settings of the PostHog project, or it drops every event.')],
            'recordings' => ['type' => 'boolean', 'default' => false, 'description' => __('Record what visitors see and do: the pages, the pointer, what they press and scroll. What they type is hidden. A recording also holds the whole address of each page, with what follows the "?". Say it in the policy page, and turn it on in PostHog too. It needs the cookies.')],
            'project' => ['type' => 'string', 'title' => __('Project ID'), 'pattern' => '^[0-9]{1,12}$', 'description' => __('Only to read the numbers: the number of the project, in its settings.')],
        ];
    }

    protected function optional(): array
    {
        return ['project', 'cookies', 'recordings'];
    }

    protected function script(stdClass $settings): string
    {
        return "https://{$settings->region}-assets.i.posthog.com/array/{$settings->projectKey}/config";
    }

    protected function unsure(): string
    {
        return ' It knows this key.';
    }

    public function hosts(): array
    {
        $region = $this->settings()['region'] ?? 'eu';

        return ["https://$region-assets.i.posthog.com", "https://$region.i.posthog.com"];
    }

    public function leaves(): array
    {
        return ['ph_', '__ph_'];
    }

    public function leavesNothing(): bool
    {
        return ! ($this->settings()['cookies'] ?? false);
    }

    protected function onlyForServer(): array
    {
        return ['project'];
    }

    public function secrets(): array
    {
        return ['key' => ['label' => __('Key to read the numbers'), 'required' => false, 'hint' => __('A personal API key, which starts with "phx_", with nothing but the permission "Query Read" and only for this project. Without it the panel and your AI agent have no numbers of this tool.')]];
    }

    public function counted(stdClass $settings): string
    {
        return "$settings->region/".($settings->project ?? '');
    }

    public function gaps(): ?string
    {
        return null;
    }

    /**
     * @see https://posthog.com/docs/api/queries
     */
    public function day(Integration $connection, string $day): array
    {
        $project = $connection->settings->project ?? throw new ServiceRefused('Write the project ID too: without it the key cannot read the numbers.');
        $names = array_flip($this->names());
        $answer = Http::timeout(30)->withToken($connection->secrets['key'] ?? '')->post("https://{$connection->settings->region}.posthog.com/api/projects/$project/query/", [
            'name' => 'Narvi: events of a day',
            'query' => [
                'kind' => 'HogQLQuery',
                'query' => 'SELECT properties.$pathname, event, count() FROM events WHERE toDate(timestamp) = toDate({day}) AND event IN {names} GROUP BY 1, 2 ORDER BY 3 DESC LIMIT 50000',
                'values' => ['day' => $day, 'names' => array_keys($names)],
            ],
        ]);

        return $answer->successful() && is_array($rows = $answer->json('results'))
            ? array_map(fn (array $row): array => [$row[0], $names[$row[1]], (int) $row[2]], array_values($rows))
            : throw ServiceRefused::answer($this->title(), $answer, 'detail');
    }
}
