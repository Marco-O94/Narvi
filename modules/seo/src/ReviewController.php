<?php

namespace Narvi\Seo;

use App\Http\Controllers\Controller;
use App\Listing;
use App\Models\Page;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ReviewController extends Controller
{
    private const array VIEWS = ['due', 'later', 'none'];

    public function index(Request $request): Response
    {
        $today = now()->toDateString();
        $view = $request->query('view');
        $view = in_array($view, self::VIEWS, true) ? $view : 'due';

        return Inertia::render('modules/seo/reviews', [
            // The oldest day first.
            'pages' => Listing::page($request, self::pages($view)
                ->select(['pages.id', 'pages.title', 'pages.path', 'pages.published_at', 'seo_reviews.check_by'])
                ->orderBy('seo_reviews.check_by')
                ->orderBy('pages.path'), ['title', 'path'], fn (Page $page): array => [
                    'id' => $page->id,
                    'title' => $page->title,
                    'path' => $page->path,
                    'published' => $page->published_at !== null,
                    'checkBy' => $page->getAttribute('check_by'),
                    'due' => $page->published_at !== null && $page->getAttribute('check_by') !== null && $page->getAttribute('check_by') <= $today,
                    'editUrl' => route('admin.pages.edit', $page, absolute: false),
                    'updateUrl' => route('seo.reviews.update', $page, absolute: false),
                ]),
            'view' => $view,
            'counts' => array_combine(self::VIEWS, array_map(fn (string $view): int => self::pages($view)->count(), self::VIEWS)),
            'suggestion' => now()->addMonthsNoOverflow(6)->toDateString(),
            'tomorrow' => now()->addDay()->toDateString(),
        ]);
    }

    /**
     * The pages of one of VIEWS.
     *
     * @return Builder<Page> with "check_by"
     */
    private static function pages(string $view): Builder
    {
        // The day of a draft may have passed: it waits for nobody.
        $isDue = 'pages.published_at is not null and seo_reviews.check_by <= ?';
        $today = now()->toDateString();
        $pages = Page::query()->leftJoin('seo_reviews', 'seo_reviews.page_id', '=', 'pages.id');

        return match ($view) {
            'due' => $pages->whereRaw($isDue, [$today]),
            'later' => $pages->whereNotNull('seo_reviews.check_by')->whereRaw("not ($isDue)", [$today]),
            default => $pages->whereNull('seo_reviews.check_by'),
        };
    }

    /**
     * Set or move the day, or take it away. The page itself stays as it is.
     */
    public function update(Request $request, Page $page): RedirectResponse
    {
        $checkBy = $request->validate(['check_by' => ['bail', 'present', 'nullable', 'date_format:Y-m-d', 'after:today', 'before:+10 years']])['check_by'];

        if ($checkBy === null) {
            Review::query()->whereKey($page->id)->delete();
        } else {
            Review::query()->upsert([['page_id' => $page->id, 'check_by' => $checkBy]], 'page_id');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $checkBy === null ? __('Date removed.') : __('Date saved.')]);

        return back(fallback: route('seo.reviews.index'));
    }
}
