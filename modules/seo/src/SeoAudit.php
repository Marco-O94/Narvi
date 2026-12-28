<?php

namespace Narvi\Seo;

use App\Listing;
use App\Mcp\Tools\NarviTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('seo_audit')]
#[Description('Check the published pages, the header and the footer for what makes them hard to find or to trust. Each finding has the file ("page /about", "header", "footer", "template " and its name, or "site"), the path of the block in it, the rule, the message, what was found and the page_id. Rules: "description" and "title" (missing or the same on two pages), "heading" (no level 1, or a skipped level), "link" (it leads nowhere), "orphan" (nothing links to the page). With "question": true it may be right as it is, so ask the user or look at the page before you change it: "alt" (an empty alternative text), "telephone" (not the one of the facts of the business), "about" and "contact" (no page says who runs the site, or how to reach them), "review" (the day to check the page again has come: only a person says that it is still right). Other modules can add rules. Correct a page with get_page and save_page, and a template with get_site and save_site. For an orphan propose a link in the text of a page on the same subject. There is no score: write for the reader. Call it before you say that a site is finished. Answers with one page of the list: call again with "next_page" as "page" until it is null.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class SeoAudit extends NarviTool
{
    public function schema(JsonSchema $schema): array
    {
        return $this->pagingSchema($schema);
    }

    public function run(Request $request, Audit $audit): ResponseFactory
    {
        if (($violations = $this->check($request, self::PAGING)) !== []) {
            return $this->refuse($violations);
        }

        // The short words are for the list of the panel.
        $findings = array_map(fn (array $finding): array => Arr::except($finding, ['name', 'text']), $audit->run());
        $page = $request->get('page') ?? 1;
        $perPage = $request->get('per_page') ?? Listing::PER_PAGE;

        return Response::structured([
            'findings' => array_slice($findings, ($page - 1) * $perPage, $perPage),
            'total' => count($findings),
            'page' => $page,
            'next_page' => $page * $perPage < count($findings) ? $page + 1 : null,
        ]);
    }
}
