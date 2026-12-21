<?php

namespace App\Mcp\Tools;

use App\Models\Page;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\ArrayType;
use Illuminate\JsonSchema\Types\BooleanType;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;
use Narvi\Core\Blocks\SchemaValidator;
use Narvi\Core\Blocks\Violation;
use Throwable;

abstract class NarviTool extends Tool
{
    /** PostgreSQL refuses a NUL character in any text, also in a comparison. */
    protected const string NO_NUL = 'not_regex:/\x00/';

    public function toArray(): array
    {
        $tool = parent::toArray();
        $tool['inputSchema']['additionalProperties'] = false;

        return $tool;
    }

    /**
     * Call run(), which each tool defines with the services it needs, and let no exception out: the package
     * would answer with its message, which may hold SQL and the address of the database.
     */
    public function handle(): ResponseFactory
    {
        try {
            return app()->call([$this, 'run']); // @phpstan-ignore argument.type
        } catch (Throwable $exception) {
            report($exception);

            return $this->refuse([
                new Violation('server', '', 'internal', 'The server could not complete the call, and the log of the application says why. The usual causes are a database that is stopped or not migrated, and a storage directory that cannot be written.'),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $rules  one entry per argument the tool accepts
     * @return list<Violation> with "arguments" as the file
     */
    protected function check(Request $request, array $rules): array
    {
        $violations = [];

        // A misspelt "dry_run" must not become a real write.
        foreach (array_keys(array_diff_key($request->all(), $rules)) as $name) {
            $violations[] = new Violation('arguments', SchemaValidator::pointer($name), 'argument', $rules === []
                ? 'Unknown argument. This tool takes none.'
                : 'Unknown argument. Accepted: '.implode(', ', array_keys($rules)).'.');
        }

        $errors = Validator::make($request->all(), $rules)->errors();

        // Laravel skips most rules on a blank string, so "" would pass as a boolean or as an id.
        foreach (array_intersect_key($request->all(), $rules) as $name => $value) {
            if (is_string($value) && trim($value) === '' && ! $errors->has($name)) {
                $errors->add($name, "The $name must not be blank.");
            }
        }

        foreach ($errors->messages() as $name => $messages) {
            foreach ($messages as $message) {
                $violations[] = new Violation('arguments', SchemaValidator::pointer($name), 'argument', $message);
            }
        }

        return $violations;
    }

    /**
     * Trim text as the middleware does for the admin panel. NUL stays, to be refused: trim() would drop it.
     *
     * @param  list<string>  $names
     */
    protected function trim(Request $request, array $names): void
    {
        foreach ($names as $name) {
            if (is_string($value = $request->get($name)) && ! str_contains($value, "\0")) {
                $value = Str::trim($value);
                $request->merge([$name => $name === 'description' && $value === '' ? null : $value]);
            }
        }
    }

    /**
     * @param  non-empty-list<Violation>  $violations
     */
    protected function refuse(array $violations): ResponseFactory
    {
        $result = ['ok' => false, 'violations' => $violations];

        return Response::make(Response::error((string) json_encode($result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)))
            ->withStructuredContent($result);
    }

    protected function refuseMissingPage(string $argument, int|string $value): ResponseFactory
    {
        return $this->refuse([
            new Violation('arguments', "/$argument", 'exists', "No page has this $argument. Call list_pages to see the pages.", $value),
        ]);
    }

    /**
     * @return array{id: int|null, path: string, title: string, status: 'draft'|'published', updated_at: string|null}
     */
    protected function summary(Page $page): array
    {
        return [
            // Null in the dry run of a new page.
            'id' => $page->getKey(),
            'path' => $page->path,
            'title' => $page->title,
            'status' => $page->published_at === null ? 'draft' : 'published',
            'updated_at' => $page->updated_at?->toIso8601String(),
        ];
    }

    protected function blocksSchema(JsonSchema $schema): ArrayType
    {
        return $schema->array()
            ->description('The blocks of the page, from top to bottom. An empty list is an empty page.')
            ->max(200)
            ->items($schema->object([
                'id' => $schema->string()->required()->pattern('^[A-Za-z0-9_-]{1,64}$')
                    ->description('Unique in the whole list, at any depth. Keep it when you edit or move the block.'),
                'type' => $schema->string()->required()
                    ->description('A type from list_blocks, such as "core/section".'),
                'version' => $schema->integer()->required()
                    ->description('The version list_blocks gives for that type.'),
                'props' => $schema->object()->required()
                    ->description('The props, valid against the schema get_block gives. Use {} for none.'),
                'children' => $schema->array()->required()->max(200)->items($schema->object())
                    ->description('Blocks inside this one, with these same five fields, of the types its "children" accepts. Use [] for none.'),
            ])->withoutAdditionalProperties());
    }

    protected function dryRunSchema(JsonSchema $schema): BooleanType
    {
        return $schema->boolean()->default(false)
            ->description('true checks the call and returns the result it would have, and writes nothing.');
    }
}
