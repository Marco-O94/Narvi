<?php

namespace Narvi\Articles;

use App\Models\Page;
use App\Site;
use App\SiteFrame;
use Narvi\Core\Blocks\BlockRegistry;
use stdClass;

/**
 * What a page says of itself to machines. Only what one of its blocks, or of the template around them, shows to people, from the same row: a page without the
 * byline names no author and no day.
 */
final class StructuredData
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function nodes(Page $page, Site $site): array
    {
        $blocks = $page->exists ? app(SiteFrame::class)->dress($page) : [];
        $own = Blocks::in($blocks);
        $shown = array_column($own, 'type');
        $article = $page->exists ? Article::query()->with(['author.page', 'reviewer.page', 'categories'])->find($page->id) : null;
        $about = in_array('articles/author', $shown, true) ? Author::about($page) : collect();
        $hasByline = self::hasByline($own, 'people');
        $hasAuthor = in_array('articles/author', $shown, true) && $about->isEmpty();
        $url = Site::url($page->path);
        $webPage = ['@id' => "$url#webpage"];
        $nodes = [];

        if ($about->count() === 1) {
            $nodes[] = ['@type' => 'ProfilePage', ...$webPage, 'mainEntity' => ['url' => $url] + self::author($about->sole(), $site->language, true)];
        } else {
            // A page about a team is not the profile of anybody.
            array_push($nodes, ...$about->map(fn (Author $author): array => self::author($author, $site->language, true))->values()->all());
        }

        if ($article === null) {
            return $nodes;
        }

        $nodes[] = Blocks::filled([
            '@type' => 'Article',
            '@id' => "$url#article",
            'mainEntityOfPage' => $webPage,
            'headline' => $page->title,
            'inLanguage' => $site->language,
            'image' => $page->share_image !== null && (in_array('articles/picture', $shown, true) || self::shows($blocks, $page->share_image)) ? Site::url($page->share_image) : null,
            'author' => $article->author !== null && ($hasByline || $hasAuthor) ? self::author($article->author, $site->language, $hasAuthor) : null,
            'datePublished' => $hasByline ? $article->published_on : null,
            'dateModified' => $hasByline ? $article->updated_on : null,
            'articleSection' => self::hasByline($own, 'categories') ? $article->categories->pluck('name')->all() : null,
            'citation' => in_array('articles/sources', $shown, true) ? array_map(fn (array $source): array => ['@type' => 'CreativeWork', 'name' => $source['title'], 'url' => $source['url']], $article->sources) : null,
        ]);

        if ($hasByline && $article->reviewer !== null) {
            // schema.org knows a review of a page, and not of an article.
            $nodes[] = Blocks::filled(['@type' => 'WebPage', ...$webPage, 'reviewedBy' => self::author($article->reviewer, $site->language, false), 'lastReviewed' => $article->reviewed_on]);
        }

        return $nodes;
    }

    /**
     * @return array{properties?: array<string, string>, feeds?: array<string, string>}
     */
    public static function head(Page $page, Site $site): array
    {
        $article = $page->exists ? Article::query()->find($page->id) : null;
        $hasByline = $article !== null && self::hasByline(Blocks::in(app(SiteFrame::class)->dress($page)), 'people');

        return [
            'properties' => $article === null ? [] : Blocks::filled([
                'og:type' => 'article',
                'article:published_time' => $hasByline ? $article->published_on : null,
                'article:modified_time' => $hasByline ? $article->updated_on : null,
            ]),
            'feeds' => PublicController::listed($site->language)->exists() ? [Addresses::current()->feed($site->language) => $site->name] : [],
        ];
    }

    /**
     * Whether an image is in what visitors get, and not only in a block that waits for an approval.
     *
     * @param  list<stdClass>  $blocks
     */
    private static function shows(array $blocks, string $image): bool
    {
        return str_contains((string) json_encode(array_map(app(BlockRegistry::class)->expand(...), $blocks), JSON_UNESCAPED_SLASHES), "\"$image\"");
    }

    /**
     * @param  list<stdClass>  $blocks  from Blocks::in()
     * @param  'people'|'categories'  $part
     */
    private static function hasByline(array $blocks, string $part): bool
    {
        return array_any($blocks, fn (stdClass $block): bool => Blocks::shows($block, $part));
    }

    /**
     * @param  bool  $isWhole  the page shows all that is known, and not only a line
     * @return array<string, mixed>
     */
    private static function author(Author $author, string $language, bool $isWhole): array
    {
        $path = $author->pathIn($language);

        return Blocks::filled([
            '@type' => $author->kind === 'person' ? 'Person' : 'Organization',
            'name' => $author->name,
            // An organization has no job.
            'jobTitle' => $author->kind === 'person' ? $author->role : null,
            'url' => $path === null ? null : Site::url($path),
            ...$isWhole ? [
                'description' => $author->about,
                'image' => $author->picture === null ? null : Site::url($author->picture),
                'hasCredential' => array_map(fn (string $name): array => ['@type' => 'EducationalOccupationalCredential', 'name' => $name], $author->qualifications),
                'knowsAbout' => $author->subjects,
                'sameAs' => $author->profiles,
            ] : [],
        ]);
    }
}
