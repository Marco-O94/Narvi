<?php

namespace App;

use Closure;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

/**
 * The lists that grow with the site: searched and paginated in the database.
 */
final class Listing
{
    public const int PER_PAGE = 50;

    /** Far beyond any list, and small enough that the offset fits an integer. */
    public const int MAX_PAGE = 1_000_000;

    /**
     * Keep the rows that hold the text in one of the columns, in any case.
     *
     * shortcut: it reads the whole table, a few milliseconds for thousands of rows. Add trigram indexes (pg_trgm) for
     * hundreds of thousands.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<string|Expression>  $columns  none when the query is already the search
     * @return Builder<TModel>
     */
    public static function search(Builder $query, string $text, array $columns): Builder
    {
        return $text === '' || $columns === [] ? $query : $query->whereAny($columns, 'ilike', '%'.addcslashes($text, '\\%_').'%');
    }

    /**
     * One page of a list of the panel, as resources/js/components/pagination.tsx shows it.
     *
     * The address holds the search and the number of the page. Someone may have typed it, or the last row of the last
     * page may be gone, so a value that makes no sense gives the nearest page and not an error.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query  sorted by something unique in the end, or rows with the same value move between pages
     * @param  list<string|Expression>  $columns  those to search
     * @param  Closure(TModel): array<string, mixed>  $row
     * @param  string  $prefix  of the names in the address, for a second list on the same screen
     * @return array<string, mixed>
     */
    public static function page(Request $request, Builder $query, array $columns, Closure $row, string $prefix = '', int $perPage = self::PER_PAGE): array
    {
        $search = $request->query("{$prefix}search");
        // PostgreSQL refuses NUL characters and text that is not UTF-8.
        $search = is_string($search) ? mb_substr(str_replace("\0", '', mb_scrub($search, 'UTF-8')), 0, 255) : '';
        $number = $request->query("{$prefix}page");
        $number = is_string($number) ? min(max((int) $number, 1), self::MAX_PAGE) : 1;

        $query = self::search($query, $search, $columns);
        $page = $query->paginate($perPage, pageName: "{$prefix}page", page: $number);

        if ($number > $page->lastPage()) {
            $page = $query->paginate($perPage, pageName: "{$prefix}page", page: $page->lastPage());
        }

        // Without the host: behind a proxy that ends TLS it would start with http://.
        $page->setPath('/'.ltrim($request->path(), '/'))->withQueryString()->onEachSide(1);

        return [
            ...Arr::only($page->through($row)->toArray(), ['data', 'links', 'from', 'to', 'total']),
            'search' => $search,
        ];
    }
}
