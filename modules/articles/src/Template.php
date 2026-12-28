<?php

namespace Narvi\Articles;

use App\Models\Page;
use App\Site;
use App\SiteFrame;
use Narvi\Core\Pages\Sections;
use stdClass;

/**
 * The template of the site for articles: what goes around the content of each one whose "template" is "default". The settings of the site keep the one
 * that somebody saved.
 */
final class Template
{
    /** As the settings call it. */
    public const string NAME = 'articles/article';

    /**
     * That of a site that saved none.
     *
     * @return list<stdClass>
     */
    public static function blocks(string $language): array
    {
        $word = fn (string $name): string => PublicController::word($name, $language);

        return [
            // One section, because the first image of the first one is loaded at once.
            self::block('top', 'core/section', ['width' => 'narrow'], [
                self::block('categories', 'articles/byline', ['part' => 'categories']),
                self::block('title', 'articles/title'),
                self::block('people', 'articles/byline', ['part' => 'people', 'authorLabel' => $word('by'), 'publishedLabel' => $word('published'), 'updatedLabel' => $word('updated'), 'reviewedLabel' => $word('reviewed_by')]),
                self::block('picture', 'articles/picture'),
            ]),
            self::block('content', Sections::CONTENT),
            self::block('end', 'core/section', ['width' => 'narrow'], [
                self::block('sources', 'articles/sources', ['title' => $word('sources')]),
                self::block('author', 'articles/author', ['qualificationsLabel' => $word('qualifications'), 'subjectsLabel' => $word('subjects'), 'profilesLabel' => $word('elsewhere')]),
            ]),
        ];
    }

    /**
     * What would be around a page as an article with this choice, before it is stored.
     *
     * @param  'default'|'custom'  $choice
     * @return array{before: list<stdClass>, after: list<stdClass>}
     */
    public static function around(Page $page, string $choice): array
    {
        return $choice === 'default' && $page->layout !== 'blank'
            ? app(SiteFrame::class)->template(self::NAME, Site::current()->in($page->language))
            : ['before' => [], 'after' => []];
    }

    /**
     * @param  array<string, mixed>  $props
     * @param  list<stdClass>  $children
     */
    private static function block(string $id, string $type, array $props = [], array $children = []): stdClass
    {
        return (object) ['id' => $id, 'type' => $type, 'version' => 1, 'props' => (object) $props, 'children' => $children];
    }
}
