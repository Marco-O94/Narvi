<?php

namespace Narvi\Seo;

use App\Models\Page;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What Google Search Console says of one address of the site, for the days in the setting SearchConsole::PERIOD. SearchConsole
 * replaces all of them each day.
 *
 * @property string $path as App\Models\Redirect::form() gives it
 * @property int $clicks
 * @property int $impressions how many times a result led to it
 * @property float $position the average in the results, 1 for the first
 * @property int|null $ai_clicks those of the AI features of Google, which the others include. Null when Google did not say
 * @property int|null $ai_impressions
 * @property list<array{query: string, clicks: int, impressions: int, position: float}> $queries the first ones. Strangers wrote them
 * @property-read Page|null $page
 */
#[Table('seo_search_pages', key: 'path', keyType: 'string', incrementing: false, timestamps: false)]
class SearchedPage extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['queries' => 'array'];
    }

    /**
     * @return BelongsTo<Page, $this>
     */
    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class, 'path', 'path');
    }
}
