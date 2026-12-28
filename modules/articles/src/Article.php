<?php

namespace Narvi\Articles;

use App\Models\Page;
use App\RevisionConflict;
use App\Site;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * What a page has more when it is an article. The page keeps its path, its history, its trash and its languages.
 *
 * Whoever writes one checks the values with rules() and calls write(). The days are those that people wrote: "updated_at" is of
 * the machine, and no visitor sees it.
 *
 * @property int $page_id
 * @property int|null $author_id
 * @property string|null $published_on as YYYY-MM-DD
 * @property string|null $updated_on as YYYY-MM-DD, the last day the content changed, as somebody said
 * @property int|null $reviewer_id
 * @property string|null $reviewed_on as YYYY-MM-DD
 * @property list<array{title: string, url: string}> $sources
 * @property 'default'|'custom' $template whether the page is inside the template of the site for articles, or holds everything itself. Not the "layout" of the page
 * @property int $revision goes up by one with each change of these fields, and not with one of the page
 * @property-read Page $page
 * @property-read Author|null $author
 * @property-read Author|null $reviewer
 */
#[Table(key: 'page_id', incrementing: false)]
#[Fillable(['author_id', 'published_on', 'updated_on', 'reviewer_id', 'reviewed_on', 'sources', 'template'])]
class Article extends Model
{
    /** 2026-01-01, in seconds: see write(). */
    private const int EPOCH = 1767225600;

    /** The day of publication in SQL, as publishedOn() gives it. */
    public const string DAY = 'coalesce(articles.published_on, (select pages.published_at::date from pages where pages.id = articles.page_id))';

    /** @var array<string, mixed> */
    protected $attributes = ['author_id' => null, 'published_on' => null, 'updated_on' => null, 'reviewer_id' => null, 'reviewed_on' => null, 'sources' => '[]', 'template' => 'custom', 'revision' => 0];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['sources' => 'array'];
    }

    /**
     * @return BelongsTo<Page, $this>
     */
    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class);
    }

    /**
     * @return BelongsTo<Author, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Author::class);
    }

    /**
     * @return BelongsTo<Author, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(Author::class);
    }

    /**
     * @return BelongsToMany<Category, $this>
     */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'article_category_page', 'page_id', 'category_id')->orderBy('name')->orderBy('id');
    }

    /**
     * That of its public page when nothing filled it: the page may have been published while the module was off.
     *
     * @return Attribute<string|null, string|null>
     */
    protected function publishedOn(): Attribute
    {
        return Attribute::get(function (?string $day): ?string {
            /** @var Page|null $page none while it is in the trash */
            $page = $day === null ? $this->getRelationValue('page') : null;

            return $day ?? $page?->published_at?->toDateString();
        });
    }

    /**
     * Those whose page visitors can open.
     *
     * @return Builder<self>
     */
    public static function public(): Builder
    {
        return self::query()->whereHas('page', fn (Builder $page) => $page->whereNotNull('published_at'));
    }

    /**
     * Of these, those in a language of the site.
     *
     * @return Builder<self>
     */
    public static function publicIn(string $language): Builder
    {
        return self::public()->whereHas('page', fn (Builder $page) => $page->where('language', $language === Site::current()->language ? null : $language));
    }

    /**
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        $text = ['bail', 'required', 'string', 'regex:/^\P{Cc}*$/Du'];
        // Tomorrow, because it may have begun already where the site is written.
        $day = ['bail', 'nullable', 'date_format:Y-m-d', 'before_or_equal:tomorrow'];
        $author = ['bail', 'nullable', 'integer:strict', 'exists:article_authors,id'];

        return [
            'author_id' => $author,
            'published_on' => $day,
            'updated_on' => $day,
            'reviewer_id' => $author,
            'reviewed_on' => $day,
            'sources' => ['array', 'list', 'max:50'],
            'sources.*' => ['array:title,url'],
            'sources.*.title' => [...$text, 'max:255'],
            'sources.*.url' => [...$text, 'regex:/^\S*$/Du', 'max:2048', 'url:http,https'],
            'template' => ['sometimes', 'required', 'in:default,custom'],
            'categories' => ['array', 'list', 'max:20'],
            'categories.*' => ['bail', 'integer:strict', 'distinct', 'exists:article_categories,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            ...array_fill_keys(['published_on.before_or_equal', 'updated_on.before_or_equal', 'reviewed_on.before_or_equal'], __('This day has not come yet.')),
            ...array_fill_keys(['author_id.exists', 'reviewer_id.exists'], __('No author has this id.')),
            'categories.*.exists' => __('No category has this id.'),
        ];
    }

    /**
     * Store the fields of a page, which becomes an article with the first of them. What is left out stays.
     *
     * @param  array<string, mixed>  $values  by the names of rules()
     * @param  int  $revision  the one the change is based on, 0 for a page that is not an article
     *
     * @throws ValidationException also when two of the fields do not fit together
     */
    public static function write(Page $page, array $values, int $revision, bool $dryRun = false): self
    {
        return DB::transaction(function () use ($page, $values, $revision, $dryRun): self {
            // The page and not the article, which may not be there yet.
            // In the dry run of a new article there is none.
            $stored = $page->exists ? Page::query()->lockForUpdate()->find($page->id, ['id']) : $page;
            $article = self::query()->find($page->id) ?? (new self)->forceFill(['page_id' => $page->id]);
            RevisionConflict::check('article', $revision, $stored === null ? null : $article->revision, 'list_articles');

            $article->fill($values);
            // Stored, so that hiding the page and showing it again leaves the day.
            $article->published_on = $article->published_on;
            $article->refuseContradictions();

            /** @var list<int> $before */
            $before = $article->categories()->pluck('article_categories.id')->all();
            /** @var list<int> $after */
            $after = $values['categories'] ?? $before;

            if (! $article->exists) {
                // "Not an article" deletes the row, and a change based on that one must not fit the next: so not 1, but the seconds of a
                // clock that started in 2026.
                $article->revision = now()->getTimestamp() - self::EPOCH;
            } elseif ($article->isDirty() || array_diff($before, $after) !== [] || array_diff($after, $before) !== []) {
                $article->revision++;
            }

            if (! $dryRun) {
                $article->save();
                $article->categories()->sync($after);
            }

            return $article->setRelation('categories', Category::query()->whereKey($after)->orderBy('name')->orderBy('id')->get());
        });
    }

    /**
     * @throws ValidationException
     */
    private function refuseContradictions(): void
    {
        $errors = array_filter([
            'updated_on' => match (true) {
                $this->updated_on === null => null,
                $this->published_on === null => __('Say first when the article was published.'),
                $this->updated_on < $this->published_on => __('The content cannot have changed before the article was published.'),
                default => null,
            },
            'reviewer_id' => match (true) {
                $this->reviewer_id === null && $this->reviewed_on !== null => __('Say who reviewed the article on that day.'),
                $this->reviewer_id !== null && $this->reviewer_id === $this->author_id => __('The author cannot review their own article.'),
                default => null,
            },
            'reviewed_on' => $this->reviewer_id !== null && $this->reviewed_on === null ? __('Say on which day the article was reviewed.') : null,
        ]);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * An article that becomes public without a day gets that of today, once: hiding the page and showing it again does not make
     * it look new. Nor when it became public while the module was off, and then the day is stored when the page is hidden.
     */
    public static function fillPublishedOn(Page $page): void
    {
        $day = $page->published_at ?? $page->getOriginal('published_at');

        if ($day !== null && ($page->wasRecentlyCreated || $page->wasChanged('published_at'))) {
            // Without a new revision: whoever has the fields open saves the same day.
            self::query()->whereKey($page->id)->whereNull('published_on')->update(['published_on' => $day->toDateString()]);
        }
    }

    /**
     * The translation of an article is an article too, by the same author. Its days are its own, and nobody has reviewed it.
     * A page that is only tied to a group, as save_page does it, names no original: the first article of the group is.
     */
    public static function continueIn(Page $page): void
    {
        $original = self::originalOf($page);

        if ($original !== null) {
            self::write($page, [...$original->only(['author_id', 'sources', 'template']), 'categories' => $original->categories()->pluck('article_categories.id')->all()], 0);
        }
    }

    /**
     * Those of these pages that are inside the template of the site for articles, also one that is not stored yet and that continueIn() makes an article.
     *
     * @param  array<int, Page>  $pages
     * @return array<int, Page> by the same keys
     */
    public static function inTemplate(array $pages): array
    {
        $inside = self::query()->whereKey(array_filter(array_column($pages, 'id')))->where('template', 'default')->pluck('page_id', 'page_id');

        return array_filter($pages, fn (Page $page): bool => $page->exists ? isset($inside[$page->id]) : self::originalOf($page)?->template === 'default');
    }

    private static function originalOf(Page $page): ?self
    {
        return match (true) {
            $page->translatedFrom !== null => self::query()->find($page->translatedFrom->id),
            $page->translation_group === null => null,
            default => self::query()
                ->whereHas('page', fn (Builder $other) => $other->whereKeyNot($page->id)->where(fn (Builder $group) => $group
                    ->where('translation_group', $page->translation_group)
                    ->orWhereRaw('id::text = ?', [$page->translation_group])))
                ->orderBy('page_id')
                ->first(),
        };
    }

    /**
     * As people and agents read it.
     *
     * @return array<string, mixed>
     */
    public function shown(): array
    {
        return [
            ...$this->only(['page_id', 'author_id', 'published_on', 'updated_on', 'reviewer_id', 'reviewed_on', 'sources', 'template']),
            'categories' => $this->categories->pluck('id')->all(),
            'revision' => $this->revision,
        ];
    }
}
