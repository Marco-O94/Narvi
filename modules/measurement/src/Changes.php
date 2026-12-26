<?php

namespace Narvi\Measurement;

use App\Models\Page;
use App\Models\Revision;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Support\Facades\DB;

/**
 * What changed on the site for its visitors, from the history of the pages and of the site, one row for each page and day.
 *
 * @phpstan-import-type Source from Results
 * @phpstan-import-type Total from Results
 */
final class Changes
{
    /** What App\Site writes in the history when nothing but these settings changed: neither visitors nor search engines meet them. */
    private const string UNSEEN = '^((person publishes|google verification|bing verification|dashboard)(, | changed$))+$';

    /**
     * Without the changes of a draft, which nobody saw. The history keeps the last 50 of each page.
     *
     * @param  Page|null  $page  only of this page
     * @return Builder<Revision> with "page_id" (null for the site), "day" and "summaries" as a JSON list, the newest first
     */
    public static function query(?Page $page = null): Builder
    {
        // A state in the history says what was there before the change, and the next one, or the page as it is now, what came of it.
        $changes = DB::table('revisions as r')->leftJoin('pages as p', 'p.id', '=', 'r.page_id')
            ->when($page !== null, fn (Query $query) => $query->where('r.page_id', $page?->id))
            ->where(fn (Query $query) => $query->whereNotNull('r.page_id')->orWhere('r.summary', '!~', self::UNSEEN))
            ->select('r.page_id', 'r.summary', 'r.created_at', 'r.id')
            ->selectRaw('r.page_id is null or r.public_path is not null as was_public')
            ->selectRaw('r.page_id is null or case when lead(r.id) over (partition by r.page_id order by r.revision) is null then p.published_at is not null else lead(r.public_path) over (partition by r.page_id order by r.revision) is not null end as is_public')
            ->unionAll(
                // One that was public from the start has no earlier state.
                DB::table('pages as p')->when($page !== null, fn (Query $query) => $query->where('p.id', $page?->id))
                    ->selectRaw("p.id, 'published', p.created_at, 0, false, coalesce((select r.public_path from revisions as r where r.page_id = p.id and r.revision = 1), case when p.revision = 1 then p.published_at::text end) is not null"),
            );

        return Revision::query()->fromSub($changes, 'revisions')
            ->whereRaw('(was_public or is_public)')
            ->select('page_id')
            ->selectRaw('created_at::date::text as day, json_agg(summary order by id) as summaries')
            ->groupByRaw('page_id, created_at::date')
            ->orderByRaw('created_at::date desc, page_id desc nulls first');
    }

    /**
     * These rows with the page, and what each source counted before and after.
     *
     * @param  iterable<Revision>  $rows  of query()
     * @param  list<Source>  $sources
     * @return list<array{day: string, page_id: int|null, path: string|null, title: string|null, summaries: list<string>, numbers: list<array{tool: string, title: string, events: list<Total>|null}>}>
     */
    public static function rows(iterable $rows, array $sources, Results $results): array
    {
        $rows = collect($rows);
        $ids = array_values($rows->pluck('page_id')->filter()->unique()->all());
        $pages = Page::withTrashed()->whereKey($ids)->get(['id', 'path', 'title'])->keyBy('id');
        $places = Results::places($ids);

        return array_values($rows->map(fn (Revision $row): array => [
            'day' => (string) $row->getAttribute('day'),
            'page_id' => $row->page_id,
            'path' => $pages->get($row->page_id)?->path,
            'title' => $pages->get($row->page_id)?->title,
            'summaries' => array_map(fn (mixed $summary): string => Revision::inWords((string) $summary), array_values((array) json_decode((string) $row->getAttribute('summaries'), true))),
            'numbers' => array_map(fn (array $source): array => [
                'tool' => $source['tool'],
                'title' => $source['title'],
                'events' => $results->around($source, $row->page_id === null ? null : $places[$row->page_id] ?? [], (string) $row->getAttribute('day')),
            ], $sources),
        ])->all());
    }
}
