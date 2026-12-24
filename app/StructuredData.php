<?php

namespace App;

use App\Models\Media;
use App\Models\Page;
use Narvi\Core\Modules\Modules;
use Throwable;

/**
 * What a public page says to machines in the vocabulary of schema.org, made from data that is already checked. Nobody writes it
 * by hand, so it cannot say what the page does not.
 */
final readonly class StructuredData
{
    /** No text of the site can close the <script> it is printed in. */
    private const int JSON = JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;

    public function __construct(private Modules $modules) {}

    /**
     * The JSON-LD of a page that search engines may list, ready for a <script>.
     *
     * @param  Site  $site  in the language of the page
     * @param  string  $url  the canonical address, which for a later part of a list is not that of the path alone
     * @param  string|null  $description  that of the page, or of the site
     * @param  Media|null  $image  the one of a shared link
     * @param  list<array<string, mixed>>  $more  nodes about this page, from the route of a module
     */
    public function json(Page $page, Site $site, string $url, ?string $description, ?Media $image, array $more = []): string
    {
        $breadcrumb = $this->breadcrumb($page, $url);

        $data = [
            ...$page->path === '/' ? [[
                '@type' => 'WebSite',
                '@id' => Site::url('/').'#website',
                'name' => $site->name,
                'url' => $url,
                'inLanguage' => $site->language,
            ]] : [],
            array_filter([
                '@type' => 'WebPage',
                '@id' => "$url#webpage",
                'name' => $page->seo_title ?? $page->title,
                'description' => $description,
                'url' => $url,
                'inLanguage' => $site->language,
                'image' => $image?->shareUrl(),
                'breadcrumb' => $breadcrumb === null ? null : ['@id' => $breadcrumb['@id']],
            ]),
            ...$breadcrumb === null ? [] : [$breadcrumb],
        ];
        $nodes = array_map(fn (array $node): string => json_encode($node, self::JSON), $data);

        foreach ([...$this->modules->structuredData, ' ' => fn (): array => $more] as $module => $add) {
            try {
                // Encoded here, so that what cannot be is left out too, and the rest stays.
                array_push($nodes, ...array_map(fn (array $node): string => json_encode($node, self::JSON), $add($page, $site)));
            } catch (Throwable $exception) {
                Theme::hourly("structured-data-$module", fn () => report($exception));
            }
        }

        // A module names the page by its path.
        $nodes = str_replace(json_encode(Site::url($page->path).'#webpage', self::JSON), json_encode("$url#webpage", self::JSON), $nodes);

        return '{"@context":"https://schema.org","@graph":['.implode(',', $nodes).']}';
    }

    /**
     * The way from the home page through the parents of the path. One that is not public, that search engines should not list, or that is in
     * another language, is left out.
     *
     * @return array<string, mixed>|null null when there is no such parent
     */
    private function breadcrumb(Page $page, string $url): ?array
    {
        if ($page->path === '/') {
            return null;
        }

        $parents = ['/'];

        for ($parent = dirname($page->path); $parent !== '/'; $parent = dirname($parent)) {
            $parents[] = $parent;
        }

        $steps = Page::query()
            ->whereIn('path', $parents)
            ->whereNotNull('published_at')
            ->where('noindex', false)
            ->where('language', $page->language)
            ->orderByRaw('length(path)')
            ->get(['path', 'title'])
            ->push($page);

        return $steps->count() === 1 ? null : [
            '@type' => 'BreadcrumbList',
            '@id' => "$url#breadcrumb",
            'itemListElement' => $steps->values()->map(fn (Page $step, int $index): array => [
                '@type' => 'ListItem',
                'position' => $index + 1,
                'name' => $step->title,
                'item' => $step === $page ? $url : Site::url($step->path),
            ])->all(),
        ];
    }
}
