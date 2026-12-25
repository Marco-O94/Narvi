<?php

namespace Narvi\Shop;

use App\Models\Media;
use App\Models\Page;
use App\Site;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use Narvi\Payments\Money;
use Narvi\Shop\Checkout\Cart;
use stdClass;

/**
 * What the blocks of the module show, asked on each view: the page stores only the question. The words come with the answer, so that the
 * Markdown of the page has them too. An empty field gives nothing.
 */
final class Blocks
{
    /** The categories above a list. */
    private const int CATEGORIES = 24;

    /** The colours that a card shows. */
    private const int COLORS = 5;

    /**
     * @return array<string, mixed>|null null while the product is not public in this language
     */
    public static function product(stdClass $props, string $language, ?Page $page): ?array
    {
        $product = Product::publicIn($language)->with(['variants', 'translations', 'category'])->firstWhere('code', $props->product);
        $texts = $product?->textsIn($language);
        $level = $props->level ?? 2;

        return match (true) {
            $product === null || $texts === null => null,
            ($props->layout ?? 'card') === 'card' => ['level' => $level, ...self::card($product, $language, self::stored([$product]), Shop::settings()['price_days']), ...self::filled(['description' => Str::limit((string) $texts['description'], 200)])],
            default => ['level' => $level, ...self::whole($product, $texts, self::chosen($product), $language, $page)],
        };
    }

    /**
     * @return array<string, mixed>
     */
    public static function list(stdClass $props, string $language, ?Page $page): array
    {
        $products = self::asked($props, $language);
        $count = $props->count ?? 12;
        $pages = ($props->paging ?? false) ? max(1, (int) ceil($products->count() / $count)) : 1;
        // Not input(): the builder sends a "page" of its own.
        $number = min($pages, max(1, (int) request()->query('page', '1')));
        $shown = $products->with(['variants', 'translations'])->forPage($number, $count)->get();
        $main = Site::current()->language;
        $shown->each(fn (Product $product): string => $product->main = $main);
        // Only of those with a reduction, as offer() does: all have a history.
        Collection::make($shown->flatMap(fn (Product $product) => $product->variants)->filter(fn (Variant $variant): bool => $variant->isReduced()))->load('prices');
        $stored = self::stored($shown);
        $days = Shop::settings()['price_days'];
        $part = fn (int $number, string $label): ?array => $page === null || $number < 1 || $number > $pages ? null : ['label' => self::word($label, $language), 'href' => $page->path.($number === 1 ? '' : "?page=$number")];

        return [
            ...self::filled(['categories' => ($props->paging ?? false) ? self::categories($props->category ?? null, $language) : null, 'previous' => $part($number - 1, 'previous'), 'next' => $part($number + 1, 'next')]),
            'page' => $number,
            'pages' => $pages,
            'pagesLabel' => self::word('pages', $language),
            'empty' => self::word('empty', $language),
            'products' => $shown->map(fn (Product $product): array => self::card($product, $language, $stored, $days))->all(),
        ];
    }

    /**
     * The links to the categories that have a page in this language. Null when there is nothing to choose.
     *
     * @return array{label: string, links: list<array{name: string, href: string, isCurrent: bool}>}|null
     */
    private static function categories(?string $current, string $language): ?array
    {
        $categories = Category::query()->whereIn('id', Product::publicIn($language)->select('category_id'))->orderBy('id')->limit(self::CATEGORIES)->get();

        return $categories->count() < 2 ? null : [
            'label' => self::word('categories', $language),
            'links' => array_values($categories->map(fn (Category $category): array => ['name' => $category->nameIn($language), 'href' => $category->pathIn($language), 'isCurrent' => $category->slug === $current])->all()),
        ];
    }

    /**
     * The products that a list asks for, in its order.
     *
     * @return Builder<Product>
     */
    public static function asked(stdClass $props, string $language): Builder
    {
        $amount = 'min(case when sale_price is not null and sale_from <= ? and (sale_until is null or sale_until > ?) then sale_price else price end)';
        $price = "(select $amount from shop_variants where product_id = shop_products.id and deleted_at is null)";
        $query = Product::publicIn($language)->when($props->category ?? null, fn (Builder $query, string $slug) => $query->whereRelation('category', 'slug', $slug));

        match ($props->order ?? 'newest') {
            'name' => $query->orderByRaw('coalesce((select title from shop_translations where product_id = shop_products.id and language = ?), title)', [$language]),
            'cheapest' => $query->orderByRaw($price, [now(), now()]),
            'dearest' => $query->orderByRaw("$price desc", [now(), now()]),
            default => $query->orderByDesc('published_at'),
        };

        return $query->orderByDesc('id');
    }

    /**
     * The variant that the address names, or else the first one that is there to have.
     */
    public static function chosen(Product $product): Variant
    {
        $variants = $product->sold();

        return $variants->first(fn (Variant $variant): bool => $variant->sku === request()->query('sku'))
            ?? $variants->first(fn (Variant $variant): bool => $variant->availability() !== 'out_of_stock')
            ?? $variants->firstOrFail();
    }

    /**
     * The images of a variant and of its product that are still in the library, that of the variant first.
     *
     * @return list<array{src: string, alt: string}>
     */
    public static function pictures(Variant $variant, string $language): array
    {
        $product = $variant->product;
        $title = (string) $product->textsIn($language)['title'];
        $pictures = array_map(fn (array $picture): array => ['src' => $picture['src'], 'alt' => $picture['alt'] ?? $title], $product->pictures);

        if ($variant->picture !== null) {
            $own = array_find($pictures, fn (array $picture): bool => $picture['src'] === $variant->picture) ?? ['src' => $variant->picture, 'alt' => (string) $variant->titleIn($language)];
            $pictures = [$own, ...array_filter($pictures, fn (array $picture): bool => $picture !== $own)];
        }

        $stored = Media::query()->whereIn('path', array_map(fn (array $picture): string => Str::chopStart($picture['src'], '/storage/'), $pictures))->get()->map(fn (Media $media): string => $media->src())->all();

        return array_values(array_filter($pictures, fn (array $picture): bool => in_array($picture['src'], $stored, true)));
    }

    /**
     * A word of lang/<language>/site.php, in English when there are none in this language.
     *
     * @param  array<string, string|int>  $values
     */
    public static function word(string $name, string $language, array $values = []): string
    {
        $short = strtolower(explode('-', $language)[0]);

        return (string) Lang::get("shop::site.$name", $values, Lang::hasForLocale("shop::site.$name", $short) ? $short : 'en');
    }

    /**
     * All the words of a part of lang/<language>/site.php, for a page that sends them to the browser.
     *
     * @return array<string, mixed>
     */
    public static function words(string $part, string $language): array
    {
        $short = strtolower(explode('-', $language)[0]);

        return (array) Lang::get("shop::site.$part", [], Lang::hasForLocale("shop::site.$part", $short) ? $short : 'en');
    }

    /**
     * The addresses of the images of these products that are still in the library.
     *
     * @param  iterable<Product>  $products
     * @return list<string>
     */
    private static function stored(iterable $products): array
    {
        return array_values(Product::library($products)->map(fn (Media $media): string => $media->src())->all());
    }

    /**
     * What a list says of a product. It announces a reduction only of the price that it shows, with the earlier one beside it.
     *
     * @param  list<string>  $stored  from stored(), with the images of the product
     * @param  int  $days  Shop::settings()['price_days']
     * @return array<string, mixed>
     */
    private static function card(Product $product, string $language, array $stored, int $days): array
    {
        $variants = $product->sold();
        $cheapest = $variants->sortBy(fn (Variant $variant): int => (int) $variant->amount())->firstOrFail();
        $price = Money::shown((int) $cheapest->amount(), (string) $cheapest->currency, $language);
        $earlier = $cheapest->offer(days: $days)['earlier'] ?? null;
        $states = $variants->map(fn (Variant $variant): string => $variant->availability());
        // In stock wins, then what comes back, then what is not out yet.
        $state = array_find(['in_stock', 'backorder', 'preorder'], fn (string $state): bool => $states->contains($state)) ?? 'out_of_stock';
        $later = in_array($state, ['backorder', 'preorder'], true) ? (string) $variants->filter(fn (Variant $variant): bool => $variant->availability() === $state)->min('available_on') : null;

        return self::filled([
            'title' => $product->textsIn($language)['title'] ?? '',
            'href' => $product->pathIn($language),
            'image' => array_find(array_column($product->pictures, 'src'), fn (string $src): bool => in_array($src, $stored, true)),
            'price' => $variants->every(fn (Variant $variant): bool => $variant->amount() === $cheapest->amount()) ? $price : self::word('from', $language, ['price' => $price]),
            ...$earlier === null ? [] : ['before' => $before = Money::shown($earlier, (string) $cheapest->currency, $language), 'beforeLabel' => self::word('before', $language)." $before", 'reduced' => self::word('reduced', $language)],
            'availability' => in_array($state, ['out_of_stock', 'backorder'], true) ? self::word('out_of_stock', $language) : null,
            'later' => $later === null ? null : self::word("later.$state", $language, ['day' => self::day($later, $language)]),
            ...self::choices($product, $language, $stored),
        ]);
    }

    /**
     * The colours of a product as pictures, and what else there is to choose as words. Colours without a picture of each are words too.
     *
     * @param  list<string>  $stored
     * @return array{colors?: list<array{src: string, alt: string, isSoldOut: bool}>, more?: string, choices?: string}
     */
    private static function choices(Product $product, string $language, array $stored): array
    {
        $variants = $product->sold();
        $shown = [];
        $words = [];

        foreach ($product->options as $at => $option) {
            $values = $variants->map(fn (Variant $variant): string => $variant->options[$at])->unique()->values();

            if ($values->count() < 2) {
                continue;
            }

            $colors = $option['kind'] !== 'color' ? [] : $values->map(function (string $value) use ($product, $variants, $at, $language, $stored): ?array {
                $src = self::pictureOf($variants, $at, $value, $stored);
                $isSoldOut = $variants->every(fn (Variant $variant): bool => $variant->options[$at] !== $value || $variant->availability() === 'out_of_stock');

                return $src === null ? null : ['src' => $src, 'alt' => $product->word($value, $language).($isSoldOut ? ', '.self::word('sold_out', $language) : ''), 'isSoldOut' => $isSoldOut];
            })->all();

            if ($colors !== [] && ! in_array(null, $colors, true)) {
                $shown = ['colors' => array_slice($colors, 0, self::COLORS), 'more' => count($colors) > self::COLORS ? '+'.(count($colors) - self::COLORS) : null];
            } else {
                $words[] = $values->map(fn (string $value): string => $product->word($value, $language))->implode(', ');
            }
        }

        return self::filled([...$shown, 'choices' => Str::limit(implode('. ', $words), 80)]);
    }

    /**
     * The picture that shows a value of an option: that of the first variant with one.
     *
     * @param  Collection<int, Variant>  $variants
     * @param  list<string>  $stored
     */
    private static function pictureOf(Collection $variants, int $at, string $value, array $stored): ?string
    {
        return $variants->first(fn (Variant $variant): bool => $variant->options[$at] === $value && in_array($variant->picture, $stored, true))?->picture;
    }

    /**
     * All that a visitor should know before buying. The structured data of its page says the same of this variant: see StructuredData.
     *
     * @param  array{title: string, description: string|null, ...}  $texts
     * @return array<string, mixed>
     */
    private static function whole(Product $product, array $texts, Variant $variant, string $language, ?Page $page): array
    {
        $offer = $variant->offer() ?? ['currency' => '', 'amount' => 0, 'earlier' => null, 'until' => null];
        $price = fn (int $amount): string => Money::shown($amount, $offer['currency'], $language);
        $perUnit = $variant->perUnit($offer['amount']);
        $path = $product->pathIn($language);
        $category = $product->category;
        $variants = $product->sold();
        $stored = self::stored([$product]);
        $warnings = $texts['warnings'] ?? null;

        return self::filled([
            'title' => $texts['title'],
            'href' => $page?->path === $path ? null : $path,
            'pictures' => self::pictures($variant, $language),
            'picturesLabel' => self::word('pictures', $language),
            'price' => $price($offer['amount']),
            'before' => $offer['earlier'] === null ? null : $price($offer['earlier']),
            'beforeLabel' => $offer['earlier'] === null ? null : self::word('before', $language).' '.$price($offer['earlier']),
            'reduced' => $offer['earlier'] === null ? null : self::word('reduced', $language),
            'notes' => array_values(array_filter([
                self::word('vat', $language),
                $perUnit === null ? null : self::word('per_unit', $language, ['price' => $price($perUnit['amount']), 'unit' => self::word("units.{$perUnit['unit']}", $language)]),
                $offer['earlier'] === null ? null : self::word('earlier', $language, ['days' => Shop::settings()['price_days'], 'price' => $price($offer['earlier'])]),
                // The last moment with the reduction, and not the first without it.
                $offer['until'] === null ? null : self::word('until', $language, ['day' => self::day($offer['until']->copy()->subSecond()->setTimezone(Shop::settings()['timezone']), $language)]),
            ])),
            'availability' => self::availability($variant, $language),
            'state' => $variant->availability(),
            'options' => self::options($variant, $language, $stored),
            'description' => $texts['description'],
            'warnings' => $warnings === null ? null : ['title' => self::word('fact.warnings', $language), 'text' => $warnings],
            'factsTitle' => self::word('facts', $language),
            'facts' => self::facts($variant, $language),
            'makerTitle' => self::word('maker', $language),
            'maker' => self::maker($variant, $language),
            ...$variants->count() < 2 ? [] : [
                'variantsTitle' => self::word('variants', $language),
                'columns' => self::words('columns', $language),
                'variants' => $variants->map(fn (Variant $other): array => self::filled([
                    'title' => implode(', ', array_map(fn (string $value): string => $product->word($value, $language), $other->options)),
                    'href' => $other->pathIn($language),
                    'image' => in_array($other->picture, $stored, true) ? $other->picture : null,
                    'price' => $price((int) $other->amount()),
                    'availability' => self::availability($other, $language),
                    'state' => $other->availability(),
                    'code' => $other->sku,
                    'gtin' => $other->gtin,
                ]) + ['isChosen' => $other->is($variant)])->all(),
            ],
            'category' => $category === null ? null : ['title' => self::word('category', $language), 'name' => $category->nameIn($language), 'href' => $category->pathIn($language)],
            'buy' => self::buy($variant, $language),
            'event' => ['sku' => $variant->sku, 'value' => $offer['amount'], 'currency' => $offer['currency']],
        ]);
    }

    /**
     * What the visitor needs to put it in the cart, or null when it cannot be bought now.
     *
     * @return array<string, mixed>|null
     */
    private static function buy(Variant $variant, string $language): ?array
    {
        if ($variant->offer() === null || $variant->availability() === 'out_of_stock' || ! Shop::opensFor(request())) {
            return null;
        }

        return [
            'sku' => $variant->sku,
            'language' => $language,
            'max' => $variant->owes() ? Cart::PIECES : min(Cart::PIECES, $variant->stock),
            'cart' => Shop::path($language, 'cart'),
            'words' => self::words('buy', $language),
        ];
    }

    /**
     * For each option its values, each with the address of the variant that has it and is most like the chosen one.
     *
     * @param  list<string>  $stored
     * @return list<array<string, mixed>>
     */
    private static function options(Variant $chosen, string $language, array $stored): array
    {
        $product = $chosen->product;
        $variants = $product->sold();

        return $variants->count() < 2 ? [] : array_map(fn (array $option, int $at): array => [
            'name' => $product->word($option['name'], $language),
            'values' => $variants->map(fn (Variant $variant): string => $variant->options[$at])->unique()->values()->map(function (string $value) use ($chosen, $product, $variants, $option, $at, $language, $stored): array {
                $variant = $variants->filter(fn (Variant $variant): bool => $variant->options[$at] === $value)
                    // The first of those that are alike: the order of the product.
                    ->sortByDesc(fn (Variant $variant): int => count(array_intersect_assoc($variant->options, $chosen->options)))->firstOrFail();

                return self::filled([
                    'text' => $product->word($value, $language),
                    'href' => $variant->pathIn($language),
                    'image' => $option['kind'] === 'color' ? self::pictureOf($variants, $at, $value, $stored) : null,
                    'note' => $variant->availability() === 'out_of_stock' ? self::word('sold_out', $language) : null,
                ]) + ['isChosen' => $value === $chosen->options[$at]];
            })->all(),
        ], $product->options, array_keys($product->options));
    }

    /**
     * What it is, for who chooses.
     *
     * @return list<array{name: string, text: string}>
     */
    private static function facts(Variant $variant, string $language): array
    {
        $product = $variant->product;
        $facts = [];

        foreach ($product->options as $at => $option) {
            $facts[$option['kind'] ?? "option $at"] = ['name' => $product->word($option['name'], $language), 'text' => $product->word($variant->options[$at], $language)];
        }

        $known = [...$variant->detailsIn($language), 'brand' => $product->brand, 'condition' => self::word("value.$product->condition", $language)];

        foreach (self::filled($known) as $name => $text) {
            $facts[$name] ??= ['name' => self::word("fact.$name", $language), 'text' => in_array($name, ['gender', 'age_group'], true) ? self::word("value.$text", $language) : $text];
        }

        return array_values($facts);
    }

    /**
     * Who made it, and the codes to ask for it.
     *
     * @return list<array{name: string, text: string}>
     */
    private static function maker(Variant $variant, string $language): array
    {
        $product = $variant->product;
        $known = self::filled([
            ...$product->only(['manufacturer', 'responsible_person']),
            ...$variant->only(['sku', 'gtin', 'mpn']),
            'code' => $product->sold()->count() < 2 ? null : $product->code,
        ]);

        return array_map(fn (string $name, string $text): array => ['name' => self::word("fact.$name", $language), 'text' => $text], array_keys($known), $known);
    }

    private static function availability(Variant $variant, string $language): string
    {
        return self::word($variant->availability(), $language, ['day' => $variant->available_on === null ? '' : self::day($variant->available_on, $language)]);
    }

    public static function day(CarbonInterface|string $day, string $language): string
    {
        $day = Date::parse($day);

        // Empty in a language that Carbon does not have.
        return $day->settings(['locale' => $language])->isoFormat('LL') ?: $day->toDateString();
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
