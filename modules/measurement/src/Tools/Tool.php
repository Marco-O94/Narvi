<?php

namespace Narvi\Measurement\Tools;

use App\Models\Integration;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Narvi\Core\Modules\IntegrationGroup;
use Narvi\Core\Modules\MeasurementAdapter;
use Narvi\Core\Modules\Purpose;
use Narvi\Core\Modules\TestableIntegration;
use Narvi\Measurement\ServiceRefused;
use stdClass;

/**
 * A tool that an administrator connects under Integrations, and that a page then loads with its script in
 * resources/js/measurement/. The script and names.json say the same names: a test compares them.
 */
abstract class Tool implements MeasurementAdapter, TestableIntegration
{
    /** The host of a server that anybody can run. The script of the tool comes from there, so only https. */
    protected const string ADDRESS = '^https://[a-z0-9]([a-z0-9.-]*[a-z0-9])?(:[0-9]{1,5})?(/[A-Za-z0-9_-][A-Za-z0-9._-]*)*/?$';

    /** The name of its script and of its integration. */
    abstract public static function name(): string;

    /**
     * The settings, by name. Each is required unless optional() has it.
     *
     * @return array<string, array<string, mixed>>
     */
    abstract protected function properties(): array;

    /** What the browser of a visitor downloads first. */
    abstract protected function script(stdClass $settings): string;

    /** @return list<string> */
    protected function optional(): array
    {
        return [];
    }

    /**
     * The settings with which the server reads the numbers: no visitor gets them.
     *
     * @return list<string>
     */
    protected function onlyForServer(): array
    {
        return [];
    }

    /** What a test cannot say, because the service answers the same to a wrong code. */
    protected function unsure(): string
    {
        return ' It gives the same answer to a wrong code: open the site, agree, and look for your visit in '.$this->title().'.';
    }

    public function purpose(): Purpose
    {
        return $this->group() === IntegrationGroup::Advertising ? Purpose::Marketing : Purpose::Statistics;
    }

    public function schema(): array
    {
        $properties = $this->properties();

        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => array_values(array_diff(array_keys($properties), $this->optional())),
            'properties' => $properties,
        ];
    }

    public function settings(): ?array
    {
        $request = request();

        // Every public page asks each tool: one query for all of them.
        if (! $request->attributes->has(self::class)) {
            $request->attributes->set(self::class, Integration::query()->whereLike('name', 'measurement/%')->whereNotNull('connected_at')->pluck('settings', 'name'));
        }

        $settings = $request->attributes->get(self::class)->get('measurement/'.static::name());

        return $settings === null ? null : Arr::except((array) $settings, $this->onlyForServer());
    }

    public function secrets(): array
    {
        return [];
    }

    /** For TakesServerEvents: without the key nothing of a visitor is kept. */
    public function hearsServer(): bool
    {
        return isset(Integration::connected('measurement/'.static::name())?->savedSecrets()['key']);
    }

    /** With the settings of now. leaves() has what it left with others too. */
    public function leavesNothing(): bool
    {
        return $this->leaves() === [];
    }

    public function names(): array
    {
        /** @var array<string, array<string, string>> $names */
        $names = json_decode((string) file_get_contents(__DIR__.'/names.json'), true, flags: JSON_THROW_ON_ERROR);

        return $names[static::name()];
    }

    public function sendTest(Integration $connection): array
    {
        $test = $this->tryIt($connection);

        if (! $test['ok'] || ! isset($connection->savedSecrets()['key'])) {
            return $test;
        }

        if (! $this instanceof GivesResults) {
            return [...$test, 'received' => "{$test['received']} The key for the events from the server was not tried, because a try would count: the first error of a real event shows here."];
        }

        $test['sent'] .= ' And a question about the numbers of yesterday.';

        try {
            $views = array_sum(array_map(fn (array $row): int => $row[1] === 'page_view' ? $row[2] : 0, $this->day($connection, now()->subDay()->toDateString())));
        } catch (ServiceRefused $refused) {
            return [...$test, 'ok' => false, 'received' => "{$test['received']} The key for the numbers does not work: {$refused->getMessage()}"];
        }

        return [...$test, 'received' => "{$test['received']} The key for the numbers works: it counted $views page views yesterday."];
    }

    /**
     * @return array{ok: bool, sent: string, received: string}
     */
    protected function tryIt(Integration $connection): array
    {
        $address = $this->script($connection->settings ?? new stdClass);
        $answer = Http::timeout(10)->get($address);

        return [
            'ok' => $answer->successful(),
            'sent' => "A request for $address, as the browser of a visitor does. It counts no visit.",
            'received' => $answer->successful()
                ? $this->title().' answered.'.$this->unsure()
                : $this->title()." answered with the error {$answer->status()}. Check the settings.",
        ];
    }

    /**
     * The scheme and the host of an address in the settings.
     *
     * @return list<string>
     */
    protected function own(): array
    {
        $address = $this->settings()['address'] ?? null;

        return is_string($address) ? [implode('/', array_slice(explode('/', $address), 0, 3))] : [];
    }

    protected static function under(stdClass $settings, string $path): string
    {
        return rtrim($settings->address, '/')."/$path";
    }
}
