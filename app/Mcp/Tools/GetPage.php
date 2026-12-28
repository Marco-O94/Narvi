<?php

namespace App\Mcp\Tools;

use App\Models\Page;
use App\Site;
use App\SiteFrame;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get_page')]
#[Description('Read one page, by id or by path: give exactly one. The answer has its language, layout, appearance, seo_title, description, share image, noindex and blocks, "versions": the same page in the other languages of the site, and "proposal": the version that waits for a person to accept it, or null. When "outdated" is true in it, the page has changed since, and it cannot be accepted any more. "template" names the one of "templates" of get_site that goes around the blocks, or is null: what it shows, such as the title, is not in "blocks" and must not be written there again. Read a page before you change it, because save_page replaces its whole list of blocks and needs the revision given here.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class GetPage extends NarviTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('The id from list_pages.'),
            'path' => $schema->string()->description('The path, such as "/about". "/" is the home page.'),
        ];
    }

    public function run(Request $request, SiteFrame $frame): ResponseFactory
    {
        $violations = $this->check($request, [
            'id' => ['required_without:path', 'prohibits:path', 'nullable', 'integer:strict'],
            'path' => ['nullable', 'string', self::NO_NUL],
        ]);

        if ($violations !== []) {
            return $this->refuse($violations);
        }

        $argument = $request->get('id') === null ? 'path' : 'id';
        $page = Page::query()->firstWhere($argument, $request->get($argument));

        if ($page === null) {
            return $this->refuseMissingPage($argument, $request->get($argument));
        }

        $site = Site::current();

        return Response::structured([
            ...$this->summary($page, $site),
            'versions' => $page->versions($site),
            'seo_title' => $page->seo_title,
            'description' => $page->description,
            'share_image' => $page->share_image,
            'noindex' => $page->noindex,
            'theme' => $page->theme,
            'template' => $frame->templateOf($page),
            'blocks' => $page->blocks,
            'proposal' => $page->proposal === null ? null : [
                'outdated' => $page->proposal->revision !== $page->revision,
                'proposed_at' => $page->proposal->created_at->toIso8601String(),
                ...(array) $page->proposal->content,
            ],
        ]);
    }
}
