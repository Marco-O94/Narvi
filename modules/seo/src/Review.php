<?php

namespace Narvi\Seo;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The day by which a person looks at a page again. In a table of its own, so that a change of it is not a change of the page.
 *
 * @property int $page_id
 * @property string $check_by as YYYY-MM-DD
 */
#[Table('seo_reviews', key: 'page_id', incrementing: false, timestamps: false)]
#[Fillable(['page_id', 'check_by'])]
class Review extends Model
{
    /**
     * The published pages whose day has come.
     *
     * @return Builder<self>
     */
    public static function due(): Builder
    {
        return self::query()
            ->join('pages', 'pages.id', '=', 'seo_reviews.page_id')
            ->whereNotNull('pages.published_at')
            ->whereNull('pages.deleted_at')
            ->where('check_by', '<=', now()->toDateString());
    }
}
