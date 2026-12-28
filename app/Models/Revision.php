<?php

namespace App\Models;

use App\Listing;
use App\StoredText;
use DateTimeZone;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;
use stdClass;

/**
 * A state that a page or the site had, and the change that replaced it.
 *
 * Only App\Models\Page and App\Site write them, in the transaction of the change.
 *
 * @property int|null $page_id null means the site
 * @property int $revision the number of the stored state
 * @property stdClass $content
 * @property string|null $public_path where visitors found the page in that state, from "content". Null for a draft and for the site
 * @property string $summary what the change that replaced it did
 * @property int|null $user_id who made that change, null for a command, the local MCP server and an account that was deleted
 * @property string|null $token_name the access token that made it, over HTTP
 * @property bool|null $is_local whether nobody was signed in: a command or the local MCP server made it. Null when that is not known, before 0.4.0
 * @property Carbon $created_at when that change was made
 * @property-read User|null $user
 */
#[Fillable(['page_id', 'revision', 'content', 'summary', 'user_id', 'token_name', 'is_local'])]
class Revision extends Model
{
    public const int KEPT = 50;

    /** How many the panel shows at once: with those of the other lists the last KEPT would be one long page. */
    private const int PER_PAGE = 20;

    /** Who made a change, as one text for the filter of the panel: "local", or the id of the person and the name of the token. */
    private const string AUTHOR = "case when user_id is null and token_name is null and is_local is distinct from false then 'local' else concat(user_id, ':', token_name) end";

    /**
     * The names in a stored summary that say little to a person. The summaries stay as they are stored, also those from before this
     * list: Narvi\Measurement\Changes finds a change by them.
     */
    private const array WORDS = [
        'seo title' => 'title for search engines',
        'noindex' => 'hiding from search engines',
        'discourage search' => 'hiding from search engines',
        'translation group' => 'versions in other languages',
        'google verification' => 'Google Search Console code',
        'bing verification' => 'Bing Webmaster Tools code',
        'allow ai search' => 'permission for AI search',
        'allow ai training' => 'permission to train AI models',
        'person publishes' => 'who may publish',
        'agents send markup' => 'whether agents may send markup blocks',
        'agents send code' => 'whether agents may send blocks with code',
        'runs code blocks' => 'whether blocks with code run',
        'templates' => 'templates of pages',
        'texts' => 'shared texts in other languages',
    ];

    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        // Not "array": it would turn the empty props {} of a block into [], which no block accepts.
        return ['content' => 'object', 'is_local' => 'boolean'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Keep the state that a change is about to replace.
     *
     * @param  array<string, mixed>  $content
     */
    public static function record(?int $pageId, int $revision, array $content, string $summary): void
    {
        self::query()->create([
            'page_id' => $pageId,
            'revision' => $revision,
            'content' => $content,
            'summary' => $summary,
            ...self::author(),
            'is_local' => Auth::guest(),
        ]);

        self::query()->where('page_id', $pageId)->where('revision', '<=', $revision - self::KEPT)->delete();
    }

    /**
     * Who makes a change now.
     *
     * @return array{user_id: int|null, token_name: string|null}
     */
    public static function author(): array
    {
        $user = Auth::user();
        $token = $user instanceof User ? $user->currentAccessToken() : null;

        return ['user_id' => $user?->id, 'token_name' => $token instanceof PersonalAccessToken ? $token->name : null];
    }

    /**
     * Whether two JSON texts say the same. PostgreSQL gives the keys of an object back in its own order.
     */
    public static function sameJson(string $one, string $other): bool
    {
        return $one === $other || json_encode(self::sorted(json_decode($one))) === json_encode(self::sorted(json_decode($other)));
    }

    private static function sorted(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map(self::sorted(...), $value);
        }

        if (! $value instanceof stdClass) {
            return $value;
        }

        $keys = (array) $value;
        ksort($keys, SORT_STRING);

        return (object) array_map(self::sorted(...), $keys);
    }

    /**
     * What a page, or the site, was at a revision.
     *
     * @return array<string, mixed>|null
     */
    public static function content(?int $pageId, int $revision): ?array
    {
        $stored = self::query()->where('page_id', $pageId)->firstWhere('revision', $revision);

        return $stored === null ? null : (array) $stored->content;
    }

    /**
     * A page of the history as resources/js/components/history.tsx shows it, with the filters of the address: "history_from" and
     * "history_to" are days in the time zone "history_zone", and "history_by" is one of "authors". One that makes no sense is left out.
     *
     * @return array<string, mixed>
     */
    public static function listing(Request $request, ?int $pageId): array
    {
        $asked = fn (string $name): string => is_string($value = $request->query("history_$name")) ? $value : '';
        $zone = rescue(fn (): DateTimeZone => new DateTimeZone($asked('zone')), new DateTimeZone('UTC'), report: false);
        // PostgreSQL has no year 0.
        $day = fn (string $name): ?Carbon => str_starts_with($asked($name), '20') ? rescue(fn (): ?Carbon => Carbon::createFromFormat('!Y-m-d', $asked($name), $zone), null, report: false) : null;
        [$from, $to] = [$day('from'), $day('to')];

        $authors = self::query()->where('page_id', $pageId)->with('user:id,name')
            ->select(['user_id', 'token_name'])->selectRaw(self::AUTHOR.' as author')->distinct()->get()
            ->sort(fn (self $one, self $other): int => [$one->user?->name, $one->token_name] <=> [$other->user?->name, $other->token_name])
            ->map(fn (self $revision): array => [
                'value' => $revision->getAttribute('author'),
                'user' => $revision->user?->only(['id', 'name']),
                'token' => $revision->token_name,
                'local' => $revision->getAttribute('author') === 'local',
            ])->values()->all();
        $by = in_array($asked('by'), array_column($authors, 'value'), true) ? $asked('by') : '';

        $entries = self::entries($pageId)
            ->when($from, fn (Builder $entries, Carbon $from) => $entries->where('created_at', '>=', $from->copy()->utc()))
            ->when($to, fn (Builder $entries, Carbon $to) => $entries->where('created_at', '<', $to->copy()->addDay()->utc()))
            ->when($by !== '', fn (Builder $entries) => $entries->whereRaw(self::AUTHOR.' = ?', [$by]));

        return [
            ...Listing::page($request, $entries, [], self::row(...), 'history_', self::PER_PAGE),
            'authors' => $authors,
            'filters' => ['from' => $from?->format('Y-m-d') ?? '', 'to' => $to?->format('Y-m-d') ?? '', 'by' => $by],
        ];
    }

    /**
     * What an editor that holds a revision must know: the current one, and who made the last change when that is a newer one.
     *
     * @param  int|null  $current  null when the page is gone
     * @return array{revision: int|null, change: array<string, mixed>|null}
     */
    public static function newer(?int $pageId, int $held, ?int $current): array
    {
        $last = $current > $held ? self::entries($pageId)->first() : null;

        return ['revision' => $current, 'change' => $last === null ? null : self::row($last)];
    }

    /**
     * The history of a page, or of the site, newest first: never more than the last KEPT changes.
     *
     * @return Builder<self>
     */
    public static function entries(?int $pageId): Builder
    {
        return self::query()
            ->where('page_id', $pageId)
            ->with('user:id,name')
            ->latest('revision')
            ->select(['page_id', 'revision', 'summary', 'user_id', 'token_name', 'is_local', 'created_at', 'content->path as path', 'content->title as title', 'content->published_at as published_at']);
    }

    /**
     * A stored summary, such as "person publishes, name changed", for people, and in the language of the panel. One that lists no names is for people
     * already, and may quote anything, such as the name of a token.
     */
    public static function inWords(string $summary): string
    {
        // A page can change and be published at once: "title changed, published".
        if (preg_match('/^(?:([a-z ]+(?:, [a-z ]+)*) changed)?((?:(?:^|, )(?:published|unpublished|moved to the trash|restored from the trash))*)$/D', $summary, $parts) !== 1) {
            return StoredText::inPanel($summary);
        }

        $names = array_map(fn (string $name): string => __(self::WORDS[$name] ?? $name), array_filter(explode(', ', $parts[1])));

        return implode(', ', [
            ...$names === [] ? [] : [__(':names changed', ['names' => implode(', ', $names)])],
            // Only a page has these. Another language needs to know that, for the gender.
            ...array_map(fn (string $done): string => match (true) {
                app()->isLocale('en') => $done,
                $done === 'published' => __('page published'),
                $done === 'unpublished' => __('page unpublished'),
                $done === 'moved to the trash' => __('page moved to the trash'),
                default => __('page restored from the trash'),
            }, array_filter(explode(', ', $parts[2]))),
        ]);
    }

    /**
     * An entry of the history as the panel shows it. The MCP server adds "replaced_by", see NarviTool::revisionEntry().
     *
     * @return array<string, mixed>
     */
    public static function row(self $revision): array
    {
        return [
            'revision' => $revision->revision,
            ...($revision->page_id === null ? [] : [
                'path' => $revision->getAttribute('path'),
                'title' => $revision->getAttribute('title'),
                'status' => $revision->getAttribute('published_at') === null ? 'draft' : 'published',
            ]),
            'summary' => self::inWords($revision->summary),
            'user' => $revision->user?->only(['id', 'name']),
            'token' => $revision->token_name,
            // Of those before it was kept, nearly all: few accounts are deleted.
            'local' => $revision->user_id === null && $revision->token_name === null && $revision->is_local !== false,
            'replaced_at' => $revision->created_at->toIso8601String(),
        ];
    }
}
