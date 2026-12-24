<?php

namespace App\Mcp\Tools;

use App\Mcp\Administration;
use App\Models\Redirect;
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

#[Name('add_redirects')]
#[Description('Add many redirects at once, such as those of the old site when it moves to Narvi. Each one follows the rules of add_redirect. All of them are added, or none when one is wrong: "violations" then has the reason for each bad one. Up to 500 in a call. Call it with dry_run first.')]
#[IsReadOnly(false)]
#[IsDestructive(false)]
#[IsIdempotent(false)]
#[IsOpenWorld(false)]
class AddRedirects extends NarviTool implements Administration
{
    private const int MAX = 500;

    public function schema(JsonSchema $schema): array
    {
        return [
            'redirects' => $schema->array()->required()->min(1)->max(self::MAX)
                ->description('The redirects, in any order.')
                ->items($schema->object(AddRedirect::fields($schema))->withoutAdditionalProperties()),
            'dry_run' => $this->dryRunSchema($schema),
        ];
    }

    public function run(Request $request): ResponseFactory
    {
        $violations = $this->check($request, [
            'redirects' => ['bail', 'required', 'list', 'max:'.self::MAX],
            // Not "array:path,target,gone": it would name the row and not the field.
            'dry_run' => ['boolean:strict'],
        ]);

        if ($violations !== []) {
            return $this->refuse($violations);
        }

        $rows = $request->get('redirects');

        foreach ($rows as $index => $row) {
            if (! is_array($row)) {
                $violations[] = new Violation('arguments', "/redirects/$index", 'argument', 'A redirect must be an object with a "path", and a "target" or "gone": true.');

                continue;
            }

            foreach (array_diff(array_keys($row), ['path', 'target', 'gone']) as $name) {
                $violations[] = new Violation('arguments', "/redirects/$index".SchemaValidator::pointer($name), 'argument', 'Unknown field. Accepted: path, target, gone.');
            }
        }

        if ($violations !== []) {
            return $this->refuse($violations);
        }

        $dryRun = $request->get('dry_run', false);

        foreach (Redirect::import($rows, $dryRun) as $index => $errors) {
            foreach ($errors as $field => $message) {
                $violations[] = new Violation('arguments', "/redirects/$index/$field", 'argument', $message, $rows[$index][$field] ?? null);
            }
        }

        return $violations === []
            ? Response::structured(['ok' => true, 'dry_run' => $dryRun, 'action' => 'create', 'added' => count($rows)])
            : $this->refuse($violations);
    }
}
