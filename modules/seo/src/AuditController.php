<?php

namespace Narvi\Seo;

use App\Http\Controllers\Controller;
use App\Listing;
use App\Models\Page;
use App\Site;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * @phpstan-type Finding array{file: string, path: string, rule: string, message: string, found: mixed, page_id: int|null, question: bool, name: string|null, text: string|null, links: int}
 */
class AuditController extends Controller
{
    public function __invoke(Request $request, Audit $audit): Response
    {
        // Links of one page to the same address say the same: once here, while the tool has the place of each.
        $findings = collect($audit->run())
            ->groupBy(fn (array $finding, int $index): string => $finding['rule'] === 'link' && $finding['text'] !== null ? "$finding[file] $finding[text]" : "$index")
            ->map(fn (Collection $same): array => [...$same[0], 'links' => $same->count()])
            ->values();
        [$questions, $improvements] = $findings->partition('question');
        $view = $request->query('view');
        $view = in_array($view, ['improve', 'questions'], true) ? $view : 'all';

        // What is better first, then what only a person knows. With as many the order of the check stays.
        $places = array_values((match ($view) {
            'improve' => $improvements,
            'questions' => $questions,
            default => $findings,
        })->groupBy('file')->sortByDesc(fn (Collection $place): array => [$place->where('question', false)->count(), $place->count()])->all());

        $number = $request->query('page');
        // As App\Listing::page(), which reads a table: a number that makes no sense gives the nearest page.
        $number = min(max(is_string($number) ? (int) $number : 1, 1), max(1, (int) ceil(count($places) / Listing::PER_PAGE)));
        $page = new LengthAwarePaginator(array_slice($places, ($number - 1) * Listing::PER_PAGE, Listing::PER_PAGE), count($places), Listing::PER_PAGE, $number, ['path' => '/'.$request->path(), 'query' => $view === 'all' ? [] : ['view' => $view]]);
        $titles = Page::query()->whereKey(array_filter($page->map(fn ($place) => $place[0]['page_id'])->all()))->pluck('title', 'id');
        $isAdministrator = $request->user()?->can('administer') === true;

        return Inertia::render('modules/seo/audit', [
            'places' => [
                ...Arr::only($page->onEachSide(1)->through(fn ($place): array => [
                    'title' => $titles[$place[0]['page_id']] ?? self::nameOf($place[0]['file']),
                    'path' => str_starts_with($place[0]['file'], 'page ') ? substr($place[0]['file'], 5) : null,
                    // Whether a page is still right is not said in its editor.
                    'action' => $place->every('rule', 'review') ? null : $this->action($place[0], $isAdministrator),
                    'findings' => $place->map($this->short(...))->all(),
                ])->toArray(), ['data', 'links', 'from', 'to', 'total']),
                'search' => '',
            ],
            'view' => $view,
            'counts' => ['all' => $findings->count(), 'improve' => $improvements->count(), 'questions' => $questions->count()],
        ]);
    }

    /**
     * What a place is called that is not a page: the whole site, a header or a footer, also that of a language, or a template.
     */
    private static function nameOf(string $file): string
    {
        [$part, $language] = [...explode(' in ', $file, 2), null];

        return match (true) {
            $file === 'site' => __('The whole site'),
            $file === 'header' => __('Header'),
            $file === 'footer' => __('Footer'),
            $part === 'header' => __('Header in :language', ['language' => $language]),
            $part === 'footer' => __('Footer in :language', ['language' => $language]),
            str_starts_with($file, 'template ') => Str::ucfirst(Site::place($file)['name']),
            default => Str::ucfirst(Str::chopStart($file, 'page ')),
        };
    }

    /**
     * @param  Finding  $finding
     * @return array{label: string|null, href: string}|null null for what this user cannot change, without a label for the editor of the place itself
     */
    private function action(array $finding, bool $isAdministrator): ?array
    {
        return match (true) {
            $finding['page_id'] !== null => ['label' => null, 'href' => route('admin.pages.edit', $finding['page_id'], absolute: false)],
            ! $isAdministrator => null,
            $finding['file'] === 'site' => ['label' => 'Business facts', 'href' => route('seo.business.edit', absolute: false)],
            str_starts_with($finding['file'], 'template ') => ['label' => null, 'href' => (string) Site::place($finding['file'])['href']],
            preg_match('/^(header|footer)(?: in (.+))?$/', $finding['file'], $part) === 1 => ['label' => null, 'href' => route('admin.site.part.edit', array_filter(['part' => $part[1], 'language' => $part[2] ?? null]), absolute: false)],
            default => null,
        };
    }

    /**
     * @param  Finding  $finding
     * @return array{question: bool, name: string|null, text: string, links: int, reviewsUrl: string|null}
     */
    private function short(array $finding): array
    {
        if ($finding['rule'] === 'review') {
            return [
                'question' => true,
                'name' => __('Is it still right?'),
                'text' => __('It was to be checked again by :day. When it is, say so under', ['day' => Carbon::parse($finding['found'])->isoFormat('ll')]),
                'links' => 1,
                'reviewsUrl' => route('seo.reviews.index', absolute: false),
            ];
        }

        $sentences = $finding['question'] && $finding['name'] === null ? explode('? ', $finding['message'], 2) : [];

        return [
            'question' => $finding['question'],
            'name' => count($sentences) === 2 ? "$sentences[0]?" : $finding['name'],
            'text' => $sentences[1] ?? $finding['text'] ?? $finding['message'],
            'links' => $finding['links'],
            'reviewsUrl' => null,
        ];
    }
}
