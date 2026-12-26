<?php

namespace Narvi\Shop;

use App\RevisionConflict;
use App\Site;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Whoever writes one completes the values with withSlug(), checks them with rules() and calls saveAt().
 *
 * @property int $id
 * @property string $name
 * @property string $slug the name in an address, the same in every language
 * @property array<string, string> $names in the other languages of the site
 * @property string|null $google_category the number or the full path of the category in the list of Google
 * @property int $revision
 * @property-read int|null $products_count
 */
#[Table('shop_categories')]
#[Fillable(['name', 'slug', 'names', 'google_category'])]
class Category extends Model
{
    /** @var array<string, mixed> */
    protected $attributes = ['names' => '[]', 'google_category' => null, 'revision' => 1];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['names' => 'array'];
    }

    /**
     * @return HasMany<Product, $this>
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public static function rules(?self $category = null): array
    {
        return [
            'name' => ['bail', 'required', 'string', 'regex:/^\P{Cc}*$/Du', 'max:255'],
            'slug' => ['bail', 'required', 'string', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/D', 'max:255', Rule::unique('shop_categories')->ignore($category)],
            'names' => ['array:'.implode(',', self::otherLanguages())],
            'names.*' => ['bail', 'nullable', 'string', 'regex:/^\P{Cc}*$/Du', 'max:255'],
            'google_category' => ['bail', 'nullable', 'string', 'regex:/^\P{Cc}*$/Du', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'slug.required' => __('Write the name for addresses, such as "winter-coats".'),
            'slug.regex' => __('The name for addresses holds only lowercase letters, digits and hyphens, such as "winter-coats".'),
            'slug.unique' => __('Another category has this name in its address.'),
        ];
    }

    /**
     * A new category without a slug gets it from its name. A later change of the name leaves it, or addresses would break.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public static function withSlug(array $values): array
    {
        return is_string($values['name'] ?? null) && ($values['slug'] ?? null) === null
            ? [...$values, 'slug' => Str::limit(Str::slug(mb_scrub($values['name'])), 255, '')]
            : $values;
    }

    /**
     * @return list<string> the languages of the site beside its own
     */
    public static function otherLanguages(): array
    {
        return array_map(strval(...), array_keys((array) Site::current()->languages));
    }

    /**
     * Its page is there while a public product in this language is in it.
     */
    public function pathIn(string $language): string
    {
        return ($language === Site::current()->language ? '' : '/'.strtolower($language))."/products/category/$this->slug";
    }

    public function nameIn(string $language): string
    {
        return $this->names[$language] ?? $this->name;
    }

    /**
     * @param  int|null  $revision  the one the change is based on, null for a new row
     *
     * @throws RevisionConflict
     */
    public function saveAt(?int $revision): void
    {
        DB::transaction(function () use ($revision): void {
            $this->names = array_filter($this->names, fn (?string $name): bool => $name !== null);

            if ($this->exists) {
                RevisionConflict::check('category', (int) $revision, self::query()->lockForUpdate()->find($this->id, ['id', 'revision'])?->revision, 'shop_list_products');
                $this->revision = (int) $revision + ($this->isDirty() ? 1 : 0);
            }

            $this->save();
        });
    }
}
