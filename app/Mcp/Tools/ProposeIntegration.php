<?php

namespace App\Mcp\Tools;

use App\Integrations;
use App\Mcp\Administration;
use App\Models\Integration;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Narvi\Core\Blocks\SchemaValidator;
use Narvi\Core\Blocks\Violation;

#[Name('propose_integration')]
#[Description('Propose the settings of a service from list_integrations. Nothing is connected or changed: a person compares them with those of now in the admin panel, under Integrations, types the secrets, confirms which data of visitors goes to somebody else, and saves or refuses them. Send all the settings, not only those that change. They are public: never put a password, a key or a token in one, and do not ask the user for it. What you propose takes the place of what still waits for a person.')]
#[IsReadOnly(false)]
#[IsDestructive(false)]
#[IsIdempotent]
#[IsOpenWorld(false)]
class ProposeIntegration extends NarviTool implements Administration
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'integration' => $schema->string()->required()
                ->description('The "name" from list_integrations, such as "module/service".'),
            'settings' => $schema->object()->required()
                ->description('All the settings, valid against the "schema" that list_integrations gives.'),
            'dry_run' => $this->dryRunSchema($schema),
        ];
    }

    protected function changesPublicSite(Request $request): bool
    {
        return false;
    }

    public function run(Request $request, Integrations $integrations): ResponseFactory
    {
        $violations = $this->check($request, [
            'integration' => ['required', 'string', 'max:255'],
            'settings' => ['present'],
            'dry_run' => ['boolean:strict'],
        ]);

        if ($violations !== []) {
            return $this->refuse($violations);
        }

        $adapter = $integrations->adapter($request->get('integration'));

        if ($adapter === null) {
            return $this->refuse([new Violation('arguments', '/integration', 'exists', 'No integration has this name. Call list_integrations to see them.', $request->get('integration'))]);
        }

        $settings = $request->get('settings');
        $settings = $settings === [] ? (object) [] : json_decode((string) json_encode($settings));

        // Without what was sent: it may be the secret itself.
        $violations = array_map(
            fn (string $secret): Violation => new Violation('arguments', '/settings'.SchemaValidator::pointer($secret), 'secret', 'This is a secret. Only a person types it, in the admin panel under Integrations.'),
            array_keys(array_intersect_key($adapter->secrets(), (array) $settings)),
        );

        if (($violations = $violations ?: $integrations->violations($adapter, $settings)) !== []) {
            return $this->refuse($violations);
        }

        if (! ($dryRun = $request->get('dry_run', false))) {
            Integration::query()->updateOrCreate(['name' => $request->get('integration')], ['proposal' => $settings, 'proposed_at' => now()]);
        }

        return Response::structured(['ok' => true, 'dry_run' => $dryRun, 'action' => 'propose', 'integration' => $request->get('integration')]);
    }
}
