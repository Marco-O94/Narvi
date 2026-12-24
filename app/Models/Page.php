<?php

namespace App\Models;

use App\RevisionConflict;
use App\Rules\PagePath;
use Database\Factories\PageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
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
 * @property list<stdClass> $blocks
 * @property Carbon|null $published_at null means draft
 * @property int $revision goes up by one with each change
 * @property Carbon|null $deleted_at when it went to the trash. Its path is free for another page
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Proposal|null $proposal the version that waits for a person
 */
#[Fillable(['path', 'title', 'seo_title', 'description', 'share_image', 'noindex', 'layout', 'blocks', 'published_at'])]
class Page extends Model
{
    /** @use HasFactory<PageFactory> */
    use HasFactory, Prunable, SoftDeletes;

    /** How long a page stays in the trash. */
    public const int TRASH_DAYS = 30;

    /** What is around the blocks: the header and the footer of the site, or nothing. */
    public const array LAYOUTS = ['template', 'blank'];

    /** @var array<string, mixed> */
    protected $attributes = ['revision' => 1, 'noindex' => false, 'layout' => 'template', 'blocks' => '[]'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            // Not "array": it would turn the empty props {} into [], which no block accepts.
            'blocks' => 'object',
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
        } catch (UniqueConstraintViolationException) {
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
        $changed = array_intersect(['blocks', 'title', 'seo_title', 'description', 'share_image', 'noindex', 'layout', 'path'], array_keys($this->getDirty()));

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
        return [...$this->pathViolations(), ...$validator->check($this->blocks)];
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
            : [...$this->pathViolations(), ...$validator->storable($this->blocks)];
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

        // What a state from before these fields had: without it, restoring that state would keep the values of today.
        return $values === null ? null : $values + ['layout' => 'template', 'seo_title' => null];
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
            ['path.unique' => 'Another page uses this path now.'],
        )->errors()->all() as $message) {
            $violations[] = new Violation('page', '', 'path', $message.($this->trashed() ? ' Move what uses it, then restore the page.' : ' Save the page at another path.'), $this->path);
        }

        return $violations;
    }
}
