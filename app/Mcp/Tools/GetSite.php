<?php

namespace App\Mcp\Tools;

use App\Site;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get_site')]
#[Description('Read what every page of the site shares: name, description, language, the default share image, whether search engines are discouraged, the theme, and the header and footer, which are lists of blocks shown above and below the blocks of each page. Read it before you build a page, so that you do not repeat the header or the footer in it. save_site needs the revision given here. get_theme says what the theme can be.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class GetSite extends NarviTool
{
    public function run(Request $request): ResponseFactory
    {
        if (($violations = $this->check($request, [])) !== []) {
            return $this->refuse($violations);
        }

        return Response::structured(get_object_vars(Site::current()));
    }
}
