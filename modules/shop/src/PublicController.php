<?php

namespace Narvi\Shop;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Site\PageController;
use App\Models\Page;
use App\PublicPage;
use App\Site;
use Generator;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use stdClass;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * The public addresses of the module: a page for each product and for each category, in each language of the site.
 */
class PublicController extends Controller
{
    /** The characters of a description that a search engine shows. */
    private const int DESCRIPTION = 160;

    /** The products on each part of the page of a category. */
    private const int LISTED = 24;

    public function product(Request $request, PublicPage $public): Response
    {
        $language = (string) self::languageOf($request->route('language'));
        ['slug' => $slug, 'isMarkdown' => $isMarkdown] = self::asked($request);
        $product = $language === '' ? null : Product::at($language, $slug);
        $texts = $product?->textsIn($language);

        if ($product === null || $texts === null || ($isMarkdown && ! Site::current()->offersMarkdown())) {
            // A page of the site may be there, or a redirect.
            return app(PageController::class)($request);
        }

        $path = (string) $product->pathIn($language);

        if (! str_ends_with($path, "/$slug")) {
            $query = $request->server->getString('QUERY_STRING');

            // The browser asks each time, because the product may take its old address again.
            return (new RedirectResponse($path.($isMarkdown ? '.md' : '').($query === '' ? '' : "?$query"), 301))->setCache(['private' => true, 'no_cache' => true]);
        }

        $product->load(['variants', 'category']);
        $variant = Blocks::chosen($product);
        $page = new Page([
            'path' => $path,
            'title' => $texts['title'],
            'description' => Str::limit(Str::squish((string) $texts['description']), self::DESCRIPTION),
            'share_image' => $variant->picture ?? $product->pictures[0]['src'] ?? null,
            'language' => $language,
            'blocks' => [self::block('core/section', ['width' => 'wide', 'padding' => 'sm'], [
                self::block('shop/product', ['product' => $product->code, 'layout' => 'whole', 'level' => 1]),
                self::block('core/spacer', ['size' => 'xs']),
            ])],
        ]);

        return $isMarkdown ? $public->markdown($page) : $public->show($request, $page, structuredData: [StructuredData::of($product, $variant, $language)]);
    }

    public function category(Request $request, PublicPage $public): Response
    {
        $language = (string) self::languageOf($request->route('language'));
        ['slug' => $slug, 'isMarkdown' => $isMarkdown] = self::asked($request);
        $category = $language === '' ? null : Category::query()->firstWhere('slug', $slug);
        $question = ['category' => $slug, 'count' => self::LISTED, 'paging' => true, 'level' => 2];

        if ($category === null || Blocks::asked((object) $question, $language)->doesntExist() || ($isMarkdown && ! Site::current()->offersMarkdown())) {
            return app(PageController::class)($request);
        }

        $page = new Page([
            'path' => $category->pathIn($language),
            'title' => $category->nameIn($language),
            'language' => $language,
            'blocks' => [self::block('core/section', ['width' => 'wide', 'padding' => 'sm'], [
                self::block('core/heading', ['text' => $category->nameIn($language), 'level' => 1]),
                self::block('shop/list', $question),
                self::block('core/spacer', ['size' => 'xs']),
            ])],
        ]);

        return $isMarkdown ? $public->markdown($page) : $public->show($request, $page, structuredData: [['@type' => 'CollectionPage', '@id' => Site::url($page->path).'#webpage']]);
    }

    /**
     * The pages of the products and of the categories, for the sitemap and for /llms.txt.
     *
     * @return Generator<array{path: string, changed_at: \DateTimeInterface, title: string}>
     */
    public static function addresses(): Generator
    {
        $site = Site::current();

        foreach ($site->allLanguages() as $language) {
            $changed = [];

            foreach (Product::publicIn($language)->with('translations')->latest('updated_at')->latest('id')->lazy() as $product) {
                $product->main = $site->language;
                $at = $product->updated_at ?? now();
                // The first is the one that changed last.
                $changed[$product->category_id ?? 0] ??= $at;

                yield ['path' => (string) $product->pathIn($language), 'changed_at' => $at, 'title' => (string) $product->textsIn($language)['title']];
            }

            foreach (Category::query()->whereKey(array_keys($changed))->orderBy('slug')->get() as $category) {
                yield ['path' => $category->pathIn($language), 'changed_at' => $changed[$category->id], 'title' => $category->nameIn($language)];
            }
        }
    }

    /**
     * Whether visitors find something of the shop at a path. The check of the module "seo" finds the links to the others by it.
     */
    public static function answers(string $path): bool
    {
        if (preg_match('~^(?:/([a-z]{2,3}(?:-[a-z0-9]+)*))?/products/(category/)?([a-z0-9-]+)(?:\.md)?$~D', $path, $match) !== 1) {
            return false;
        }

        $language = self::languageOf($match[1] === '' ? null : $match[1]);

        return $language !== null && ($match[2] === '' ? Product::at($language, $match[3]) !== null : Blocks::asked((object) ['category' => $match[3]], $language)->exists());
    }

    /**
     * Where visitors find a page of the shop in another language. Null for one that belongs to a single visitor, such as that of an order, and for
     * what is not there in that language.
     */
    public static function pathIn(Page $page, string $language): ?string
    {
        if (preg_match('~^(?:/([a-z]{2,3}(?:-[a-z0-9]+)*))?/(products/category|products|shop)/([a-z0-9-]+)$~D', $page->path, $match, PREG_UNMATCHED_AS_NULL) !== 1 || self::languageOf($match[1]) === null) {
            return null;
        }

        [, , $part, $slug] = $match;
        $category = ($language === Site::current()->language ? '' : '/'.strtolower($language))."/products/category/$slug";

        return match ($part) {
            'products' => Product::at($page->language ?? Site::current()->language, $slug)?->pathIn($language),
            'products/category' => self::answers($category) ? $category : null,
            'shop' => Shop::path($language, $slug),
        };
    }

    /**
     * @return array{slug: string, isMarkdown: bool}
     */
    private static function asked(Request $request): array
    {
        $slug = (string) $request->route('slug');

        return ['slug' => Str::chopEnd($slug, '.md'), 'isMarkdown' => str_ends_with($slug, '.md')];
    }

    /**
     * @param  string|null  $named  as an address has it, null for the language of the site
     * @return string|null null when the site does not have it
     */
    public static function languageOf(?string $named): ?string
    {
        $site = Site::current();

        return $named === null
            ? $site->language
            : array_find(array_slice($site->allLanguages(), 1), fn (string $language): bool => strtolower($language) === $named);
    }

    /**
     * @param  array<string, mixed>  $props
     * @param  list<stdClass>  $children
     */
    private static function block(string $type, array $props, array $children = []): stdClass
    {
        return (object) ['id' => str_replace('/', '-', $type), 'type' => $type, 'version' => 1, 'props' => (object) $props, 'children' => $children];
    }
}
