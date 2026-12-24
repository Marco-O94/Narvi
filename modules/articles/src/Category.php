<?php

namespace Narvi\Articles;

use App\Site;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Whoever writes one completes the values with withSlug(), checks them with rules() and calls saveAt().
 *
 * @property int $id
 * @property string $name
 * @property string $slug the name in an address
 * @property int $revision
 * @property-read int|null $articles_count
 */
#[Table('article_categories')]
#[Fillable(['name', 'slug'])]
class Category extends Model
{
    use KeepsRevision;

    private const string SUBJECT = 'category';

    private const string READER = 'list_article_categories';

    /** @var array<string, mixed> */
    protected $attributes = ['revision' => 1];

    /**
     * @return BelongsToMany<Article, $this>
     */
    public function articles(): BelongsToMany
    {
        return $this->belongsToMany(Article::class, 'article_category_page', 'category_id', 'page_id')->whereHas('page');
    }

    /**
     * @return array<string, list<mixed>>
     */
    public static function rules(?self $category = null): array
    {
        return [
            'name' => ['bail', 'required', 'string', 'regex:/^\P{Cc}*$/Du', 'max:255'],
            'slug' => ['bail', 'required', 'string', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/D', 'max:255', Rule::unique('article_categories')->ignore($category)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'slug.required' => 'Write the name for addresses, such as "travel-tips".',
            'slug.regex' => 'The name for addresses holds only lowercase letters, digits and hyphens, such as "travel-tips".',
            'slug.unique' => 'Another category has this name in its address.',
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
     * The page with its articles in a language. See PublicController.
     */
    public function pathIn(string $language): string
    {
        return self::start($language)."/articles/category/$this->slug";
    }

    /**
     * What the addresses of the module in a language begin with: nothing in that of the site.
     */
    public static function start(string $language): string
    {
        return $language === Site::current()->language ? '' : '/'.strtolower($language);
    }

    public function isPublic(): bool
    {
        return $this->articles()->whereIn('articles.page_id', Article::public()->select('page_id'))->exists();
    }

    /**
     * @return array{id: int, name: string, slug: string, revision: int}
     */
    public function shown(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'slug' => $this->slug, 'revision' => $this->revision];
    }
}
