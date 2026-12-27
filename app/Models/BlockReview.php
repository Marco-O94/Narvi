<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Narvi\Core\Blocks\BlockDefinition;
use Narvi\Core\Blocks\BlockRegistry;

/**
 * Who sent a markup block at runtime, and what an administrator said of it. One for each type.
 *
 * It counts only for the content that it names with "hash". For any other, also one that somebody put on the disk, the block waits.
 *
 * @property string $type
 * @property string $hash BlockDefinition::$hash
 * @property 'waiting'|'approved'|'refused' $state
 * @property int|null $user_id who sent it, null for the local MCP server, a command and an account that was deleted
 * @property string|null $token_name the access token that sent it, over HTTP
 * @property bool|null $is_local whether nobody was signed in when it was sent. Null, as created_at, when somebody put the files on the disk
 * @property Carbon|null $created_at when it was sent
 * @property int|null $reviewer_id
 * @property Carbon|null $reviewed_at
 * @property-read User|null $user
 * @property-read User|null $reviewer
 */
#[Fillable(['type', 'hash', 'state', 'user_id', 'token_name', 'is_local', 'created_at', 'reviewer_id', 'reviewed_at'])]
class BlockReview extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_local' => 'boolean', 'created_at' => 'datetime', 'reviewed_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The blocks, each markup block that came in at runtime with the answer it has now.
     */
    public static function of(BlockRegistry $registry): BlockRegistry
    {
        $types = array_keys(array_filter($registry->blocks, fn (BlockDefinition $block): bool => $block->review !== null));

        if ($types === []) {
            return $registry;
        }

        $reviews = self::query()->whereIn('type', $types)->get()->keyBy('type');

        return $registry->reviewed(fn (BlockDefinition $block): string => ($review = $reviews[$block->type] ?? null)?->hash === $block->hash ? $review->state : 'waiting');
    }

    /**
     * Note who sent these blocks. A new content waits, and the same one keeps its answer. What was removed or is no longer a markup
     * block is forgotten, so it waits when it comes back.
     *
     * @param  array<string, BlockDefinition|null>  $blocks  by type, as the Installer put them in place
     */
    public static function ask(array $blocks): void
    {
        $sent = array_filter($blocks, fn (?BlockDefinition $block): bool => $block?->hash !== null);

        DB::transaction(function () use ($blocks, $sent): void {
            self::query()->whereIn('type', array_keys(array_diff_key($blocks, $sent)))->delete();

            foreach ($sent as $type => $block) {
                if (! self::query()->where(['type' => $type, 'hash' => $block->hash])->exists()) {
                    self::query()->updateOrCreate(['type' => $type], [
                        'hash' => $block->hash,
                        'state' => 'waiting',
                        ...Revision::author(),
                        'is_local' => Auth::guest(),
                        'created_at' => now(),
                        'reviewer_id' => null,
                        'reviewed_at' => null,
                    ]);
                }
            }
        });
    }

    /**
     * The answer of the administrator who is signed in, for exactly this content.
     *
     * @param  'approved'|'refused'  $state
     */
    public static function answer(BlockDefinition $block, string $state): void
    {
        DB::transaction(function () use ($block, $state): void {
            // Who sent another content did not send this one.
            self::query()->where('type', $block->type)->whereNot('hash', $block->hash)->delete();
            self::query()->updateOrCreate(['type' => $block->type], ['hash' => $block->hash, 'state' => $state, 'reviewer_id' => Auth::id(), 'reviewed_at' => now()]);
        });
        app()->forgetInstance(BlockRegistry::class);
    }
}
