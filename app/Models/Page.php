<?php

namespace App\Models;

use App\RevisionConflict;
use App\Rules\PagePath;
use App\Site;
use App\Theme;
use Database\Factories\PageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Narvi\Core\Blocks\Violation;
use Narvi\Core\Pages\PageValidator;
use stdClass;

/**
 * A page of the public site.
 *
 * Every writer checks "blocks" with blockViolations() and "path" with App\Rules\PagePath, stores what
 * Narvi\Core\Pages\PageValidator::inSections() gives, and first compares the revision its change is based on with
 * App\RevisionConflict.
 *
 * @property int $id
 * @property string $path
 * @property string $title
 * @property string|null $seo_title in place of the title and the name of the site, for search engines and shared links
 * @property string|null $description
 * @property string|null $share_image the address of an image of the media library, for links to the page on social networks
 * @property bool $noindex asks search engines to leave the page out
 * @property string $layout one of LAYOUTS
 * @property string $appearance one of APPEARANCES
 * @property stdClass|null $theme choices of schemas/theme.json in place of those of the site, only with the layout "blank". Read it with look()
 * @property list<stdClass> $blocks
 * @property string|null $language one of the other languages of the site, null for that of the site
 * @property string|null $translation_group ties the versions of a page in different languages. Read it with group(), and change it with tie()
 * @property Carbon|null $published_at null means draft
 * @property int $revision goes up by one with each change
 * @property Carbon|null $deleted_at when it went to the trash. Its path is free for another page
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Proposal|null $proposal the version that waits for a person
 */
#[Fillable(['path', 'title', 'seo_title', 'description', 'share_image', 'noindex', 'layout', 'appearance', 'theme', 'blocks', 'published_at', 'language', 'translation_group'])]
class Page extends Model
{
    /** @use HasFactory<PageFactory> */
    use HasFactory, Prunable, SoftDeletes;

    /** How long a page stays in the trash. */
    public const int TRASH_DAYS = 30;

    /** What is around the blocks: the header and the footer of the site, or nothing. */
    public const array LAYOUTS = ['template', 'blank'];

    /** Its colours: those that the device of the visitor asks for, or always the same. */
    public const array APPEARANCES = ['auto', 'light', 'dark'];

    /** What names the group of a page: its own id until it is tied to another one, so that a translation does not change the first page. */
    private const string GROUP = 'coalesce(translation_group, id::text)';

    /** The page that this one was copied from by translation(), for what a module copies when it is created. Not stored. */
    public ?self $translatedFrom = null;

    /** @var array<string, mixed> */
    protected $attributes = ['revision' => 1, 'noindex' => false, 'layout' => 'template', 'appearance' => 'auto', 'blocks' => '[]'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            // Not "array": it would turn the empty props {} into [], which no block accepts.
            'blocks' => 'object',
            'theme' => 'object',
            'published_at' => 'datetime',
            'noindex' => 'boolean',
        ];
    }

    /**
     * @return HasOne<Proposal, $this>
     */
    public function proposal(): HasOne
    {
        return $this->hasOne(Proposal::class);
    }

    /**
     * The language of the site is stored as null, so that a page without one follows when it changes.
     *
     * @return Attribute<string|null, string|null>
     */
    protected function language(): Attribute
    {
        return Attribute::set(fn (?string $language): ?string => $language === null || $language === Site::current()->language ? null : $language);
    }

    public function group(): string
    {
        return $this->translation_group ?? (string) $this->id;
    }

    /**
     * Each page once, however many languages it is in: its version in the language of the site, or the first of the others. With what is so in any
     * of them, "version_ids" with all of them, "words" to search and "in_languages", where the language of the site is an empty text.
     *
     * @return Builder<self>
     */
    public static function once(): Builder
    {
        $order = 'order by language nulls first, id';
        $groups = self::query()->groupByRaw(self::GROUP)->selectRaw(<<<SQL
            (array_agg(id $order))[1] as lead_id,
            json_agg(id $order) as version_ids,
            string_agg(title || chr(10) || path, chr(10)) as words,
            array_agg(coalesce(language, '')) as in_languages,
            bool_or(published_at is null) as has_draft,
            bool_or(published_at is not null) as has_public,
            bool_or(exists (select from proposals where proposals.page_id = pages.id)) as has_proposal
            SQL);

        return self::query()->joinSub($groups, 'versions', 'versions.lead_id', '=', 'pages.id')->withCasts(['version_ids' => 'array']);
    }

    /**
     * The other versions of each of these pages, drafts included.
     *
     * @param  array<int, string>  $groups  the group() of each, by its id
     * @return array<int, list<array{id: int, title: string, path: string, language: string, published: bool}>> by the id of the page
     */
    public static function versionsOf(array $groups, Site $site): array
    {
        // Most sites have one language, and need no query.
        $versions = (array) $site->languages === [] ? collect() : self::query()
            ->select(['id', 'title', 'path', 'language', 'published_at', 'translation_group'])
            ->whereIn(DB::raw(self::GROUP), array_values(array_unique($groups)))
            ->orderByRaw('language nulls first')
            ->get()
            ->groupBy(fn (self $page): string => $page->group());

        return collect($groups)->map(fn (string $group, int $id): array => array_values(($versions[$group] ?? collect())
            ->reject(fn (self $page): bool => $page->id === $id)
            ->map(fn (self $page): array => [
                'id' => $page->id,
                'title' => $page->title,
                'path' => $page->path,
                'language' => $page->language ?? $site->language,
                'published' => $page->published_at !== null,
            ])
            ->all()))->all();
    }

    /**
     * @return list<array{id: int, title: string, path: string, language: string, published: bool}>
     */
    public function versions(Site $site): array
    {
        return self::versionsOf([$this->id => $this->group()], $site)[$this->id];
    }

    /**
     * Where visitors find each version of this page, itself included when it is public.
     *
     * @return array<string, string> the paths, by language
     */
    public function publicPaths(Site $site): array
    {
        $own = ['path' => $this->path, 'language' => $this->language ?? $site->language, 'published' => $this->published_at !== null];

        return array_column(array_filter([$own, ...$this->versions($site)], fn (array $version): bool => $version['published']), 'path', 'language');
    }

    /**
     * Where visitors find the version of each of these pages in a language of the site.
     *
     * @param  list<string>  $paths
     * @return array<string, string|null> by path, without those that no page has. Null when there is no public version
     */
    public static function pathsIn(array $paths, string $language): array
    {
        return self::query()
            ->leftJoin('pages as versions', fn (JoinClause $join) => $join
                ->whereRaw('coalesce(versions.translation_group, versions.id::text) = coalesce(pages.translation_group, pages.id::text)')
                ->where('versions.language', $language === Site::current()->language ? null : $language)
                ->whereNotNull('versions.published_at')
                ->whereNull('versions.deleted_at'))
            ->whereIn('pages.path', $paths)
            ->selectRaw('pages.path as source, versions.path as target')
            ->pluck('target', 'source')
            ->all();
    }

    /**
     * Where visitors find the home page of each language: the public versions of the page at "/".
     *
     * @return array<string, string> the paths, by language
     */
    public static function homePaths(Site $site): array
    {
        // Without the blocks: every page with the change of language asks this.
        return self::query()->select(['id', 'path', 'language', 'published_at', 'translation_group'])->firstWhere('path', '/')?->publicPaths($site) ?? [];
    }

    /**
     * Where search engines find each version of this page, itself included, by language. Empty when it is the only one they may list.
     *
     * @return array<string, string> the paths, with "x-default" for a visitor of another language
     */
    public function alternates(Site $site): array
    {
        $isListed = $this->exists && $this->published_at !== null && ! $this->noindex && ! $site->discourage_search && (array) $site->languages !== [];

        return ! $isListed ? [] : self::hreflang(self::query()
            ->whereRaw(self::GROUP.' = ?', [$this->group()])
            ->whereNotNull('published_at')
            ->where('noindex', false)
            ->orderBy('id')
            ->get(['path', 'language'])
            ->mapWithKeys(fn (self $page): array => [$page->language ?? $site->language => $page->path])
            ->all(), $site->language);
    }

    /**
     * @param  array<string, string>  $paths  of the versions that search engines may list, by language
     * @param  string  $default  the language of the site
     * @return array<string, string>
     */
    public static function hreflang(array $paths, string $default): array
    {
        return count($paths) < 2 ? [] : [...$paths, 'x-default' => $paths[$default] ?? array_first($paths)];
    }

    /**
     * Make this page the version of another one in its own language, or with null a page on its own. Stored with save().
     */
    public function tie(?self $page): void
    {
        $this->translation_group = match (true) {
            $page !== null => $page->group() === $this->group() ? $this->translation_group : $page->group(),
            // The others would come back with the id of this page: the group is theirs now.
            $this->exists && self::withTrashed()->where('translation_group', (string) $this->id)->exists() => (string) Str::uuid(),
            default => null,
        };
    }

    /**
     * Give the page a language and tie it to the one at a path, as the panel and save_page of the MCP server send them. Stored with save().
     *
     * @param  array<string, mixed>  $values  "language" and "translation_of", each only when it is sent
     * @return array<string, string> why not, by name
     */
    public function placeInGroup(array $values): array
    {
        if (array_key_exists('language', $values)) {
            $this->language = $values['language'];
        }

        if (array_key_exists('translation_of', $values)) {
            $path = $values['translation_of'];
            $other = $path === null ? null : self::query()->firstWhere('path', $path);

            if ($path !== null && ($other === null || $other->is($this))) {
                return ['translation_of' => __('No other page is at this path.')];
            }

            $this->tie($other);
        }

        $violations = $values === [] ? [] : $this->languageViolations();

        return $violations === [] ? [] : ['language' => $violations[0]->message];
    }

    /**
     * A draft that starts as a copy of this page, tied to it, for a person to translate. Not stored yet.
     */
    public function translation(string $language): self
    {
        $copy = new self(['language' => $language, ...$this->only(['path', 'title', 'seo_title', 'description', 'share_image', 'noindex', 'layout', 'appearance', 'theme', 'blocks'])]);
        $copy->tie($this);
        $copy->path = $copy->usualPath();
        $copy->translatedFrom = $this;

        return $copy;
    }

    /**
     * The path to propose for this page by its language: at the root in that of the site, and under the tag of any other, such as /en/about.
     * Only a convention: any other path works too. usualPath() of resources/js/lib/language.ts proposes the same in the builder. A path that
     * another page has is proposed too: the save refuses it with the reason, and a person or an agent chooses another.
     */
    public function usualPath(): string
    {
        $first = explode('/', $this->path)[1];
        $path = in_array($first, array_map(strtolower(...), Site::current()->allLanguages()), true) ? substr($this->path, strlen("/$first")) : $this->path;
        $path = rtrim(($this->language === null ? '' : '/'.strtolower($this->language)).substr($path, 0, 200), '/');

        return $path === '' ? '/' : $path;
    }

    /**
     * An id too large for the column is an unknown page, not a database error.
     */
    public function resolveRouteBinding($value, $field = null): ?Model
    {
        return filter_var($value, FILTER_VALIDATE_INT) === false ? null : parent::resolveRouteBinding($value, $field);
    }

    public function originalIsEquivalent($key): bool
    {
        return parent::originalIsEquivalent($key)
            || ($key === 'blocks' && isset($this->original[$key], $this->attributes[$key]) && Revision::sameJson($this->original[$key], $this->attributes[$key]));
    }

    /**
     * Refused when the page is no longer at the revision this model was read at. The state it had goes to the history.
     *
     * @param  array{summary?: string, keep_redirect?: bool}  $options  the summary for the history, by default the names of what
     *                                                                  changed, and whether movedFrom() sends visitors to the new path
     *
     * @throws ValidationException
     */
    public function save(array $options = []): bool
    {
        try {
            return DB::transaction(function () use ($options): bool {
                if ($this->exists && $this->isDirty()) {
                    $this->lockRevision();
                    Revision::record($this->id, $this->revision, array_intersect_key($this->getOriginal(), array_flip($this->getFillable())), $options['summary'] ?? $this->summary());
                    $this->revision++;

                    if (($options['keep_redirect'] ?? false) && ($old = $this->movedFrom()) !== null) {
                        Redirect::query()->updateOrCreate(['path' => $old], ['page_id' => $this->id]);
                    }
                }

                // A public page wins over a redirect at its path, which is of no use from now on.
                if (! $this->trashed() && $this->published_at !== null && $this->isDirty(['path', 'published_at', 'deleted_at'])) {
                    Redirect::query()->where('path', $this->path)->delete();
                }

                return parent::save();
            });
        } catch (UniqueConstraintViolationException $exception) {
            if (str_contains($exception->getMessage(), 'pages_group_language_unique')) {
                throw ValidationException::withMessages(['language' => __('Another page of the group took this language. Reload to see it.')]);
            }

            // Another page took the path after the caller checked it.
            throw ValidationException::withMessages(['path' => __('validation.unique', ['attribute' => 'path'])]);
        }
    }

    /**
     * Move the page to the trash, or with forceDelete() remove it for good, with its history and its redirects. Refused
     * when it is no longer at the revision this model was read at.
     */
    public function delete(): ?bool
    {
        return DB::transaction(function (): ?bool {
            if ($this->exists && $this->forceDeleting) {
                $this->lockRevision();
            }

            return parent::delete();
        });
    }

    /**
     * A change like the others, for the revision and the history.
     */
    protected function runSoftDelete(): void
    {
        $this->deleted_at = $this->freshTimestamp();
        $this->save();
    }

    /**
     * What the daily "model:prune" removes for good.
     *
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return self::onlyTrashed()->where('deleted_at', '<=', now()->subDays(self::TRASH_DAYS))->select(['id', 'revision', 'deleted_at']);
    }

    /**
     * The path that visitors know, when this change moves a page that is public. Null otherwise.
     */
    public function movedFrom(): ?string
    {
        return $this->exists && $this->isDirty('path') && $this->getOriginal('published_at') !== null ? $this->getOriginal('path') : null;
    }

    private function lockRevision(): void
    {
        $stored = self::withTrashed()->lockForUpdate()->find($this->id, ['id', 'revision', 'deleted_at']);
        // For a change of the page as it was before, the trash is the same as gone.
        $isGone = $stored === null || ($stored->trashed() && $this->getOriginal('deleted_at') === null);

        RevisionConflict::check('page', $this->revision, $isGone ? null : $stored->revision);
    }

    private function summary(): string
    {
        $changed = array_intersect(['blocks', 'title', 'seo_title', 'description', 'share_image', 'noindex', 'layout', 'appearance', 'theme', 'path', 'language', 'translation_group'], array_keys($this->getDirty()));

        return implode(', ', array_filter([
            $changed === [] ? null : str_replace('_', ' ', implode(', ', $changed)).' changed',
            match (true) {
                ! $this->isDirty('published_at') => null,
                $this->published_at === null => 'unpublished',
                default => 'published',
            },
            match (true) {
                ! $this->isDirty('deleted_at') => null,
                $this->trashed() => 'moved to the trash',
                default => 'restored from the trash',
            },
        ]));
    }

    /**
     * Why visitors could not see the page as it was saved: a block or a route of the application may have
     * changed since. An empty list means it can be published.
     *
     * @return list<Violation> with an empty path when the problem is the path of the page
     */
    public function publicationViolations(PageValidator $validator): array
    {
        return [...$this->pathViolations(), ...$this->languageViolations(), ...$this->themeViolations(), ...$validator->check($this->blocks)];
    }

    /**
     * Why the page cannot be stored in the state this model has now, such as one of the history: a public page must be one
     * that can be published, and a draft may be unfinished.
     *
     * @return list<Violation> as publicationViolations()
     */
    public function stateViolations(PageValidator $validator): array
    {
        return $this->published_at !== null
            ? $this->publicationViolations($validator)
            : [...$this->pathViolations(), ...$this->languageViolations(), ...$this->themeViolations(), ...$validator->storable($this->blocks)];
    }

    /**
     * Why visitors cannot see the page with the theme and the layout that this model has now, on the site as it is today.
     *
     * @return list<Violation> with "theme" as the file
     */
    public function themeViolations(): array
    {
        return match (true) {
            $this->theme === null => [],
            // The header and the footer are those of the site.
            $this->layout !== 'blank' => [new Violation('theme', '', 'layout', __('Only a page without the header and the footer of the site has a look of its own.'))],
            default => Theme::violations((object) [...(array) Site::current()->theme, ...(array) $this->theme]),
        };
    }

    /**
     * The theme that the page is shown with.
     */
    public function look(Site $site): stdClass
    {
        // The database can hold an empty list, which is no theme.
        return Theme::over($site->theme, $this->layout === 'blank' && $this->theme instanceof stdClass ? $this->theme : null);
    }

    /**
     * The pages with a look of their own that do not go with this theme of the site, such as one whose dark background gets the dark text of the site.
     * Visitors see them so at once.
     *
     * @return list<Violation> one for each page, with "theme" as the file
     */
    public static function notReadableWith(stdClass $theme): array
    {
        return array_values(self::query()->whereNotNull('theme')->where('layout', 'blank')->oldest('path')->get(['path', 'theme'])
            ->map(fn (self $page): ?Violation => ($wrong = Theme::violations((object) [...(array) $theme, ...(array) $page->theme])[0] ?? null) === null
                ? null
                : new Violation('theme', $wrong->path, 'page', "The page $page->path has a theme of its own, which no longer goes with that of the site: $wrong->message Save the page with colours that do.", $page->path))
            ->filter()
            ->all());
    }

    /**
     * Why these blocks cannot replace those of the page. To save a public page is to publish it.
     *
     * @param  mixed  $blocks  decoded JSON that may not even fit the model
     * @return list<Violation>
     */
    public function blockViolations(mixed $blocks, PageValidator $validator): array
    {
        return $this->published_at === null
            ? $validator->storable($blocks)
            : $this->withWayOut($validator->check($blocks));
    }

    /**
     * Say with the violations in the blocks of a public page that a draft would be saved.
     *
     * @param  list<Violation>  $violations
     * @return list<Violation>
     */
    public function withWayOut(array $violations): array
    {
        return $this->published_at !== null && array_any($violations, fn (Violation $violation): bool => $violation->file === 'page')
            ? [...$violations, new Violation('page', '', 'published', 'The page is public, so visitors would see this at once. Fix the violations, or turn the page back into a draft first: a draft can be saved unfinished.')]
            : $violations;
    }

    /**
     * What the page was at a revision, or null when the history does not hold it.
     *
     * @return array<string, mixed>|null
     */
    public function at(int $revision): ?array
    {
        $values = Revision::content($this->id, $revision);

        // What a state from before these fields had: without it, restoring that state would keep the values of today. It says nothing of the
        // language, and the page may have been tied to others since: there the values of today are right.
        return $values === null ? null : $values + ['layout' => 'template', 'appearance' => 'auto', 'theme' => null, 'seo_title' => null, 'language' => $this->language, 'translation_group' => $this->translation_group];
    }

    /**
     * Why the page cannot have the language and the group that this model has now.
     *
     * @return list<Violation>
     */
    public function languageViolations(): array
    {
        $site = Site::current();
        // The site may have got this language while the page was in the trash.
        $this->language = $this->language;

        if ($this->language !== null && ! property_exists($site->languages, $this->language)) {
            return [new Violation('page', '', 'language', __('The languages of the site are ":languages". An administrator adds others to its settings.', ['languages' => implode('", "', $site->allLanguages())]), $this->language)];
        }

        $other = $this->translation_group === null && ! $this->exists ? null : self::query()
            ->whereRaw(self::GROUP.' = ?', [$this->group()])
            ->whereRaw("coalesce(language, '') = ?", [$this->language ?? ''])
            ->whereKeyNot($this->id ?? 0)
            ->value('path');

        return $other === null ? [] : [
            new Violation('page', '', 'language', __('The group of this page already has a version in this language, at ":path". Choose another language, or tie it to another page.', ['path' => $other]), $this->language ?? $site->language),
        ];
    }

    /**
     * @return list<Violation>
     */
    private function pathViolations(): array
    {
        $violations = [];

        foreach (Validator::make(
            ['path' => $this->path],
            ['path' => ['bail', new PagePath, Rule::unique('pages')->ignore($this)->withoutTrashed()]],
            ['path.unique' => __('Another page uses this path now.')],
        )->errors()->all() as $message) {
            $violations[] = new Violation('page', '', 'path', "$message ".($this->trashed() ? __('Move what uses it, then restore the page.') : __('Save the page at another path.')), $this->path);
        }

        return $violations;
    }
}
