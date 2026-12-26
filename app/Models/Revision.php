<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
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
     * The history of a page, or of the site, newest first: never more than the last KEPT changes.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function history(?int $pageId): array
    {
        return self::entries($pageId)->get()->map(self::row(...))->all();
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
     * An entry of the history as the panel and the MCP server show it.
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
            'summary' => $revision->summary,
            'user' => $revision->user?->only(['id', 'name']),
            'token' => $revision->token_name,
            // Of those before it was kept, nearly all: few accounts are deleted.
            'local' => $revision->user_id === null && $revision->token_name === null && $revision->is_local !== false,
            'replaced_at' => $revision->created_at->toIso8601String(),
        ];
    }
}
