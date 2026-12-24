<?php

namespace Narvi\Seo;

use App\Mcp\Tools\NarviTool;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('seo_get_business')]
#[Description('Read the facts of the business that runs the site: name, legal name, tax number, address, coordinates, telephone, email, opening hours with their exceptions, public profiles, and the pages of the site that say who it is, how to reach it and how it works. Read them before you write an address, a telephone number or an opening time in a page. What is null or an empty list is not known: ask the user, never guess it.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class GetBusiness extends NarviTool
{
    public function run(Request $request): ResponseFactory
    {
        if (($violations = $this->check($request, [])) !== []) {
            return $this->refuse($violations);
        }

        $business = Business::current();

        return Response::structured(['revision' => $business->revision, 'facts' => $business->toArray()]);
    }
}
