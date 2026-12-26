<?php

namespace App;

use App\Models\Integration;
use Narvi\Core\Blocks\SchemaValidator;
use Narvi\Core\Blocks\Violation;
use Narvi\Core\Modules\IntegrationAdapter;
use Narvi\Core\Modules\IntegrationGroup;
use Narvi\Core\Modules\Modules;
use Narvi\Core\Modules\ReceivesMessages;
use Narvi\Core\Modules\TestableIntegration;
use stdClass;

/**
 * The services that the modules can talk to, with what the site knows of each one. The panel and the MCP server read them here.
 */
final readonly class Integrations
{
    public function __construct(private Modules $modules) {}

    public function adapter(string $name): ?IntegrationAdapter
    {
        [$module, $own] = [...explode('/', $name, 2), ''];
        $class = $this->modules->integrations[$module][$own] ?? null;

        return $class === null ? null : app($class);
    }

    /**
     * How many have settings that an agent proposes, of the modules that are on.
     */
    public function waiting(): int
    {
        $names = [];

        foreach ($this->modules->integrations as $module => $adapters) {
            array_push($names, ...array_map(fn (string $own): string => "$module/$own", array_keys($adapters)));
        }

        return $names === [] ? 0 : Integration::query()->whereIn('name', $names)->whereNotNull('proposal')->count();
    }

    /**
     * By group and then in alphabetical order, so that none is recommended. Never a secret, only whether there is one.
     *
     * @return list<array{name: string, group: IntegrationGroup, title: string, description: string, visitor_data: string|null, schema: stdClass, settings: stdClass|null, secrets: list<array{name: string, label: string, hint: string|null, required: bool, saved: bool, for: string|null}>, testable: bool, messages: array{address: string, hint: string}|null, connected_at: string|null, worked_at: string|null, failed_at: string|null, error: string|null, proposal: stdClass|null, proposed_at: string|null}>
     */
    public function all(): array
    {
        $stored = Integration::query()->get()->keyBy('name');
        $all = [];

        foreach ($this->modules->integrations as $module => $adapters) {
            foreach (array_keys($adapters) as $own) {
                $adapter = $this->adapter($name = "$module/$own") ?? abort(404);
                $connection = $stored->get($name) ?? new Integration;
                $saved = $connection->savedSecrets();
                $schema = self::schema($adapter);
                // A setting that this version of the module does not have any more would refuse every other one.
                $known = fn (?stdClass $settings): ?stdClass => $settings === null ? null : (object) array_intersect_key((array) $settings, (array) $schema->properties);

                $all[] = [
                    'name' => $name,
                    'group' => $adapter->group(),
                    'title' => $adapter->title(),
                    'description' => $adapter->description(),
                    'visitor_data' => $adapter->visitorData(),
                    'schema' => $schema,
                    'settings' => $known($connection->settings),
                    'secrets' => array_map(fn (string $secret, array $about): array => [
                        'name' => $secret,
                        'label' => $about['label'],
                        'hint' => $about['hint'] ?? null,
                        'required' => $about['required'] ?? true,
                        'saved' => isset($saved[$secret]),
                        'for' => $about['for'] ?? null,
                    ], array_keys($adapter->secrets()), $adapter->secrets()),
                    'testable' => $adapter instanceof TestableIntegration,
                    'messages' => $adapter instanceof ReceivesMessages ? ['address' => $adapter->messagesAt(), 'hint' => $adapter->messagesHint()] : null,
                    'connected_at' => $connection->connected_at?->toIso8601String(),
                    'worked_at' => $connection->worked_at?->toIso8601String(),
                    'failed_at' => $connection->failed_at?->toIso8601String(),
                    'error' => $connection->error,
                    'proposal' => $known($connection->proposal),
                    'proposed_at' => $connection->proposed_at?->toIso8601String(),
                ];
            }
        }

        $order = array_flip(array_column(IntegrationGroup::cases(), 'value'));
        usort($all, fn (array $a, array $b): int => [$order[$a['group']->value], mb_strtolower($a['title'])] <=> [$order[$b['group']->value], mb_strtolower($b['title'])]);

        return $all;
    }

    /**
     * What is wrong with settings that a person or an agent sent.
     *
     * @return list<Violation>
     */
    public function violations(IntegrationAdapter $adapter, mixed $settings): array
    {
        $violations = (new SchemaValidator)->check($settings, self::schema($adapter), 'arguments', '/settings');

        foreach ($violations === [] ? get_object_vars($settings) : [] as $name => $value) {
            if (! SchemaValidator::isStorable($value)) {
                $violations[] = new Violation('arguments', '/settings'.SchemaValidator::pointer($name), 'storage', __('The value cannot be stored. Remove NUL characters.'));
            }
        }

        return $violations;
    }

    private static function schema(IntegrationAdapter $adapter): stdClass
    {
        return (object) json_decode((string) json_encode($adapter->schema()));
    }
}
