<?php

namespace App\Mcp\Tools;

use App\Site;
use App\SiteFrame;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Narvi\Core\Modules\Modules;

#[Name('get_site')]
#[Description('Read the name, the language, the header and the footer of the site, and what else every page shares: the description, the default share image, whether search engines are discouraged, the icon, the codes that prove who owns the site, which AI crawlers are let in, whether only a person may change what visitors see ("person_publishes"), whether you may send blocks of kind "markup" ("agents_send_markup") and blocks with code ("agents_send_code"), whether visitors get the blocks with code that an administrator approved ("runs_code_blocks"), and the theme. Only a person changes those four, in the admin panel. "languages" are the other languages that pages can have, each with its own header and footer when it has them: the pages in one without show those of the site. "templates" are what goes around the content of some pages, such as every article: by name, each with its "title", its "blocks", in which core/page-content is the place of the content, and "saved", which is false while the site has the one that comes with the module. "texts" are the translations of the texts of the header, the footer and the saved templates, by language and by text, and "untranslated" lists the texts that a language shows as the site has them, because nobody translated them. The header and the footer are lists of blocks shown above and below the blocks of each page. Read it before you build a page, so that you do not repeat the header or the footer in it. save_site needs the revision given here. get_theme says what the theme can be.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class GetSite extends NarviTool
{
    public function run(Request $request, SiteFrame $frame, Modules $modules): ResponseFactory
    {
        if (($violations = $this->check($request, [])) !== []) {
            return $this->refuse($violations);
        }

        $site = Site::current();
        $untranslated = [];

        foreach (array_slice($site->allLanguages(), 1) as $language) {
            $untranslated[$language] = array_column(array_filter($frame->texts($site->in($language)), fn (array $text): bool => $text['translation'] === null), 'text');
        }

        $templates = array_map(fn (string $name, array $template): array => [
            'title' => $template['title'],
            'saved' => isset($site->templates->{$name}),
            'blocks' => $frame->templateBlocks($name, $site),
        ], array_keys($modules->templates()), $modules->templates());

        return Response::structured([...array_diff_key(get_object_vars($site), ['modules' => null, 'dashboard' => null]), 'templates' => (object) array_combine(array_keys($modules->templates()), $templates), 'untranslated' => (object) $untranslated]);
    }
}
