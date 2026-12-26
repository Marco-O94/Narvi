<?php

namespace Narvi\Articles;

use App\Models\Page;
use App\Rules\LibraryImage;
use App\Site;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\Rule;

/**
 * Who signs an article: a real person, or the organization when nobody does. Not a user of the panel.
 *
 * Whoever writes one checks the values with rules(), calls write() and then saveAt().
 *
 * @property int $id
 * @property string $kind one of KINDS
 * @property string $name
 * @property string|null $role
 * @property string|null $about what they know, in a few sentences
 * @property list<string> $qualifications
 * @property list<string> $subjects
 * @property string|null $picture the address of an image of the media library
 * @property list<string> $profiles their public pages on other sites
 * @property int|null $page_id the page of the site about them
 * @property int $revision
 * @property-read Page|null $page
 */
#[Table('article_authors')]
#[Fillable(['kind', 'name', 'role', 'about', 'qualifications', 'subjects', 'picture', 'profiles', 'page_id'])]
class Author extends Model
{
    use KeepsRevision;

    public const array KINDS = ['person', 'organization'];

    private const string SUBJECT = 'author';

    private const string READER = 'list_article_authors';

    /** @var array<string, mixed> */
    protected $attributes = ['kind' => 'person', 'role' => null, 'about' => null, 'picture' => null, 'page_id' => null, 'qualifications' => '[]', 'subjects' => '[]', 'profiles' => '[]', 'revision' => 1];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['qualifications' => 'array', 'subjects' => 'array', 'profiles' => 'array'];
    }

    /**
     * @return BelongsTo<Page, $this>
     */
    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        // PostgreSQL refuses NUL characters and text that is not UTF-8, which does not match a pattern with /u.
        $text = ['bail', 'nullable', 'string', 'regex:/^\P{Cc}*$/Du', 'max:255'];
        $item = ['bail', 'required', 'string', 'regex:/^\P{Cc}*$/Du', 'max:255', 'distinct'];

        return [
            'kind' => [Rule::in(self::KINDS)],
            'name' => ['required', ...$text],
            'role' => $text,
            'about' => ['bail', 'nullable', 'string', 'regex:/^[^\x00]*$/Du', 'max:2000'],
            'qualifications' => ['array', 'list', 'max:20'],
            'qualifications.*' => $item,
            'subjects' => ['array', 'list', 'max:20'],
            'subjects.*' => $item,
            'picture' => ['nullable', new LibraryImage],
            'profiles' => ['array', 'list', 'max:20'],
            'profiles.*' => [...$item, 'regex:/^\S*$/Du', 'url:https'],
            'page' => [...$text, Rule::exists('pages', 'path')->withoutTrashed()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return ['page.exists' => __('No page has this path.'), 'profiles.*.url' => __('Each address must start with https://.')];
    }

    /**
     * @param  array<string, mixed>  $values  by the names of rules(). What is left out stays
     */
    public function write(array $values): self
    {
        if (array_key_exists('page', $values)) {
            // The form and the tool show no page while it is in the trash. To send that back is not to remove it.
            $values['page_id'] = $values['page'] === null ? Page::onlyTrashed()->whereKey($this->page_id)->value('id') : Page::query()->where('path', $values['page'])->value('id');
        }

        return $this->fill($values);
    }

    /**
     * The articles that name them, as author or as reviewer.
     *
     * @return Builder<Article>
     */
    public function articles(): Builder
    {
        return Article::query()->whereHas('page')->where(fn (Builder $query) => $query->where('author_id', $this->id)->orWhere('reviewer_id', $this->id));
    }

    /**
     * The same, counted for each author of a list, as "articles_count".
     *
     * @return Builder<self>
     */
    public static function withArticlesCount(): Builder
    {
        return self::query()->select('article_authors.*')->selectSub(
            Article::query()->whereHas('page')->where(fn (Builder $query) => $query->whereColumn('author_id', 'article_authors.id')->orWhereColumn('reviewer_id', 'article_authors.id'))->selectRaw('count(*)'),
            'articles_count',
        );
    }

    /**
     * Those that this page of the site is about, also when it is a translation of the page that the author names.
     *
     * @return Collection<int, self>
     */
    public static function about(Page $page): Collection
    {
        return self::query()->whereIn('page_id', [$page->id, ...array_column($page->versions(Site::current()), 'id')])->orderBy('name')->orderBy('id')->limit(50)->get();
    }

    /**
     * The public pages about them, by language.
     *
     * @return array<string, string>
     */
    public function paths(): array
    {
        return self::pathsOf($this->page);
    }

    /**
     * The public versions of a page, itself included, by language.
     *
     * @return array<string, string>
     */
    public static function pathsOf(?Page $page): array
    {
        $site = Site::current();

        return $page === null ? [] : array_column(array_filter([
            ['language' => $page->language ?? $site->language, 'path' => $page->path, 'published' => $page->published_at !== null],
            ...$page->versions($site),
        ], fn (array $version): bool => $version['published']), 'path', 'language');
    }

    /**
     * Where a visitor who reads this language finds the page about them. Null when no version is public.
     */
    public function pathIn(string $language): ?string
    {
        return $this->paths()[$language] ?? array_first($this->paths());
    }

    /**
     * Whether visitors can meet what is written here: in a public article, or on the public page about them.
     */
    public function isPublic(): bool
    {
        return $this->paths() !== [] || $this->articles()->whereIn('page_id', Article::public()->select('page_id'))->exists();
    }

    /**
     * As people and agents read it, with the path of the page. Null for one that was deleted.
     *
     * @return array<string, mixed>
     */
    public function shown(): array
    {
        return [...$this->only(['id', 'kind', 'name', 'role', 'about', 'qualifications', 'subjects', 'picture', 'profiles']), 'page' => $this->page?->path, 'revision' => $this->revision];
    }
}
