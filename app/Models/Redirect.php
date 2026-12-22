<?php

namespace App\Models;

use App\Rules\PagePath;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * An old path of a page, or one an administrator chose, which sends visitors to where the page is now.
 *
 * It leads to a page and not to an address. So it cannot leave the site, and it follows a page that moves again: there is
 * no chain and no loop. Only App\Models\Page and add() write it.
 *
 * @property int $id
 * @property string $path
 * @property int $page_id
 * @property Carbon|null $created_at
 * @property-read Page $page
 */
#[Fillable(['path', 'page_id'])]
class Redirect extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return BelongsTo<Page, $this>
     */
    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class);
    }

    /**
     * For a redirect written by hand. "target" is the path that a page has now, and what is stored is the page.
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        return [
            'path' => [
                'bail', 'required', new PagePath, Rule::unique('pages')->withoutTrashed(),
                // Nobody sees the redirect of a page in the trash, so it does not hold the path.
                Rule::unique('redirects')->where(fn (Builder $query) => $query->whereIn('page_id', Page::query()->select('id')->toBase())),
            ],
            'target' => ['bail', 'required', new PagePath, Rule::exists('pages', 'path')->withoutTrashed()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return ['path.unique' => 'A page or another redirect uses this path.', 'target.exists' => 'No page has this path.'];
    }

    /**
     * Once checked with rules().
     */
    public static function add(string $path, string $target): self
    {
        return self::query()->updateOrCreate(['path' => $path], ['page_id' => Page::query()->where('path', $target)->valueOrFail('id')]);
    }

    /**
     * Where a visitor of an old path goes, or null when nothing public is there. Ask only when no page is public at the path.
     */
    public static function target(string $path): ?string
    {
        return Page::query()
            ->whereNotNull('published_at')
            ->whereIn('id', self::query()->where('path', $path)->select('page_id'))
            ->value('path');
    }
}
