<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An old path of a page, which sends visitors to where the page is now.
 *
 * It leads to a page and not to an address. So it cannot leave the site, and it follows a page that moves again: there is
 * no chain and no loop. Only App\Models\Page writes it.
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
