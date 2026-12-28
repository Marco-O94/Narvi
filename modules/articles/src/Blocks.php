<?php

namespace Narvi\Articles;

use App\Models\Media;
use App\Models\Page;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Narvi\Core\Blocks\BlockRegistry;
use stdClass;

/**
 * What the blocks of the module show, asked on each view: the page stores only the question. An empty field gives nothing, and a
 * block with nothing to show answers null.
 */
final class Blocks
{
    /**
     * @return array<string, mixed>|null
     */
    public static function byline(stdClass $props, string $language, ?Page $page): ?array
    {
        $article = self::article($page);

        if ($article === null) {
            return null;
        }

        [$author, $reviewer] = [$article->author, $article->reviewer];
        $addresses = Addresses::current();
        $part = $props->part ?? 'all';
        $data = self::filled([
            'picture' => $part !== 'categories' && ($props->showPicture ?? true) ? $author?->picture : null,
            'facts' => $part === 'categories' ? [] : array_values(array_filter([
                $author === null ? null : self::filled(['kind' => 'author', 'label' => $props->authorLabel ?? 'By', 'text' => $author->name, 'href' => $author->pathIn($language), 'detail' => $author->role]),
                self::day($props->publishedLabel ?? 'Published', $article->published_on, $language, 'published'),
                self::day($props->updatedLabel ?? 'Updated', $article->updated_on, $language, 'updated'),
                $reviewer === null ? null : self::filled([
                    'text' => $reviewer->name, 'href' => $reviewer->pathIn($language), 'detail' => $reviewer->role,
                    ...self::day('', $article->reviewed_on, $language) ?? [],
                    'kind' => 'reviewer', 'label' => $props->reviewedLabel ?? 'Reviewed by',
                ]),
            ])),
            'categories' => $part === 'people' ? [] : $article->categories->map(fn (Category $category): array => ['name' => $category->name, 'href' => $addresses->category($category->slug, $language)])->all(),
        ]);

        return $data === [] ? null : $data + ['facts' => [], 'categories' => []];
    }

    /**
     * @return array<string, mixed>
     */
    public static function list(stdClass $props, string $language, ?Page $page): array
    {
        $articles = self::asked($props, $language, $page);
        $count = $props->count ?? 12;
        $pages = ($props->paging ?? false) ? max(1, (int) ceil($articles->count() / $count)) : 1;
        // Not input(): the builder sends a "page" of its own.
        $number = min($pages, max(1, (int) request()->query('page', '1')));
        $part = fn (int $number, string $label): ?array => $page === null || $number < 1 || $number > $pages ? null : ['label' => $label, 'href' => $page->path.($number === 1 ? '' : "?page=$number")];

        return self::filled([
            'page' => $number,
            'pages' => $pages,
            'previous' => $part($number - 1, $props->previousLabel ?? 'Previous page'),
            'next' => $part($number + 1, $props->nextLabel ?? 'Next page'),
        ]) + ['articles' => $articles->with(['page:id,title,path,description,share_image,published_at', 'author:id,name'])->forPage($number, $count)->get()->map(fn (Article $article): array => self::filled([
            'title' => $article->page->title,
            'href' => $article->page->path,
            'description' => $article->page->description,
            'image' => ($props->showImages ?? true) ? $article->page->share_image : null,
            'author' => $article->author?->name,
            'date' => $article->published_on,
            'day' => self::day('', $article->published_on, $language)['day'] ?? null,
        ]))->all()];
    }

    /**
     * The title of the page, so that a template shows that of each article.
     *
     * @return array{level: int, text: string}
     */
    public static function title(stdClass $props, string $language, ?Page $page): array
    {
        // Only the builder has no page.
        return ['level' => $props->level ?? 1, 'text' => $page->title ?? __('The title of the article')];
    }

    /**
     * The image that the page shows with a link to it, which the lists of articles show too.
     *
     * @return array{src: string, alt: string}|null
     */
    public static function picture(stdClass $props, string $language, ?Page $page): ?array
    {
        $image = Media::findBySrc($page?->share_image);

        return $image === null ? null : ['src' => $image->src(), 'alt' => $image->alt ?? ''];
    }

    /**
     * Who the page is about, or else who wrote the article.
     *
     * @return array<string, mixed>|null
     */
    public static function authors(stdClass $props, string $language, ?Page $page): ?array
    {
        $about = $page?->exists ? Author::about($page) : collect();
        $authors = $about->isEmpty() ? collect([self::article($page)?->author])->filter() : $about;

        return $authors->isEmpty() ? null : ['authors' => array_values($authors->map(fn (Author $author): array => self::filled([
            'level' => $props->level ?? 2,
            'name' => $author->name,
            'href' => $about->isEmpty() ? $author->pathIn($language) : null,
            'role' => $author->role,
            'about' => $author->about,
            'picture' => $author->picture,
            'lists' => array_values(array_filter([
                self::texts($props->qualificationsLabel ?? 'Qualifications', $author->qualifications),
                self::texts($props->subjectsLabel ?? 'Subjects', $author->subjects),
                $author->profiles === [] ? null : ['title' => $props->profilesLabel ?? 'Elsewhere', 'items' => array_map(
                    fn (string $address): array => ['text' => rtrim((string) preg_replace('~^https://(www\.)?~i', '', $address), '/'), 'href' => $address],
                    $author->profiles,
                )],
            ])),
        ]) + ['lists' => []])->all())];
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function sources(stdClass $props, string $language, ?Page $page): ?array
    {
        $sources = self::article($page)->sources ?? [];

        return $sources === [] ? null : ['sources' => array_map(fn (array $source): array => [
            'title' => $source['title'],
            // Without https there is no link, and the address still says where the source is.
            ...str_starts_with($source['url'], 'https://')
                ? self::filled(['url' => $source['url'], 'host' => Str::chopStart((string) parse_url($source['url'], PHP_URL_HOST), 'www.')])
                : ['address' => $source['url']],
        ], $sources)];
    }

    /**
     * Whether a byline shows a part of the article to visitors.
     *
     * @param  'people'|'categories'  $part  the people come with the days
     */
    public static function shows(stdClass $block, string $part): bool
    {
        return $block->type === 'articles/byline' && in_array($block->props->part ?? 'all', ['all', $part], true);
    }

    /**
     * The day as people read it and as machines do, so that the two always agree.
     *
     * @param  string|null  $kind  what the day is, for the block that shows it
     * @return array{kind?: string, label: string, day: string, date: string}|null
     */
    private static function day(string $label, ?string $date, string $language, ?string $kind = null): ?array
    {
        return $date === null ? null : [
            ...$kind === null ? [] : ['kind' => $kind],
            'label' => $label,
            // Empty in a language that Carbon does not have.
            'day' => Date::parse($date)->settings(['locale' => $language])->isoFormat('LL') ?: $date,
            'date' => $date,
        ];
    }

    /**
     * @param  list<string>  $texts
     * @return array{title: string, items: list<array{text: string}>}|null
     */
    private static function texts(string $title, array $texts): ?array
    {
        return $texts === [] ? null : ['title' => $title, 'items' => array_map(fn (string $text): array => ['text' => $text], $texts)];
    }

    /**
     * The articles that a list asks for, in its order, without the one that shows it.
     *
     * @return Builder<Article>
     */
    public static function asked(stdClass $props, string $language, ?Page $page): Builder
    {
        return Article::publicIn($props->language ?? $language)
            ->when($props->category ?? null, fn (Builder $query, string $slug) => $query->whereHas('categories', fn (Builder $category) => $category->where('slug', $slug)))
            ->when($page?->exists, fn (Builder $query) => $query->whereKeyNot($page?->id))
            ->orderByRaw(match ($props->order ?? 'newest') {
                'oldest' => Article::DAY.' asc nulls last, page_id asc',
                'updated' => 'coalesce(updated_on, '.Article::DAY.') desc nulls last, page_id desc',
                default => Article::DAY.' desc nulls last, page_id desc',
            });
    }

    private static function article(?Page $page): ?Article
    {
        return $page?->exists ? Article::query()->with(['author.page', 'reviewer.page', 'categories'])->find($page->id) : null;
    }

    /**
     * @param  list<stdClass>  $blocks  as a page stores them, or as App\SiteFrame::dress() gives them
     * @return list<stdClass> those of the module, at any depth
     */
    public static function in(array $blocks): array
    {
        $registry = app(BlockRegistry::class);
        $found = [];
        $read = function (stdClass $block) use (&$read, &$found): void {
            if (str_starts_with($block->type, 'articles/')) {
                $found[] = $block;
            }

            array_walk($block->children, $read);
        };

        foreach ($blocks as $block) {
            $read($registry->expand($block));
        }

        return $found;
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public static function filled(array $values): array
    {
        return array_filter($values, fn (mixed $value): bool => ! in_array($value, [null, '', []], true));
    }
}
