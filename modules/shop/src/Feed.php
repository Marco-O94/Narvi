<?php

namespace Narvi\Shop;

use App\Models\Integration;
use App\Models\Media;
use App\Site;
use Closure;
use Generator;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use LogicException;
use Narvi\Payments\Money;
use RuntimeException;
use Throwable;

/**
 * The file that a sales channel reads, and what is known of the last one. Only the schedule and an administrator make it: a request gets the file
 * that is there.
 *
 * @phpstan-import-type Item from Channel
 *
 * @phpstan-type Problem array{sku: string|null, field: string, rule: string, severity: 'error'|'warning', message: string}
 *
 * @property string $channel a key of Channel::ALL
 * @property string $secret what makes the address hard to guess. Everybody who has it reads every price
 * @property int|null $rows the variants in the file, null while there is none
 * @property int|null $held_rows those of a newer one that waits for a person, because it is empty or much smaller
 * @property Carbon|null $made_at
 * @property Carbon|null $read_at when the channel asked for it last. It says nothing about whether a new one can be made
 */
#[Table('shop_feeds', key: 'channel', keyType: 'string', incrementing: false, timestamps: false)]
#[Fillable(['channel', 'secret', 'rows', 'held_rows', 'made_at', 'read_at'])]
class Feed extends Model
{
    private const string DIRECTORY = 'shop/feeds';

    /** The products that are read together. */
    private const int CHUNK = 100;

    /** For the names of the columns. @var Item */
    private const array BLANK = [
        'sku' => '', 'group' => null, 'group_title' => '', 'title' => '', 'title_by_ai' => false, 'description' => '', 'description_by_ai' => false, 'link' => '', 'picture' => '', 'pictures' => [],
        'availability' => 'out_of_stock', 'available_on' => null, 'price' => '', 'sale_price' => null, 'sale_from' => null, 'sale_until' => null, 'brand' => '', 'gtin' => '', 'mpn' => '',
        'condition' => '', 'category' => '', 'google_category' => '', 'details' => ['color' => '', 'size' => '', 'material' => '', 'pattern' => '', 'gender' => '', 'age_group' => ''],
        'options' => [], 'measure' => '', 'base_measure' => '',
    ];

    private ?Channel $map = null;

    private ?string $language = null;

    private ?Site $site = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['made_at' => 'datetime', 'read_at' => 'datetime'];
    }

    public static function of(string $channel): self
    {
        return self::query()->firstOrCreate(['channel' => $channel], ['secret' => Str::random(40)]);
    }

    public function map(): Channel
    {
        return $this->map ??= app(Channel::ALL[$this->channel] ?? throw new LogicException("No channel is called \"$this->channel\"."));
    }

    public function connection(): ?Integration
    {
        return Integration::connected("shop/$this->channel");
    }

    /**
     * The address that a person gives to the channel. It is never in the answer of a tool.
     */
    public function url(): string
    {
        return Site::url("/feeds/$this->channel-$this->secret.".$this->map()::EXTENSION);
    }

    /**
     * Give the file another address. The old one stops working at once.
     */
    public function renew(): void
    {
        $this->update(['secret' => Str::random(40)]);
    }

    /**
     * Where the file is, or null when nobody may read it: the channel is not connected, or no file was made since it was.
     */
    public function file(): ?string
    {
        $connection = $this->connection();

        return $connection !== null && $this->isOf($connection) && self::disk()->exists($this->path()) ? self::disk()->path($this->path()) : null;
    }

    /**
     * Make the file of each connected channel again, and delete that of the others.
     */
    public static function makeAll(): void
    {
        foreach (array_keys(Channel::ALL) as $channel) {
            $feed = self::of($channel);

            try {
                $feed->make();
            } catch (Throwable $exception) {
                report($exception);
                $feed->connection()?->failed('The file of the products could not be made, so the last one is still there. The log of the application says more.');
            }
        }
    }

    /**
     * Make the file again. The new one takes the place of the old one only when it is complete, and not when it is empty or has less than half of
     * the variants: channels delete what is no longer in it, so a person looks first.
     *
     * @param  int|null  $accepted  the variants of the smaller file that an administrator agreed to
     */
    public function make(?int $accepted = null): void
    {
        $connection = $this->connection();

        if ($connection === null) {
            self::disk()->delete($this->path());
            $this->update(['rows' => null, 'held_rows' => null, 'made_at' => null]);

            return;
        }

        $before = $this->isOf($connection) ? $this->rows : null;
        $choice = $this->lastChoice();
        self::disk()->makeDirectory(dirname($this->path()));
        $draft = self::disk()->path($this->path().'.'.Str::random(8));

        try {
            $rows = $this->write($draft, (array) $connection->settings);

            if ($rows * 2 < (int) $before && ($accepted === null || $rows < $accepted)) {
                $this->update(['held_rows' => $rows]);
                $connection->failed("The new file has $rows variants and the last one $before. The channel may delete the others, so the last one stays, with its old prices, until an administrator says that this is right, under Sales channels.");
            } elseif ($rows === 0 && $before === null) {
                // Nothing to read, and nothing that a channel could lose.
                self::disk()->delete($this->path());
                $this->update(['rows' => null, 'held_rows' => null, 'made_at' => null]);
            } elseif (! rename($draft, self::disk()->path($this->path()))) {
                throw new RuntimeException('The file of the products could not be put in its place.');
            } else {
                $this->update(['rows' => $rows, 'held_rows' => null, 'made_at' => now()]);
                // It was about an earlier try.
                $connection->update(['worked_at' => now(), 'failed_at' => null, 'error' => null]);

                // Somebody chose while this file was being made from what held before.
                if ($choice !== $this->lastChoice()) {
                    $this->leaveOut();
                }
            }
        } finally {
            if (is_file($draft)) {
                unlink($draft);
            }
        }
    }

    /**
     * Take what is no longer chosen for the channel out of the file that is there, and leave the rest as it is. Somebody who takes goods out may
     * do it because the channel forbids them, so they do not wait for the next file, or for an administrator to accept that it is smaller.
     */
    public function leaveOut(): void
    {
        $connection = $this->connection();
        $path = $this->file();

        if ($connection === null || $path === null) {
            return;
        }

        $kept = array_flip(Variant::withTrashed()->whereIn('product_id', $this->chosen(Product::withTrashed())->select('id'))->pluck('sku')->all());
        $draft = $path.'.'.Str::random(8);
        $from = fopen($path, 'r') ?: throw new RuntimeException('The file of the products cannot be read.');
        $to = fopen($draft, 'x') ?: throw new RuntimeException('The file of the products cannot be written.');
        $rows = -1;

        try {
            while (true) {
                $start = (int) ftell($from);
                $cells = fgetcsv($from, separator: $this->map()::SEPARATOR, escape: '');

                if ($cells === false) {
                    break;
                }

                // The first line has the names, and the first cell of the others is the sku in every channel.
                if ($rows === -1 || isset($kept[$cells[0]])) {
                    $rows++;
                    $length = (int) ftell($from) - $start;
                    fseek($from, $start);

                    if (stream_copy_to_stream($from, $to, $length) !== $length) {
                        throw new RuntimeException('The file of the products cannot be written to its end.');
                    }
                }
            }

            if ($rows !== $this->rows) {
                rename($draft, $path) ?: throw new RuntimeException('The file of the products could not be put in its place.');

                if ($this->held_rows !== null) {
                    // It was compared with more than there is now: the next one says again whether it is too small.
                    $connection->update(['failed_at' => null, 'error' => null]);
                }

                $this->update(['rows' => $rows, 'held_rows' => null]);
            }
        } finally {
            fclose($from);
            fclose($to);

            if (is_file($draft)) {
                unlink($draft);
            }
        }
    }

    /**
     * While the module is off no file is made, so the last one says prices that are over: once it is on again a channel waits for a new one.
     */
    public static function forgetAll(): void
    {
        self::query()->update(['rows' => null, 'held_rows' => null, 'made_at' => null]);
        self::disk()->deleteDirectory(self::DIRECTORY);
    }

    /**
     * @param  Builder<Product>  $products
     * @return Builder<Product> those that were chosen for the channel, by themselves or with their category
     */
    private function chosen(Builder $products): Builder
    {
        ['category' => $categories, 'product' => $own] = ChannelChoice::current($this->channel);
        $in = fn (array $choices): array => array_keys($choices, 'in', true);

        return $products->where(fn (Builder $query) => $query->whereIn('id', $in($own))
            ->orWhere(fn (Builder $query) => $query->whereIn('category_id', $in($categories))->whereNotIn('id', array_keys($own))));
    }

    /**
     * The products that were chosen for the channel and that visitors can open, each with what is wrong with it. One with an error is not in the file.
     *
     * shortcut: it reads all of them. With 10000 products of 5 variants the check takes 4 seconds and a file 12. Keep the result of the schedule when a
     * catalogue is larger.
     *
     * @return Generator<int, array{product: Product, problems: list<Problem>, sent: bool, items: Closure(): list<Item>}> "items" only for who writes them, because they take longer than the check
     */
    public function products(): Generator
    {
        $chosen = $this->chosen(Product::public())->with(['variants', 'translations', 'category']);
        $days = Shop::settings()['price_days'];
        $language = $this->language();

        foreach ($chosen->lazyById(self::CHUNK)->chunk(self::CHUNK) as $chunk) {
            $chunk->each(fn (Product $product): string => $product->main = $this->site()->language);
            // All variants have a history, and offer() reads only that of a reduced one.
            (new Collection($chunk->flatMap(fn (Product $product): Collection => $product->variants)->whereNotNull('sale_price')->all()))->load('prices');
            $library = Product::library($chunk);
            $readable = $this->readable($library);

            foreach ($chunk as $product) {
                $problems = $this->found($product, $library, $readable);
                $isLeftOut = array_any($problems, fn (array $problem): bool => $problem['severity'] === 'error');

                yield ['product' => $product, 'problems' => $problems, 'sent' => ! $isLeftOut, 'items' => fn (): array => $isLeftOut ? [] : $this->items($product, $language, $readable, $days)];
            }
        }
    }

    /**
     * Why the channel would refuse the product or show it badly, whether or not it was chosen for it. An error keeps it out of the file.
     *
     * @return list<Problem>
     */
    public function problems(Product $product): array
    {
        $library = Product::library([$product]);

        return $this->found($product, $library, $this->readable($library));
    }

    /**
     * What is wrong with some products in the connected channels that they were chosen for: each problem once, whichever channel says it.
     *
     * @param  list<int>  $ids  those of one page of a list
     * @return array<int, array<string, Problem>> by product, only of those with a problem
     */
    public static function warnings(array $ids): array
    {
        $found = [];

        foreach (array_keys(Channel::ALL) as $channel) {
            $feed = new self(['channel' => $channel]);

            if ($feed->connection() === null) {
                continue;
            }

            $products = $feed->chosen(Product::public())->whereKey($ids)->with(['variants', 'translations', 'category'])->get();
            $library = Product::library($products);
            $readable = $feed->readable($library);

            foreach ($products as $product) {
                $product->main = $feed->site()->language;

                foreach ($feed->found($product, $library, $readable) as $problem) {
                    $key = "{$problem['field']} {$problem['rule']}";

                    // What one channel only advises, another can ask for.
                    if ($problem['severity'] === 'error' || ! isset($found[$product->id][$key])) {
                        $found[$product->id][$key] = $problem;
                    }
                }
            }
        }

        return $found;
    }

    /**
     * @param  Collection<int, Media>  $library  with the images of the product, from Product::library()
     * @param  array<string, string>  $readable  from readable()
     * @return list<Problem>
     */
    private function found(Product $product, Collection $library, array $readable): array
    {
        $map = $this->map();
        $problems = [];

        if ($product->published_at === null) {
            $problems[] = self::problem('error', 'status', 'draft', __('It is a draft: visitors cannot open its page.'));

            foreach ($product->missing() as $field => $message) {
                $problems[] = self::problem('error', $field, 'missing', $message);
            }
        }

        // A name without a dot is this computer, or one of the office.
        if (preg_match('/^[^.]*$|^(127|10|192\.168)\.|\.(test|local|localhost)$/D', (string) parse_url(Site::url('/'), PHP_URL_HOST)) === 1) {
            $problems[] = self::problem('error', 'link', 'address', __('Nobody outside can open :address. The administrator of the server sets APP_URL.', ['address' => Site::url($product->pathIn($this->site()->language) ?? '/')]));
        }

        $texts = $product->textsIn($this->language());

        if (! in_array($this->language(), $this->site()->allLanguages(), true)) {
            $problems[] = self::problem('error', 'link', 'language', __('The site does not have the language of this file any more, :language, so its pages do not answer. An administrator chooses another one under Integrations.', ['language' => $this->language()]));
        } elseif ($texts === null) {
            $problems[] = self::problem('error', "translations.{$this->language()}", 'language', __('It has no texts in the language of this file, :language.', ['language' => $this->language()]));
        }

        if (($product->brand ?? '') === '') {
            $problems[] = self::problem($map::NEEDS_BRAND ? 'error' : 'warning', 'brand', 'missing', __(':channel asks for the brand. For what you make yourself it is the name of your shop.', ['channel' => $map->title()]));
        }

        $title = $texts['title'] ?? '';

        if (preg_match('/\p{L}{5}/u', $title) === 1 && mb_strtoupper($title) === $title) {
            $problems[] = self::problem('warning', 'title', 'capitals', __('The title is in capital letters, which channels take for shouting.'));
        }

        if (preg_match('/free (shipping|delivery)|(spedizione|consegna) (gratuita|gratis)|livraison (gratuite|offerte)|(kostenloser|gratis) versand|env[ií]o gratis/iu', $title) === 1) {
            $problems[] = self::problem('warning', 'title', 'promotion', __('The title speaks of free shipping. A title only says what the product is.'));
        }

        if (! $map::ANY_OPTION && $product->sold()->count() > 1 && ($option = array_find($product->options, fn (array $option): bool => $option['kind'] === null)) !== null) {
            $problems[] = self::problem('warning', 'options', 'kind', __(':channel has no field for the option ":option", so only the titles tell the variants apart. Say what kind it is, if it is a size, a colour, a material or a pattern.', ['channel' => $map->title(), 'option' => $option['name']]));
        }

        foreach ($product->variants as $index => $variant) {
            if ($product->published_at !== null && $variant->price === null) {
                $problems[] = self::problem('warning', "variants.$index.price", 'missing', __('The variant :sku has no price yet, so it is neither on the page nor in the file. An administrator sets it under Prices.', ['sku' => $variant->sku]), $variant->sku);

                continue;
            }

            if ($variant->gtin !== null && ! Product::isGtin($variant->gtin)) {
                $problems[] = self::problem('error', "variants.$index.gtin", 'gtin', __('The GTIN of the variant :sku is wrong: its last digit does not fit the others.', ['sku' => $variant->sku]), $variant->sku);
            }

            if ($map::TITLE !== null && $texts !== null && ($length = mb_strlen((string) $variant->titleIn($this->language()))) > $map::TITLE) {
                $problems[] = self::problem('warning', "variants.$index.options", 'length', __('The title with the options of :sku has :length characters, and :channel takes :limit.', ['sku' => $variant->sku, 'length' => $length, 'channel' => $map->title(), 'limit' => $map::TITLE]), $variant->sku);
            }

            foreach ($map->warnings($variant) as $field => $message) {
                $problems[] = self::problem('warning', "variants.$index.$field", 'channel', $message, $variant->sku);
            }
        }

        return [...$problems, ...$this->pictureProblems($product, $library, $readable)];
    }

    /**
     * @param  'error'|'warning'  $severity
     * @return Problem
     */
    private static function problem(string $severity, string $field, string $rule, string $message, ?string $sku = null): array
    {
        return ['sku' => $sku, 'field' => $field, 'rule' => $rule, 'severity' => $severity, 'message' => $message];
    }

    /**
     * The first picture of the product and those of the variants are what the channel shows, so one that it cannot read is an error.
     *
     * @param  Collection<int, Media>  $library
     * @param  array<string, string>  $readable
     * @return list<Problem>
     */
    private function pictureProblems(Product $product, Collection $library, array $readable): array
    {
        $main = array_values(array_unique(array_filter([$product->pictures[0]['src'] ?? null, ...($product->published_at === null ? $product->variants : $product->sold())->pluck('picture')])));
        $name = fn (string $src): string => $library->first(fn (Media $media): bool => $media->src() === $src)->name ?? basename($src);
        // Each has a field of its own, or two of them would count as one problem.
        $field = fn (string $src): string => 'pictures'.(is_int($index = array_search($src, array_column($product->pictures, 'src'), true)) ? ".$index" : '');
        $problems = [];

        foreach ($main as $src) {
            if (! isset($readable[$src])) {
                $problems[] = self::problem('error', $field($src), 'picture', __(':channel cannot read the picture :name: the file is gone, or it is of a kind that it does not take. Upload it as a JPEG or a PNG.', ['channel' => $this->map()->title(), 'name' => $name($src)]));
            }
        }

        foreach ($product->pictureProblems($library) as $problem) {
            if ($problem['rule'] === 'dimensions' || ($problem['rule'] === 'bytes' && $this->channel === 'meta')) {
                $problems[] = self::problem('warning', $field($problem['src']), $problem['rule'], "{$name($problem['src'])}: {$problem['message']}");
            }
        }

        return $problems;
    }

    /**
     * The whole address of each picture that the channel can read, by the address in the catalogue.
     *
     * @param  Collection<int, Media>  $library
     * @return array<string, string>
     */
    private function readable(Collection $library): array
    {
        $addresses = [];

        foreach ($library as $media) {
            $copy = $media->share['path'] ?? null;

            if (($copy !== null || in_array($media->mime_type, $this->map()::PICTURES, true)) && Storage::disk('public')->exists($copy ?? $media->path)) {
                $addresses[$media->src()] = $media->shareUrl();
            }
        }

        return $addresses;
    }

    public function language(): string
    {
        return $this->language ??= $this->connection()->settings->language ?? $this->site()->language;
    }

    /** Read once, because it is asked for each variant. */
    private function site(): Site
    {
        return $this->site ??= Site::current();
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return int the variants in the file
     */
    private function write(string $path, array $settings): int
    {
        $map = $this->map();
        $file = fopen($path, 'x') ?: throw new RuntimeException('The file of the products cannot be written.');
        $rows = 0;

        try {
            $columns = array_keys($map->row(self::BLANK, $settings));
            fwrite($file, $map->line(array_combine($columns, $columns)));

            foreach ($this->products() as ['items' => $items]) {
                foreach ($items() as $item) {
                    $line = $map->line($map->row($item, $settings));

                    if (fwrite($file, $line) !== strlen($line)) {
                        throw new RuntimeException('The file of the products cannot be written to its end.');
                    }

                    $rows++;
                }
            }
        } finally {
            fclose($file);
        }

        return $rows;
    }

    /**
     * What the catalogue says of each variant, from the methods that its page asks too.
     *
     * @param  array<string, string>  $pictures  from readable()
     * @return list<Item>
     */
    private function items(Product $product, string $language, array $pictures, int $days): array
    {
        $texts = $product->textsIn($language) ?? throw new LogicException('A product without texts is left out before.');
        $variants = $product->sold();
        // Channels want another code for the group than for what is in it, with the 50 characters of any code.
        $group = match (true) {
            $variants->count() < 2 => null,
            $variants->doesntContain(fn (Variant $variant): bool => strtolower($variant->sku) === strtolower($product->code)) => $product->code,
            strlen($product->code) > 44 => substr($product->code, 0, 35).'-'.hash('crc32b', $product->code).'-group',
            default => "$product->code-group",
        };
        $items = [];

        foreach ($variants as $variant) {
            $offer = $variant->offer(days: $days) ?? throw new LogicException('A product without a price is left out before.');
            $main = $variant->picture ?? $product->pictures[0]['src'];
            $availability = $variant->availability();
            // When it ends the price is the one without the reduction, and a channel would go back to that of before.
            $hasEnd = $offer['until'] !== null && $offer['earlier'] === $variant->price;
            // Google has no square centimetres.
            $base = $variant->measure_unit === 'sqcm' ? null : Variant::UNITS[$variant->measure_unit][0] ?? null;

            $items[] = [
                'sku' => $variant->sku,
                'group' => $group,
                'group_title' => $texts['title'],
                'title' => (string) $variant->titleIn($language),
                'title_by_ai' => $texts['title_by_ai'],
                'description' => (string) $texts['description'],
                'description_by_ai' => $texts['description_by_ai'],
                'link' => Site::url((string) $variant->pathIn($language)),
                'picture' => $pictures[$main],
                'pictures' => array_values(array_filter(array_map(fn (string $src): ?string => $pictures[$src] ?? null, array_diff(array_column($product->pictures, 'src'), [$main])))),
                'availability' => $availability,
                'available_on' => in_array($availability, ['preorder', 'backorder'], true) ? $variant->available_on : null,
                'price' => Money::text($offer['earlier'] ?? $offer['amount'], $offer['currency']),
                'sale_price' => $offer['earlier'] === null ? null : Money::text($offer['amount'], $offer['currency']),
                'sale_from' => $hasEnd ? $variant->sale_from?->utc()->format('Y-m-d\TH:i') : null,
                'sale_until' => $hasEnd ? $offer['until']->utc()->format('Y-m-d\TH:i') : null,
                'brand' => $product->brand ?? '',
                'gtin' => $variant->gtin ?? '',
                'mpn' => $variant->mpn ?? '',
                'condition' => $product->condition,
                'category' => $product->category?->nameIn($language) ?? '',
                'google_category' => $product->category->google_category ?? '',
                'details' => [...self::BLANK['details'], ...$variant->detailsIn($language)],
                'options' => array_combine(
                    array_map(fn (array $option): string => $product->word($option['name'], $language), $product->options),
                    array_map(fn (string $value): string => $product->word($value, $language), $variant->options),
                ),
                'measure' => $base === null ? '' : $variant->measure.($base === 'piece' ? 'ct' : $variant->measure_unit),
                'base_measure' => $base === null ? '' : '1'.($base === 'piece' ? 'ct' : $base),
            ];
        }

        return $items;
    }

    private function lastChoice(): int
    {
        return (int) ChannelChoice::query()->where('channel', $this->channel)->where('waits', false)->max('id');
    }

    private function isOf(Integration $connection): bool
    {
        return $this->made_at !== null && $this->made_at >= $connection->connected_at;
    }

    private function path(): string
    {
        return self::DIRECTORY."/$this->channel.".$this->map()::EXTENSION;
    }

    private static function disk(): Filesystem
    {
        return Storage::disk('local');
    }
}
