<?php

namespace Narvi\Shop;

use App\Http\Controllers\Controller;
use App\Listing;
use App\Models\User;
use App\StoredText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ChannelController extends Controller
{
    /** The products with problems that the page shows. The numbers above are of all of them. */
    private const int SHOWN = 50;

    /** The choices that the page shows for a person to decide. */
    private const int ASKED = 5;

    public function index(Request $request, string $channel = 'google'): Response
    {
        $feed = self::feed($channel);
        $isAdministrator = $request->user()?->can('administer') === true;
        $row = fn (Category|Product $of): array => ChannelChoice::shown(ChannelChoice::of($of instanceof Category ? 'category_id' : 'product_id', [$of->id])->where('channel', $channel)->values());
        $connection = $feed->connection();
        $asked = ChannelChoice::query()->where('waits', true)->toBase()->selectRaw('channel, count(*) as total')->groupBy('channel')->pluck('total', 'channel');

        return Inertia::render('modules/shop/channels', [
            'channels' => array_map(function (string $name) use ($asked): array {
                $feed = self::feed($name);

                return [
                    'name' => $name,
                    'title' => $feed->map()->title(),
                    'connected' => $feed->connection() !== null,
                    // As the number in the menu counts them.
                    'waiting' => ($asked[$name] ?? 0) + (int) ($feed->held_rows !== null),
                ];
            }, array_keys(Channel::ALL)),
            'asked' => [
                'total' => $asked[$channel] ?? 0,
                // The oldest first, wherever they are in the lists. The others come up as these are answered.
                'choices' => ChannelChoice::query()->where(['channel' => $channel, 'waits' => true])->orderBy('id')->limit(self::ASKED)->get()->map(function (ChannelChoice $choice) use ($row): array {
                    $of = $choice->category_id === null ? Product::withTrashed()->findOrFail($choice->product_id) : Category::query()->findOrFail($choice->category_id);

                    ['choice' => $now, 'waiting' => $waiting] = $row($of);

                    // A product that nobody chose for follows its category.
                    return ['name' => $of instanceof Category ? $of->name : $of->title, 'choice' => $now ?? ($of instanceof Product ? 'category' : null), 'waiting' => $waiting];
                })->all(),
            ],
            'channel' => [
                'name' => $channel,
                'title' => $feed->map()->title(),
                'connected' => $connection !== null,
                // Who has it reads every price at once.
                'url' => $connection !== null && $isAdministrator ? $feed->url() : null,
                'made_at' => $feed->made_at?->toIso8601String(),
                'read_at' => $feed->read_at?->toIso8601String(),
                // The schedule makes one every hour.
                'is_late' => $feed->made_at?->lt(now()->subHours(3)) ?? false,
                'error' => $connection?->failed_at === null ? null : StoredText::inPanel($connection->error),
                ...$feed->only(['rows', 'held_rows']),
                'notes' => $feed->map()->notes(),
            ],
            'report' => self::report($feed),
            'categories' => Listing::page($request, Category::query()->withCount(['products' => fn (Builder $query) => $query->whereNotNull('published_at')])->orderBy('name')->orderBy('id'), ['name', 'slug'], fn (Category $category): array => [
                ...$category->only(['slug', 'name']),
                'products' => $category->products_count,
                ...$row($category),
            ]),
            'products' => Listing::page(
                $request,
                Product::query()->whereIn('id', ChannelChoice::query()->where('channel', $channel)->whereNotNull('product_id')->select('product_id'))->orderBy('title')->orderBy('id'),
                [],
                fn (Product $product): array => [...$product->only(['id', 'title']), 'picture' => $product->pictures[0]['src'] ?? null, ...$row($product)],
                'products_',
            ),
            'mayChange' => $isAdministrator,
        ]);
    }

    /**
     * One product in every channel, with what each would say about it.
     */
    public function product(Request $request, Product $product): Response
    {
        $product->load(['variants', 'translations', 'category']);
        $rows = ChannelChoice::of('product_id', [$product->id]);

        return Inertia::render('modules/shop/product-channels', [
            'product' => [...$product->head(), 'category' => $product->category?->name],
            'channels' => array_map(function (string $name) use ($product, $rows): array {
                $feed = self::feed($name);

                return [
                    'name' => $name,
                    'title' => $feed->map()->title(),
                    'connected' => $feed->connection() !== null,
                    'category' => ChannelChoice::current($name)['category'][$product->category_id] ?? null,
                    'problems' => $feed->problems($product),
                    ...ChannelChoice::shown($rows->where('channel', $name)->values()),
                ];
            }, array_keys(Channel::ALL)),
            'mayChange' => $request->user()?->can('administer') === true,
        ]);
    }

    public function choose(Request $request, string $channel): RedirectResponse
    {
        $feed = self::feed($channel);
        /** @var list<array{category?: string, product?: int, choice: 'in'|'out'|'category', reason: string, policy?: string|null}> $rows */
        $rows = validator(['choices' => [$request->only(['category', 'product', 'choice', 'reason', 'policy'])]], ChannelChoice::rules(), [
            'choices.*.reason.required' => __('Write why: the history keeps it.'),
            'choices.*.policy.url' => __('Write a whole address that begins with https://.'),
        ])->validate()['choices'];
        ChannelChoice::decide($channel, $rows, self::user($request)->id);
        $feed->leaveOut();

        return self::done(__('Saved. What you take out leaves the file at once, and what you put in comes with the next one.'));
    }

    public function accept(Request $request, ChannelChoice $choice): RedirectResponse
    {
        $choice->accept(self::user($request)->id);
        self::feed($choice->channel)->leaveOut();

        return self::done(__('Confirmed. What is taken out leaves the file at once, and what is put in comes with the next one.'));
    }

    public function refuse(ChannelChoice $choice): RedirectResponse
    {
        abort_unless($choice->waits, 404);
        $choice->delete();

        return self::done(__('Refused. Nothing changed.'));
    }

    /**
     * Make the file now, also a much smaller one that waited for a person.
     */
    public function make(Request $request, string $channel): RedirectResponse
    {
        $accepted = $request->validate(['accepted' => ['nullable', 'integer', 'min:0']])['accepted'] ?? null;
        $feed = self::feed($channel);
        abort_if($feed->connection() === null, 404);
        $feed->make($accepted === null ? null : (int) $accepted);

        Inertia::flash('toast', match (true) {
            $feed->held_rows !== null => ['type' => 'error', 'message' => __('The file is much smaller than the last one, which stays until you decide.')],
            $feed->made_at === null => ['type' => 'error', 'message' => __('No product can go into the file yet.')],
            default => ['type' => 'success', 'message' => __('The file is new.')],
        });

        return back(fallback: route('shop.channels.index', $channel));
    }

    public function renew(string $channel): RedirectResponse
    {
        self::feed($channel)->renew();

        return self::done(__('The file has a new address. Give it to the channel: the old one stopped working.'));
    }

    /**
     * @return array{in: int, sent: int, left_out: int, with_warnings: int, products: list<array<string, mixed>>}
     */
    private static function report(Feed $feed): array
    {
        $report = ['in' => 0, 'sent' => 0, 'left_out' => 0, 'with_warnings' => 0, 'products' => []];
        $shown = ['error' => [], 'warning' => []];

        foreach ($feed->products() as ['product' => $product, 'problems' => $problems, 'sent' => $isSent]) {
            $report['in']++;
            $report[$isSent ? 'sent' : 'left_out']++;

            if ($problems !== []) {
                $report['with_warnings'] += (int) $isSent;
                $kind = $isSent ? 'warning' : 'error';

                if (count($shown[$kind]) < self::SHOWN) {
                    $shown[$kind][] = [...$product->only(['id', 'title']), 'picture' => $product->pictures[0]['src'] ?? null, 'sent' => $isSent, 'problems' => $problems];
                }
            }
        }

        return [...$report, 'products' => array_slice([...$shown['error'], ...$shown['warning']], 0, self::SHOWN)];
    }

    private static function feed(string $channel): Feed
    {
        return isset(Channel::ALL[$channel]) ? Feed::of($channel) : abort(404);
    }

    private static function user(Request $request): User
    {
        return $request->user() ?? abort(403);
    }

    private static function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back(fallback: route('shop.channels.index'));
    }
}
