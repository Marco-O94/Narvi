<?php

namespace Narvi\Articles;

use App\Mcp\Tools\NarviTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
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

#[Name('save_article_category')]
#[Description('Add a category of articles, or change one. Only the arguments you send change. Use the categories that are there, see list_article_categories, and add one only when several articles will have it.')]
#[IsReadOnly(false)]
#[IsDestructive]
#[IsIdempotent]
#[IsOpenWorld(false)]
class SaveCategory extends NarviTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('The category to change. Leave it out to add one.'),
            'revision' => $this->revisionSchema($schema, 'list_article_categories', 'Required with id, refused without it. '),
            'name' => $schema->string()->max(255)->description('What visitors read, such as "Travel tips". Required for a new category.'),
            'slug' => $schema->string()->max(255)->pattern('^[a-z0-9]+(-[a-z0-9]+)*$')->description('The name in an address, such as "travel-tips". A new category gets it from its name. Changing it breaks the links that hold the old one.'),
            'dry_run' => $this->dryRunSchema($schema),
        ];
    }

    protected function changesPublicSite(Request $request): bool
    {
        // Nobody sees a new one until an article has it.
        return is_int($id = $request->get('id')) && Category::query()->find($id)?->isPublic() === true;
    }

    public function run(Request $request): ResponseFactory
    {
        $id = $request->get('id');
        $category = is_int($id) ? Category::query()->find($id) : new Category;

        if ($category === null) {
            return $this->refuse([new Violation('arguments', '/id', 'exists', 'No category has this id. Call list_article_categories to see them.', $id)]);
        }

        $this->trim($request, ['name', 'slug']);
        $rules = Category::rules($category);

        if ($id === null) {
            $request->merge(Category::withSlug($request->all()));
        } else {
            $rules = array_map(fn (array $rule): array => ['sometimes', ...$rule], $rules);
        }

        $violations = $this->check($request, [
            'id' => ['nullable', 'integer:strict'],
            'revision' => $id === null ? ['prohibited'] : ['required', 'integer:strict'],
            ...$rules,
            'dry_run' => ['boolean:strict'],
        ], Category::messages());

        if ($violations !== []) {
            return $this->refuse($violations);
        }

        $dryRun = $request->get('dry_run', false);
        $category->fill(Arr::only($request->all(), array_keys($rules)))->saveAt($request->get('revision'), $dryRun);

        return Response::structured(['ok' => true, 'dry_run' => $dryRun, 'action' => $id === null ? 'create' : 'update', 'revision' => $category->revision, 'category' => $category->shown()]);
    }
}
