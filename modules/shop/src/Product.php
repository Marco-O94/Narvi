<?php

namespace Narvi\Shop;

use App\Models\Media;
use App\RevisionConflict;
use App\Rules\LibraryImage;
use App\Site;
use Closure;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * What a person looks at: the texts, the pictures and what holds for all of its variants, which are what a person buys.
 *
 * Whoever writes one checks the values with rules() and calls write(). The texts are in the language of the site, and those of the other
 * languages are in the translations: one product, one stock and one price in all of them.
 *
 * @property int $id
 * @property string $code what groups its variants in a channel. It never changes
 * @property string $slug
 * @property string $title
 * @property string|null $description plain text
 * @property bool $title_by_ai
 * @property bool $description_by_ai
 * @property string|null $brand
 * @property string $condition one of CONDITIONS
 * @property int|null $category_id
 * @property list<array{name: string, kind: string|null}> $options what a visitor chooses, such as the size. Each variant has a value for each
 * @property array<string, string> $details by the names of DETAILS, what holds for every variant
 * @property list<array{src: string, alt: string|null}> $pictures of the media library, the main one first
 * @property int|null $vat_rate in hundredths of a percent, 2200 for 22%. The prices hold it already
 * @property string|null $manufacturer
 * @property string|null $responsible_person
 * @property string|null $warnings
 * @property bool $withdrawal whether a buyer can send it back within the days of the law. False for goods that the law excepts, such as made to measure
 * @property Carbon|null $published_at null means draft
 * @property int $revision goes up by one with each change of the product, its variants, its translations or its prices
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Category|null $category
 * @property-read Collection<int, Variant> $variants
 * @property-read Collection<int, Translation> $translations
 */
#[Table('shop_products')]
#[Fillable(['code', 'slug', 'title', 'description', 'title_by_ai', 'description_by_ai', 'brand', 'condition', 'category_id', 'options', 'details', 'pictures', 'vat_rate', 'manufacturer', 'responsible_person', 'warnings', 'withdrawal', 'published_at'])]
class Product extends Model
{
    use SoftDeletes;

    public const array CONDITIONS = ['new', 'refurbished', 'used'];

    /** What an option can be for the channels, which know nothing of its name. */
    public const array KINDS = ['color', 'size', 'material', 'pattern'];

    /** What a detail can be, and the values of those that are not a text. */
    public const array DETAILS = ['color' => null, 'size' => null, 'material' => null, 'pattern' => null, 'gender' => ['female', 'male', 'unisex'], 'age_group' => ['newborn', 'infant', 'toddler', 'kids', 'adult']];

    /** What channels ask of a picture: the pixels of its shorter side, and the most bytes. */
    private const int PICTURE_SIDE = 500;

    private const int PICTURE_BYTES = 8 * 1024 * 1024;

    /** The most variants, which one save of the panel and one of the tool can hold. */
    public const int VARIANTS = 200;

    /** What write() takes and stores as it is. */
    private const array FIELDS = ['title', 'description', 'brand', 'condition', 'options', 'pictures', 'vat_rate', 'manufacturer', 'responsible_person', 'warnings', 'withdrawal'];

    private const array TRANSLATED = ['slug', 'title', 'description', 'warnings', 'words'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'code' => null, 'slug' => null, 'title' => null, 'description' => null, 'title_by_ai' => false, 'description_by_ai' => false, 'brand' => null, 'condition' => 'new',
        'category_id' => null, 'options' => '[]', 'details' => '[]', 'pictures' => '[]', 'vat_rate' => null, 'manufacturer' => null, 'responsible_person' => null, 'warnings' => null, 'withdrawal' => true,
        'published_at' => null, 'revision' => 1,
    ];

    /** The language of the site. Whoever goes over many products sets it, or each of them reads the settings of the site. */
    public ?string $main = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['title_by_ai' => 'boolean', 'description_by_ai' => 'boolean', 'options' => 'array', 'details' => 'array', 'pictures' => 'array', 'withdrawal' => 'boolean', 'published_at' => 'datetime'];
    }

    /**
     * An id too large for the column is an unknown product, not a database error.
     */
    public function resolveRouteBinding($value, $field = null): ?Model
    {
        return filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false ? null : parent::resolveRouteBinding($value, $field);
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return HasMany<Variant, $this> each with its product, so that its helpers ask the database for nothing more
     */
    public function variants(): HasMany
    {
        return $this->hasMany(Variant::class)->orderBy('position')->orderBy('id')->chaperone('product');
    }

    /**
     * The variants that visitors and channels get. One that was added to a public product waits here for its price.
     *
     * @return Collection<int, Variant>
     */
    public function sold(): Collection
    {
        return $this->variants->whereNotNull('price')->values();
    }

    /**
     * @return HasMany<Translation, $this>
     */
    public function translations(): HasMany
    {
        return $this->hasMany(Translation::class)->orderBy('language');
    }

    /**
     * What a search of the products looks in, for App\Listing.
     *
     * @return list<string|Expression>
     */
    public static function searched(): array
    {
        return ['title', 'code', 'brand', DB::raw("(select string_agg(sku || ' ' || coalesce(gtin, ''), ' ') from shop_variants where product_id = shop_products.id and deleted_at is null)")];
    }

    /**
     * Those that visitors can open.
     *
     * @return Builder<self>
     */
    public static function public(): Builder
    {
        return self::query()->whereNotNull('published_at');
    }

    /**
     * Of these, those that have texts in a language of the site.
     *
     * @return Builder<self>
     */
    public static function publicIn(string $language): Builder
    {
        return self::public()->when($language !== Site::current()->language, fn (Builder $query) => $query->whereHas('translations', fn (Builder $texts) => $texts->where('language', $language)));
    }

    /**
     * The public product at an address, also at one that it had before. When pathIn() gives another path, send the visitor there with a 301.
     */
    public static function at(string $language, string $slug): ?self
    {
        $isMain = $language === Site::current()->language;

        return self::publicIn($language)->where(fn (Builder $query) => $isMain ? $query->where('slug', $slug) : $query->whereHas('translations', fn (Builder $texts) => $texts->where('language', $language)->where('slug', $slug)))->first()
            ?? self::publicIn($language)->whereIn('id', OldAddress::query()->where('language', $isMain ? '' : $language)->where('slug', $slug)->select('product_id'))->first();
    }

    /**
     * The path of the product in a language of the site. Null when it has no texts in it.
     */
    public function pathIn(string $language): ?string
    {
        $texts = $this->textsIn($language);

        return $texts === null ? null : ($language === $this->main() ? '' : '/'.strtolower($language))."/products/{$texts['slug']}";
    }

    private function main(): string
    {
        return $this->main ??= Site::current()->language;
    }

    /**
     * The texts in a language of the site. Null when nobody wrote them: the product is then not there in that language.
     *
     * @return array{slug: string, title: string, description: string|null, title_by_ai: bool, description_by_ai: bool, warnings: string|null}|null
     */
    public function textsIn(string $language): ?array
    {
        $texts = $language === $this->main() ? $this : $this->translations->firstWhere('language', $language);

        /** @var array{slug: string, title: string, description: string|null, title_by_ai: bool, description_by_ai: bool, warnings: string|null}|null */
        return $texts?->only(['slug', 'title', 'description', 'title_by_ai', 'description_by_ai', 'warnings']);
    }

    /**
     * The name or the value of an option, or a detail, in a language: as the product says it when nobody translated it.
     */
    public function word(string $word, string $language): string
    {
        return $language === $this->main() ? $word : $this->translations->firstWhere('language', $language)->words[$word] ?? $word;
    }

    /**
     * @return array<string, list<mixed>> of a new product, or of a change
     */
    public static function rules(bool $isNew): array
    {
        // PostgreSQL refuses NUL characters and text that is not UTF-8, which does not match a pattern with /u.
        $line = ['bail', 'nullable', 'string', 'regex:/^\P{Cc}*$/Du'];
        $text = ['bail', 'nullable', 'string', 'regex:/^[^\x00]*$/Du'];
        $title = ['bail', $isNew ? 'required' : 'filled', 'string', 'regex:/^\P{Cc}*$/Du', 'max:150'];
        $slug = ['bail', 'nullable', 'string', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/D', 'max:150'];
        // Nothing but what every channel, a file and the events of a page can hold.
        $code = ['string', 'regex:/^[A-Za-z0-9][A-Za-z0-9._\/-]*$/D', 'max:50'];

        return [
            'code' => ['bail', 'nullable', ...$code],
            'slug' => $slug,
            'title' => $title,
            'description' => [...$text, 'max:5000'],
            'brand' => [...$line, 'max:70'],
            'condition' => ['filled', Rule::in(self::CONDITIONS)],
            'category' => ['bail', 'nullable', 'string', 'not_regex:/\x00/', 'exists:shop_categories,slug'],
            'options' => ['array', 'list', 'max:4'],
            'options.*' => ['array:name,kind'],
            'options.*.name' => ['bail', 'required', ...$line, 'max:50', 'distinct:ignore_case'],
            'options.*.kind' => ['bail', 'nullable', Rule::in(self::KINDS), 'distinct'],
            'details' => ['array:'.implode(',', array_keys(self::DETAILS))],
            ...collect(self::DETAILS)->mapWithKeys(fn (?array $values, string $name): array => ["details.$name" => $values === null ? [...$line, 'max:100'] : ['nullable', Rule::in($values)]])->all(),
            'pictures' => ['array', 'list', 'max:20'],
            'pictures.*' => ['array:src,alt'],
            'pictures.*.src' => ['bail', 'required', 'distinct', new LibraryImage],
            'pictures.*.alt' => [...$text, 'max:1000'],
            'vat_rate' => ['nullable', 'integer:strict', 'between:0,10000'],
            'manufacturer' => [...$text, 'max:1000'],
            'responsible_person' => [...$text, 'max:1000'],
            'warnings' => [...$text, 'max:5000'],
            'withdrawal' => ['boolean:strict'],
            'translations' => ['array:'.implode(',', Category::otherLanguages())],
            'translations.*' => ['nullable', 'array:'.implode(',', self::TRANSLATED)],
            'translations.*.slug' => $slug,
            'translations.*.title' => ['bail', 'filled', 'string', 'regex:/^\P{Cc}*$/Du', 'max:150'],
            'translations.*.description' => [...$text, 'max:5000'],
            'translations.*.warnings' => [...$text, 'max:5000'],
            'translations.*.words' => ['bail', 'array', 'max:200', function (string $attribute, mixed $words, Closure $fail): void {
                if (array_any((array) $words, fn (mixed $word): bool => $word !== null && (! is_string($word) || mb_strlen($word) > 100 || preg_match('/^\P{Cc}*$/Du', $word) !== 1))) {
                    $fail(__('Each word is a text of up to 100 characters, by the word that it translates.'));
                }
            }],
            'variants' => [$isNew ? 'required' : 'filled', 'array', 'list', 'max:'.self::VARIANTS],
            'variants.*' => ['array:'.implode(',', Variant::FIELDS)],
            'variants.*.sku' => ['bail', 'required', ...$code, 'distinct:ignore_case'],
            'variants.*.options' => ['array', 'list', 'max:4'],
            'variants.*.options.*' => ['bail', 'required', ...$line, 'max:100'],
            'variants.*.gtin' => ['bail', 'nullable', 'string', function (string $attribute, string $gtin, Closure $fail): void {
                if (! self::isGtin($gtin)) {
                    $fail(__('This is not a GTIN: its digits do not fit its last one. Copy it from the manufacturer or leave it empty, and never make one up.'));
                }
            }],
            'variants.*.mpn' => [...$line, 'max:70'],
            'variants.*.picture' => ['nullable', new LibraryImage],
            'variants.*.stock' => ['integer:strict', 'between:0,1000000'],
            'variants.*.when_sold_out' => ['filled', Rule::in(Variant::WHEN_SOLD_OUT)],
            'variants.*.available_on' => ['bail', 'nullable', 'date_format:Y-m-d'],
            'variants.*.measure' => ['nullable', 'integer:strict', 'between:1,1000000'],
            'variants.*.measure_unit' => ['nullable', Rule::in(array_keys(Variant::UNITS))],
        ];
    }

    /**
     * What the panel can also say: which texts an AI wrote, and what a stock was when the page was opened. An agent says the first for all of them,
     * with "written_by".
     *
     * @return array<string, list<mixed>>
     */
    public static function rulesOfPanel(): array
    {
        $names = ['title_by_ai', 'description_by_ai'];

        return [
            ...array_fill_keys($names, ['boolean']),
            'variants.*' => ['array:'.implode(',', [...Variant::FIELDS, 'stock_was'])],
            'variants.*.stock_was' => ['integer:strict'],
            'translations.*' => ['nullable', 'array:'.implode(',', [...self::TRANSLATED, ...$names])],
            ...array_fill_keys(array_map(fn (string $name): string => "translations.*.$name", $names), ['boolean']),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        $code = __('A code holds letters without accents, digits, dots, hyphens, underscores and slashes, and begins with a letter or a digit.');
        $slug = __('The name for addresses holds only lowercase letters, digits and hyphens, such as "winter-coat".');

        return [
            'code.regex' => $code,
            'variants.*.sku.regex' => $code,
            'variants.*.sku.distinct' => __('Two variants have the same code.'),
            'slug.regex' => $slug,
            'translations.*.slug.regex' => $slug,
            'category.exists' => __('No category has this name in its address. A person adds one in the panel.'),
            'variants.*.array' => __('A variant has only these fields: :fields. Its price is changed apart, by an administrator.', ['fields' => implode(', ', Variant::FIELDS)]),
        ];
    }

    /**
     * Eight, twelve, thirteen or fourteen digits, of which the last one checks the others.
     */
    public static function isGtin(string $gtin): bool
    {
        if (preg_match('/^(\d{8}|\d{12,14})$/D', $gtin) !== 1 || (int) $gtin === 0) {
            return false;
        }

        $sum = 0;

        foreach (str_split(str_pad($gtin, 14, '0', STR_PAD_LEFT)) as $index => $digit) {
            $sum += (int) $digit * ($index % 2 === 0 ? 3 : 1);
        }

        return $sum % 10 === 0;
    }

    /**
     * Store the product with its variants and its translations. What is left out stays.
     *
     * "variants" is the whole list: one that is not in it is taken away, and comes back with its history when its code is sent again. Leave out the "stock" that
     * nobody changed, because an order may have lowered it. With "stock_was" the save is refused when the stock is no longer that. "translations" holds
     * texts by language, and null takes a language away. "status" is "draft" or "published", and a public product is saved only when it could be published, but
     * for the price of a new variant: visitors see the others until it has one.
     *
     * @param  array<string, mixed>  $values  by the names of rules(), and "status"
     * @param  int|null  $revision  the one the change is based on, null for a new product
     * @param  bool  $byAi  whether the title and the descriptions in the values were written by AI. One that does not change keeps what it was
     *
     * @throws ValidationException
     */
    public function write(array $values, ?int $revision, bool $byAi): self
    {
        try {
            return DB::transaction(function () use ($values, $revision, $byAi): self {
                $isNew = ! $this->exists;

                if (! $isNew) {
                    RevisionConflict::check('product', (int) $revision, self::query()->lockForUpdate()->find($this->id, ['id', 'revision'])?->revision, 'shop_get_product');
                    $this->refresh();
                }

                $wasPublic = $this->published_at !== null;
                $code = $this->code;
                $this->fillTexts($this, $values, $byAi)->fill(Arr::only($values, self::FIELDS));

                if (isset($values['status'])) {
                    $this->fill(['published_at' => $values['status'] === 'draft' ? null : $this->published_at ?? now()]);
                }

                if (array_key_exists('category', $values)) {
                    $this->category_id = $values['category'] === null ? null : Category::query()->where('slug', $values['category'])->value('id');
                }

                if (isset($values['details'])) {
                    // In one order, or the same details would look like a change.
                    $this->details = array_filter(array_replace(array_map(fn (): null => null, self::DETAILS), $values['details']), fn (?string $detail): bool => $detail !== null);
                }

                if ($isNew) {
                    $this->code = $values['code'] ?? rtrim(strtoupper(substr($this->slug, 0, 50)), '-');
                }

                self::refuse([
                    'code' => match (true) {
                        ! $isNew && isset($values['code']) && $values['code'] !== $code => __('The code of a product never changes.'),
                        $isNew && self::withTrashed()->whereRaw('lower(code) = lower(?)', [$this->code])->exists() => __('Another product has or had the code :code. Choose another one.', ['code' => $this->code]),
                        default => null,
                    },
                    'slug' => $this->slugError($this->slug),
                ]);

                $isChanged = $this->isDirty();
                $this->save();
                $isChanged = (isset($values['variants']) && $this->writeVariants($values['variants'])) || $isChanged;
                $isChanged = (isset($values['translations']) && $this->writeTranslations($values['translations'], $byAi)) || $isChanged;
                $this->unsetRelations();
                self::refuse([
                    ...$this->contradictions(),
                    ...$this->published_at === null ? [] : array_filter($this->missing(), fn (string $field): bool => ! $wasPublic || $this->sold()->isEmpty() || preg_match('/^variants\.\d+\.price$/D', $field) !== 1, ARRAY_FILTER_USE_KEY),
                ]);

                if ($isChanged && ! $isNew) {
                    $this->increment('revision');
                }

                if ($this->published_at !== null) {
                    $this->rememberAddresses();
                }

                Price::record($this);

                return $this;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['revision' => __('Somebody else took one of these codes or addresses just now. Nothing was saved: try again.')]);
        }
    }

    /**
     * Take the product away from the site. Its codes and its prices stay, and restoreAt() brings it back as a draft.
     */
    public function removeAt(int $revision): void
    {
        DB::transaction(function () use ($revision): void {
            RevisionConflict::check('product', $revision, self::query()->lockForUpdate()->find($this->id, ['id', 'revision'])?->revision, 'shop_get_product');
            $this->forceFill(['published_at' => null, 'revision' => $revision + 1])->save();
            $this->delete();
            WaitingPrice::query()->whereIn('variant_id', $this->variants()->select('id'))->delete();
            ChannelChoice::query()->where(['product_id' => $this->id, 'waits' => true])->delete();
            Price::record($this);
        });
    }

    public function restoreAt(int $revision): void
    {
        DB::transaction(function () use ($revision): void {
            RevisionConflict::check('product', $revision, self::onlyTrashed()->lockForUpdate()->find($this->id, ['id', 'revision'])?->revision, 'shop_get_product');
            $this->revision = $revision + 1;
            $this->restore();
        });
    }

    /**
     * Why visitors and channels cannot get the product as it is, by field.
     *
     * @return array<string, string>
     */
    public function missing(): array
    {
        $errors = array_filter([
            'description' => ($this->description ?? '') === '' ? __('A public product needs a description.') : null,
            'pictures' => $this->pictures === [] ? __('A public product needs a picture.') : null,
            'vat_rate' => $this->vat_rate === null ? __('A public product needs its VAT rate.') : null,
        ]);

        foreach ($this->pictures as $index => $picture) {
            if (Media::findBySrc($picture['src']) === null) {
                $errors["pictures.$index.src"] = __('This picture is no longer in the library.');
            }
        }

        foreach ($this->variants as $index => $variant) {
            if ($variant->price === null) {
                $errors["variants.$index.price"] = $variant->waiting === null
                    ? __('The variant :sku has no price. An administrator sets it under Prices.', ['sku' => $variant->sku])
                    : __('The price that an AI agent asked for :sku waits. An administrator confirms it under Prices.', ['sku' => $variant->sku]);
            }
        }

        foreach ($this->translations as $texts) {
            if (($texts->description ?? '') === '') {
                $errors["translations.$texts->language.description"] = __('A public product needs a description in each of its languages.');
            }
        }

        return $errors;
    }

    /**
     * Why a sales channel may refuse the pictures of the product and of its variants, as it would get them: from Media::shareUrl(). They stop nothing here.
     *
     * @see https://developers.facebook.com/docs/commerce-platform/catalog/fields/
     * @see https://support.google.com/merchants/answer/7052112
     *
     * @param  Collection<int, Media>|null  $library  that of library(), for a caller with many products
     * @return list<array{src: string, rule: 'format'|'dimensions'|'bytes', message: string}>
     */
    public function pictureProblems(?Collection $library = null): array
    {
        $problems = [];
        $sources = $this->pictureSources();

        foreach ($library ?? self::library([$this]) as $media) {
            if (! in_array($media->src(), $sources, true)) {
                continue;
            }

            $file = ($media->share ?? []) === [] ? null : $media->share;
            [$width, $height, $bytes] = [$file['width'] ?? $media->width, $file['height'] ?? $media->height, $file['bytes'] ?? $media->size];

            $found = [
                'format' => $file === null && ! in_array($media->mime_type, ['image/jpeg', 'image/png'], true) ? (string) __('It has no copy in JPEG, which Meta and TikTok want. Upload it as a JPEG or a PNG.') : null,
                'dimensions' => min($width, $height) < self::PICTURE_SIDE ? (string) __('Channels get it with :width × :height pixels, and want :side × :side or more.', ['width' => $width, 'height' => $height, 'side' => self::PICTURE_SIDE]) : null,
                'bytes' => $bytes > self::PICTURE_BYTES ? (string) __('The file is larger than the 8 MB that Meta takes.') : null,
            ];

            foreach ($found as $rule => $message) {
                if ($message !== null) {
                    $problems[] = ['src' => $media->src(), 'rule' => $rule, 'message' => $message];
                }
            }
        }

        return $problems;
    }

    /**
     * The images of these products and of their variants, in the order of the library.
     *
     * @param  iterable<self>  $products
     * @return Collection<int, Media>
     */
    public static function library(iterable $products): Collection
    {
        $paths = [];

        foreach ($products as $product) {
            array_push($paths, ...array_map(fn (string $src): string => Str::chopStart($src, '/storage/'), $product->pictureSources()));
        }

        return Media::query()->whereIn('path', array_unique($paths))->orderBy('id')->get();
    }

    /**
     * @return list<string>
     */
    private function pictureSources(): array
    {
        return [...array_column($this->pictures, 'src'), ...$this->variants->pluck('picture')->filter()->values()->all()];
    }

    /**
     * What visitors are asked for its variants at this moment.
     *
     * @return array{from: int, to: int, currency: string|null}|null
     */
    public function priceRange(): ?array
    {
        $amounts = $this->variants->map(fn (Variant $variant): ?int => $variant->amount())->filter()->sort()->values();

        return $amounts->isEmpty() ? null : ['from' => (int) $amounts->first(), 'to' => (int) $amounts->last(), 'currency' => $this->variants->firstWhere('price', '!=', null)?->currency];
    }

    /**
     * What the panel shows above each part of a product: what it is, and what waits for a person in the other parts.
     *
     * @return array<string, mixed>
     */
    public function head(): array
    {
        $this->loadMissing('variants.waiting');

        return [
            ...$this->only(['id', 'title', 'revision']),
            'path' => $this->pathIn(Site::current()->language),
            'published' => $this->published_at !== null,
            'picture' => $this->pictures[0]['src'] ?? null,
            'price' => $this->priceRange(),
            'waiting' => $this->variants->whereNotNull('waiting')->count(),
            'problems' => count(Feed::warnings([$this->id])[$this->id] ?? []),
        ];
    }

    /**
     * As people and agents read it, with the variants.
     *
     * @return array<string, mixed>
     */
    public function shown(): array
    {
        $this->loadMissing(['category', 'translations', 'variants.waiting']);

        return [
            'id' => $this->id,
            ...$this->only(['code', 'slug']),
            'path' => $this->pathIn(Site::current()->language),
            'status' => $this->published_at === null ? 'draft' : 'published',
            ...$this->only(['title', 'title_by_ai', 'description', 'description_by_ai', 'brand', 'condition']),
            'category' => $this->category?->slug,
            'options' => $this->options,
            'details' => (object) $this->details,
            ...$this->only(['pictures', 'vat_rate', 'manufacturer', 'responsible_person', 'warnings', 'withdrawal']),
            'translations' => (object) $this->translations->mapWithKeys(fn (Translation $texts): array => [$texts->language => $texts->shown()])->all(),
            'variants' => $this->variants->map(fn (Variant $variant): array => $variant->shown())->all(),
            'picture_problems' => $this->pictureProblems(),
            'revision' => $this->revision,
        ];
    }

    /**
     * The title, the description and who wrote them, and the slug of a new row from its title.
     *
     * @template T of self|Translation
     *
     * @param  T  $row
     * @param  array<string, mixed>  $values
     * @return T
     */
    private function fillTexts(self|Translation $row, array $values, bool $byAi): self|Translation
    {
        foreach (['title', 'description'] as $name) {
            if (array_key_exists($name, $values) && $values[$name] !== $row->{$name}) {
                $row->fill([$name => $values[$name], "{$name}_by_ai" => $byAi && $values[$name] !== null]);
            }

            // Only the panel sends it: a person who had an AI write the text says so.
            if (isset($values["{$name}_by_ai"])) {
                $row->fill(["{$name}_by_ai" => $values["{$name}_by_ai"] && ($row->{$name} ?? '') !== '']);
            }
        }

        $row->slug = $values['slug'] ?? $row->slug ?? rtrim(substr(Str::slug((string) $row->title), 0, 150), '-');

        return $row;
    }

    private function slugError(string $slug, string $language = ''): ?string
    {
        $isTaken = $language === ''
            ? self::withTrashed()->where('slug', $slug)->whereKeyNot($this->id ?? 0)->exists()
            : Translation::query()->where('language', $language)->where('slug', $slug)->where('product_id', '!=', $this->id ?? 0)->exists();

        return match (true) {
            $slug === '' => (string) __('Write the name for addresses, such as "winter-coat".'),
            $isTaken => (string) __('Another product, maybe a deleted one, has ":slug" in its address. Choose another one.', ['slug' => $slug]),
            default => null,
        };
    }

    /**
     * Remember the addresses at which visitors know the product from now on, whatever happens to it before they change. Each is taken from
     * the product that had it before: only a public one does that, so a draft breaks no address.
     */
    private function rememberAddresses(): void
    {
        $slugs = ['' => $this->slug, ...$this->translations->pluck('slug', 'language')->all()];

        OldAddress::query()->upsert(
            array_map(fn (string $language, string $slug): array => ['language' => $language, 'slug' => $slug, 'product_id' => $this->id], array_keys($slugs), $slugs),
            ['language', 'slug'],
            ['product_id'],
        );
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function writeVariants(array $rows): bool
    {
        // An agent sends only some of them, so its caller cannot count.
        self::refuse(['variants' => count($rows) > self::VARIANTS ? __('A product has at most :count variants. Make another product of the others.', ['count' => self::VARIANTS]) : null]);
        $codes = array_column($rows, 'sku');
        $marks = implode(', ', array_fill(0, count($codes), 'lower(?)'));
        $used = Variant::withTrashed()->whereRaw("lower(sku) in ($marks)", $codes)->get()->keyBy(fn (Variant $variant): string => strtolower($variant->sku));
        $errors = [];

        foreach ($codes as $index => $sku) {
            $other = $used->get(strtolower($sku));
            $errors["variants.$index.sku"] = $other === null || ($other->product_id === $this->id && $other->sku === $sku)
                ? null
                : __('The code :sku was already used, and a code is never used again. Choose another one.', ['sku' => $other->sku]);
        }

        foreach ($rows as $index => $row) {
            $stock = $used->get(strtolower($row['sku']))->stock ?? null;

            if (isset($row['stock'], $row['stock_was']) && ! in_array($stock, [null, $row['stock_was'], $row['stock']], true)) {
                $errors["variants.$index.stock"] = __('The stock went from :before to :now while you were writing. Look at it and save again.', ['before' => $row['stock_was'], 'now' => $stock]);
            }
        }

        self::refuse($errors);
        $isChanged = false;

        foreach ($rows as $position => $row) {
            $variant = $used->get(strtolower($row['sku'])) ?? (new Variant)->forceFill(['product_id' => $this->id]);
            $variant->fill([...Arr::only($row, Variant::FIELDS), 'position' => $position])->forceFill(['deleted_at' => null]);
            $isChanged = $isChanged || $variant->isDirty();
            $variant->save();
        }

        foreach (Variant::query()->where('product_id', $this->id)->whereNotIn('sku', $codes)->get() as $variant) {
            $variant->delete();
            WaitingPrice::query()->whereKey($variant->id)->delete();
            $isChanged = true;
        }

        return $isChanged;
    }

    /**
     * @param  array<string, array<string, mixed>|null>  $all  by language
     */
    private function writeTranslations(array $all, bool $byAi): bool
    {
        $isChanged = false;
        $errors = [];

        foreach ($all as $language => $values) {
            $texts = Translation::query()->firstWhere(['product_id' => $this->id, 'language' => $language]);

            if ($values === null) {
                if ($texts !== null) {
                    $texts->delete();
                    $isChanged = true;
                }

                continue;
            }

            $texts ??= (new Translation(['language' => $language]))->forceFill(['product_id' => $this->id]);

            if (isset($values['words'])) {
                $values['words'] = array_filter($values['words'], fn (?string $word): bool => $word !== null && $word !== '');
            }

            $this->fillTexts($texts, $values, $byAi)->fill(Arr::only($values, ['warnings', 'words']));

            if (($texts->title ?? '') === '') {
                $errors["translations.$language.title"] = __('Write the title in this language.');
            } elseif (($error = $this->slugError($texts->slug, $language)) !== null) {
                $errors["translations.$language.slug"] = $error;
            } else {
                $isChanged = $isChanged || $texts->isDirty();
                $texts->save();
            }
        }

        self::refuse($errors);

        return $isChanged;
    }

    /**
     * What does not fit together, also in a draft.
     *
     * @return array<string, string>
     */
    private function contradictions(): array
    {
        $errors = [];
        $seen = [];

        foreach ($this->variants as $index => $variant) {
            $options = mb_strtolower((string) json_encode($variant->options, JSON_UNESCAPED_UNICODE));

            if (count($variant->options) !== count($this->options)) {
                $errors["variants.$index.options"] = __('The variant :sku needs one value for each option of the product.', ['sku' => $variant->sku]);
            } elseif (isset($seen[$options])) {
                $errors["variants.$index.options"] = __('The variants :first and :second have the same options, so nobody could choose between them.', ['first' => $seen[$options], 'second' => $variant->sku]);
            }

            if ($variant->when_sold_out !== 'stop' && $variant->available_on === null) {
                $errors["variants.$index.available_on"] = __('Say on which day it can be sent.');
            }

            if (($variant->measure === null) !== ($variant->measure_unit === null)) {
                $errors["variants.$index.measure"] = __('Write how much is in it, and in which unit.');
            }

            $seen[$options] = $variant->sku;
        }

        return $errors;
    }

    /**
     * @param  array<string, array<mixed>|string|null>  $errors
     *
     * @throws ValidationException
     */
    private static function refuse(array $errors): void
    {
        if (($errors = array_filter($errors, fn (array|string|null $error): bool => $error !== null)) !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}
