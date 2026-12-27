<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Narvi\Core\Blocks\BlockDefinition;

/**
 * A content of a block with code that an administrator approved, with the file that runs it: the last ones of each type, to go back to.
 *
 * @property int $id
 * @property string $type
 * @property string $hash BlockDefinition::$hash
 * @property array<string, string> $files by name, the content of block.json, fixtures.json and index.tsx
 * @property string $built what the browser of the administrator made of index.tsx: see resources/js/blocks/build-source.ts
 * @property int|null $user_id who approved it last
 * @property Carbon $approved_at
 * @property-read User|null $user
 */
#[Fillable(['type', 'hash', 'files', 'built', 'user_id', 'approved_at'])]
class BlockVersion extends Model
{
    /** Of each type. */
    public const int KEPT = 10;

    /** Of the built file, in bytes: the source is 256 KB at most, and the style of its classes comes on top. */
    public const int MAX_BUILT = 1_048_576;

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['files' => 'array', 'approved_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Keep what the administrator who is signed in approves now. A content that was approved before becomes the last one again.
     *
     * @param  array<string, string>  $files
     */
    public static function keep(BlockDefinition $block, array $files, string $built): void
    {
        self::query()->updateOrCreate(['type' => $block->type, 'hash' => $block->hash], ['files' => $files, 'built' => $built, 'user_id' => Auth::id(), 'approved_at' => now()]);

        $kept = self::query()->where('type', $block->type)->latest('approved_at')->latest('id')->limit(self::KEPT)->pluck('id');
        self::query()->where('type', $block->type)->whereNotIn('id', $kept)->delete();
    }
}
