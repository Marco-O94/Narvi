<?php

namespace Narvi\Articles;

use App\Mcp\Tools\NarviTool;
use App\Models\Page;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\ArrayType;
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

#[Name('save_article_author')]
#[Description('Add somebody who signs articles, or change one. Only the arguments you send change, and a list is replaced as a whole: null, or an empty list, empties a field. Visitors and search engines read this about a real person, so write only what the user told you or what a page of this site already says about them: never make up a person, a role, a qualification, an experience or a profile, and never take one from somebody with the same name. When something is missing, leave it out and ask. When nobody signs, use one author of the kind "organization" with the name of the organization, and no invented person.')]
#[IsReadOnly(false)]
#[IsDestructive]
#[IsIdempotent]
#[IsOpenWorld(false)]
class SaveAuthor extends NarviTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('The author to change. Leave it out to add one.'),
            'revision' => $this->revisionSchema($schema, 'list_article_authors', 'Required with id, refused without it. '),
            'kind' => $schema->string()->enum(Author::KINDS)->description('"person" for a real person, which is what a new author is without it. "organization" when nobody signs.'),
            'name' => $schema->string()->max(255)->description('The full name. Required for a new author.'),
            'role' => $schema->string()->nullable()->max(255)->description('What they do, such as "Head gardener".'),
            'about' => $schema->string()->nullable()->max(2000)->description('A few sentences on what they know and how they know it. Plain text.'),
            'qualifications' => $this->texts($schema, 'Degrees, licences and the like, one each, as the user stated them.'),
            'subjects' => $this->texts($schema, 'What they write about and know, such as "Roses".'),
            'picture' => $schema->string()->nullable()->description('A picture of them: the src of an image from list_media.'),
            'profiles' => $this->texts($schema, 'The addresses of their public profiles on other sites, starting with "https://".'),
            'page' => $schema->string()->nullable()->max(255)->description('The path of the page of this site about them, such as "/team/anna".'),
            'dry_run' => $this->dryRunSchema($schema),
        ];
    }

    protected function changesPublicSite(Request $request): bool
    {
        $this->trim($request, ['page']);
        $page = $request->get('page');

        // On its page the author shows at once. Elsewhere nobody sees a new one until an article has it.
        return (is_string($page) && ! str_contains($page, "\0") && Author::pathsOf(Page::query()->firstWhere('path', $page)) !== [])
            || is_int($id = $request->get('id')) && Author::query()->find($id)?->isPublic() === true;
    }

    public function run(Request $request): ResponseFactory
    {
        $id = $request->get('id');
        $author = is_int($id) ? Author::query()->find($id) : new Author;

        if ($author === null) {
            return $this->refuse([new Violation('arguments', '/id', 'exists', 'No author has this id. Call list_article_authors to see them.', $id)]);
        }

        $rules = Author::rules();
        $this->trim($request, ['name', 'role', 'about', 'page']);

        if ($id !== null) {
            $rules['name'] = ['sometimes', ...$rules['name']];
        }

        $violations = $this->check($request, [
            'id' => ['nullable', 'integer:strict'],
            'revision' => $id === null ? ['prohibited'] : ['required', 'integer:strict'],
            ...$rules,
            'dry_run' => ['boolean:strict'],
        ], Author::messages());

        if ($violations !== []) {
            return $this->refuse($violations);
        }

        $dryRun = $request->get('dry_run', false);
        $author->write(Arr::only($request->all(), array_keys($rules)))->saveAt($request->get('revision'), $dryRun);

        return Response::structured(['ok' => true, 'dry_run' => $dryRun, 'action' => $id === null ? 'create' : 'update', 'revision' => $author->revision, 'author' => $author->shown()]);
    }

    private function texts(JsonSchema $schema, string $description): ArrayType
    {
        return $schema->array()->max(20)->items($schema->string()->max(255))->description($description);
    }
}
