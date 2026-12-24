<?php

namespace App\Mcp\Tools;

use App\Mcp\Administration;
use App\Models\Redirect;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('add_redirect')]
#[Description('Send the visitors of a path to a page of the site, with a permanent redirect (301). It leads to the page and not to its address, so it follows the page when that moves. With "gone" it leads nowhere: visitors and search engines are told that the page was removed on purpose (410). "path" must be free: no page, no route of the application and no other redirect uses it. For many at once use add_redirects. When the path of a page changes, use keep_redirect of save_page instead.')]
#[IsReadOnly(false)]
#[IsDestructive(false)]
#[IsIdempotent(false)]
#[IsOpenWorld(false)]
class AddRedirect extends NarviTool implements Administration
{
    public function schema(JsonSchema $schema): array
    {
        return [...self::fields($schema), 'dry_run' => $this->dryRunSchema($schema)];
    }

    /**
     * @return array<string, Type>
     */
    public static function fields(JsonSchema $schema): array
    {
        return [
            'path' => $schema->string()->required()
                ->description('The path to send visitors from, as the old site had it, such as "/old-offer", "/chi_siamo.html" or "/Servizi/caff%C3%A8". Capital letters count. Of the addresses with a query only "/?p=12", "/?page_id=12" and "/?cat=12" are accepted.'),
            'target' => $schema->string()->max(255)
                ->description('The path of an existing page, from list_pages. Never an address of another site. Required unless "gone" is true.'),
            'gone' => $schema->boolean()->default(false)
                ->description('true, in place of a target, for a page that was removed on purpose and that nothing replaces.'),
        ];
    }

    public function run(Request $request): ResponseFactory
    {
        $violations = $this->check($request, [...Redirect::rules(), 'dry_run' => ['boolean:strict']], Redirect::messages());

        if ($violations !== []) {
            return $this->refuse($violations);
        }

        $path = Redirect::form($request->get('path'));
        $target = $request->get('target');
        $dryRun = $request->get('dry_run', false);

        if (! $dryRun) {
            Redirect::add($request->get('path'), $target);
        }

        return Response::structured(['ok' => true, 'dry_run' => $dryRun, 'action' => 'create', 'path' => $path, 'target' => $target]);
    }
}
