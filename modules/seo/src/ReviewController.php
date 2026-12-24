<?php

namespace Narvi\Seo;

use App\Http\Controllers\Controller;
use App\Listing;
use App\Models\Page;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ReviewController extends Controller
{
    public function index(Request $request): Response
    {
        $today = now()->toDateString();

        return Inertia::render('modules/seo/reviews', [
            // The oldest day first, and the pages without one at the end.
            'pages' => Listing::page($request, Page::query()
                ->leftJoin('seo_reviews', 'seo_reviews.page_id', '=', 'pages.id')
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
            'suggestion' => now()->addMonthsNoOverflow(6)->toDateString(),
            'tomorrow' => now()->addDay()->toDateString(),
        ]);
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
