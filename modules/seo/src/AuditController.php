<?php

namespace Narvi\Seo;

use App\Http\Controllers\Controller;
use App\Listing;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;

class AuditController extends Controller
{
    public function __invoke(Request $request, Audit $audit): Response
    {
        $findings = $audit->run();
        $number = $request->query('page');
        // As App\Listing::page(), which reads a table: a number that makes no sense gives the nearest page.
        $number = min(max(is_string($number) ? (int) $number : 1, 1), max(1, (int) ceil(count($findings) / Listing::PER_PAGE)));
        $page = new LengthAwarePaginator(array_slice($findings, ($number - 1) * Listing::PER_PAGE, Listing::PER_PAGE), count($findings), Listing::PER_PAGE, $number, ['path' => '/'.$request->path()]);
        $isAdministrator = $request->user()?->can('administer') === true;

        return Inertia::render('modules/seo/audit', [
            'findings' => [
                ...Arr::only($page->onEachSide(1)->through(fn (array $finding): array => [
                    ...Arr::only($finding, ['file', 'path', 'rule', 'message', 'question']),
                    'editUrl' => match (true) {
                        $finding['rule'] === 'review' => route('seo.reviews.index', absolute: false),
                        $finding['page_id'] !== null => route('admin.pages.edit', $finding['page_id'], absolute: false),
                        ! $isAdministrator => null,
                        $finding['file'] === 'site' => route('seo.business.edit', absolute: false),
                        preg_match('/^(header|footer)(?: in (.+))?$/', $finding['file'], $part) === 1 => route('admin.site.part.edit', array_filter(['part' => $part[1], 'language' => $part[2] ?? null]), absolute: false),
                        default => null,
                    },
                ])->toArray(), ['data', 'links', 'from', 'to', 'total']),
                'search' => '',
            ],
        ]);
    }
}
