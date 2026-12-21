<?php

namespace App\Mcp\Tools;

use App\Models\Page;
use App\Rules\PagePath;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Narvi\Core\Blocks\Violation;
use Narvi\Core\Pages\PageValidator;

#[Name('save_page')]
#[Description('Create a page, or update the one with the given id. A new page is a draft: call publish_page to make it public. An update replaces the path, the title and the whole list of blocks, with no way back, and a published page stays published, so the change is public at once. When anything is not valid nothing is saved and the violations found are returned: fixing one can reveal another.')]
#[IsReadOnly(false)]
#[IsDestructive]
#[IsIdempotent]
#[IsOpenWorld(false)]
class SavePage extends NarviTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('The page to update. Leave it out to create a page.'),
            'path' => $schema->string()->required()->max(255)
                ->description('Where the page is: "/" for the home page, or segments of lowercase letters, digits and hyphens, such as "/about/team". It must be free: no other page and no route of the application may use it.'),
            'title' => $schema->string()->required()->max(255)
                ->description('Shown in the browser tab and in search results. The page does not print it: add a heading block for that.'),
            'description' => $schema->string()->nullable()
                ->description('The meta description for search engines: one or two sentences on what the visitor finds. In an update, leave it out to keep the current one, or send null to remove it.'),
            'blocks' => $this->blocksSchema($schema)->required(),
            'dry_run' => $this->dryRunSchema($schema),
        ];
    }

    public function run(Request $request, PageValidator $validator): ResponseFactory
    {
        $id = $request->get('id');
        $page = is_int($id) ? Page::firstWhere('id', $id) : new Page;

        if ($page === null) {
            return $this->refuseMissingPage('id', $id);
        }

        // As the middleware does for the admin panel. NUL stays, to be refused below: trim() would drop it.
        foreach (['title', 'description'] as $name) {
            if (is_string($value = $request->get($name)) && ! str_contains($value, "\0")) {
                $value = Str::trim($value);
                $request->merge([$name => $name === 'description' && $value === '' ? null : $value]);
            }
        }

        $violations = $this->check($request, [
            'id' => ['nullable', 'integer:strict'],
            'path' => ['bail', 'required', new PagePath, Rule::unique('pages')->ignore($page)],
            'title' => ['required', 'string', 'max:255', self::NO_NUL],
            'description' => ['nullable', 'string', self::NO_NUL],
            'blocks' => ['present'],
            'dry_run' => ['boolean:strict'],
        ]);

        if (array_key_exists('blocks', $request->all())) {
            array_push($violations, ...$validator->check($request->get('blocks')));
        }

        if ($violations !== []) {
            return $this->refuse($violations);
        }

        $dryRun = $request->get('dry_run', false);
        $action = $page->exists ? 'update' : 'create';
        $page->fill($request->all(['path', 'title', 'description', 'blocks']));

        if (! $dryRun) {
            try {
                $page->save();
            } catch (UniqueConstraintViolationException) {
                // Another page took the path after the check above.
                return $this->refuse([new Violation('arguments', '/path', 'argument', __('validation.unique', ['attribute' => 'path']))]);
            }
        }

        return Response::structured(['ok' => true, 'dry_run' => $dryRun, 'action' => $action, 'page' => $this->summary($page)]);
    }
}
