<?php

namespace App\Mcp\Tools;

use App\Site;
use App\Theme;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get_theme')]
#[Description('Read the theme of the site: the colours, the fonts, the corners, the spacing and the texture that every block follows. "options" lists the values that each choice other than a colour accepts, with what each one means; "font" is for both font_heading and font_body. save_theme needs the revision given here, which is that of the site.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class GetTheme extends NarviTool
{
    public function run(Request $request): ResponseFactory
    {
        if (($violations = $this->check($request, [])) !== []) {
            return $this->refuse($violations);
        }

        $site = Site::current();

        return Response::structured(['theme' => $site->theme, 'options' => Theme::options(), 'revision' => $site->revision]);
    }
}
