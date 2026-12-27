<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Narvi\Core\Blocks\BlockDefinition;
use Narvi\Core\Blocks\BlockRegistry;

/**
 * Who sent a markup block or a block with code at runtime, and what an administrator said of it. One for each type.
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
 * @property list<array{file: string, path: string, rule: string, message: string}>|null $violations of a block with code: what the checks found in the browser of an administrator. Null until they ran, [] when it passed
 * @property-read User|null $user
 * @property-read User|null $reviewer
 */
#[Fillable(['type', 'hash', 'state', 'user_id', 'token_name', 'is_local', 'created_at', 'reviewer_id', 'reviewed_at', 'violations'])]
class BlockReview extends Model
{
    /** Where the web server finds the built files, under storage_path(), and what it calls that. */
    private const string FILES = 'app/public/blocks';

    private const string ADDRESS = '/storage/blocks';

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_local' => 'boolean', 'created_at' => 'datetime', 'reviewed_at' => 'datetime', 'violations' => 'array'];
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
     * The blocks, each one that came in at runtime and needs an approval with the answer it has now. A block with code that is approved gets
     * the address of its file too, while the site runs such blocks.
     */
    public static function of(BlockRegistry $registry): BlockRegistry
    {
        $types = array_keys(array_filter($registry->blocks, fn (BlockDefinition $block): bool => $block->review !== null));

        if ($types === []) {
            return $registry;
        }

        $reviews = self::query()->whereIn('type', $types)->get()->filter(fn (self $review): bool => $review->hash === $registry->blocks[$review->type]->hash)->keyBy('type');
        $approved = $reviews->filter(fn (self $review): bool => $review->state === 'approved' && $registry->blocks[$review->type]->isSent());
        $built = $approved->isEmpty() || ! self::runsCode() ? [] : $approved->map(self::address(...))->filter()->all();

        return $registry->reviewed(fn (BlockDefinition $block): string => $reviews[$block->type]->state ?? 'waiting', $built);
    }

    /**
     * Whether visitors get the blocks with code at all: the switch of the site.
     */
    private static function runsCode(): bool
    {
        // Not App\Site, which reads every setting: this is asked on each request.
        return Setting::read('site.runs_code_blocks', true) === true;
    }

    /**
     * Where the browser of a visitor finds the file of an approved block, or null when nobody built it. The file is written again when it is
     * missing, such as on a site that moved.
     */
    private static function address(self $review): ?string
    {
        $file = storage_path(self::FILES."/$review->hash.js");

        // When it cannot be written, the block stays held, and the page has its fallback.
        return is_file($file) || rescue(fn (): bool => self::serve($review, $file), false) === true ? self::ADDRESS."/$review->hash.js" : null;
    }

    /**
     * Write the built file of a block for the web server. The answer is read again, under the lock that withdraw() waits for: a visitor may have
     * asked for the page just before a refusal, and must not put back what it took away.
     */
    private static function serve(self $review, string $file): bool
    {
        return DB::transaction(function () use ($review, $file): bool {
            $isApproved = self::query()->where(['type' => $review->type, 'hash' => $review->hash, 'state' => 'approved'])->lockForUpdate()->first() !== null && self::runsCode();
            $built = $isApproved ? BlockVersion::query()->where(['type' => $review->type, 'hash' => $review->hash])->value('built') : null;

            if ($built === null) {
                return false;
            }

            File::ensureDirectoryExists(dirname($file));
            File::replace($file, $built, 0644);

            return true;
        });
    }

    /**
     * Take away from the web server the files that no visitor gets any more, once the change that is open is stored.
     *
     * @param  BlockRegistry|null  $registry  also those of the blocks that are not in it, which somebody took from the disk by hand. Not during a change of the blocks
     */
    public static function withdraw(?BlockRegistry $registry = null): void
    {
        DB::afterCommit(fn () => DB::transaction(function () use ($registry): void {
            // First the lock: whoever writes a file has it.
            $approved = self::query()->where('state', 'approved')->orderBy('type')->lockForUpdate()->get()
                ->filter(fn (self $review): bool => $registry === null || ($registry->blocks[$review->type] ?? null)?->hash === $review->hash);
            $served = self::runsCode() ? $approved->pluck('hash')->all() : [];

            File::delete(array_filter(glob(storage_path(self::FILES).'/*.js') ?: [], fn (string $file): bool => ! in_array(basename($file, '.js'), $served, true)));
        }));
    }

    /**
     * How many blocks visitors get although the checks did not pass when they last ran, such as after an update with stricter rules. An
     * administrator decides: one browser that fails takes nothing from visitors.
     */
    public static function failing(BlockRegistry $registry): int
    {
        $approved = array_filter($registry->blocks, fn (BlockDefinition $block): bool => $block->isSent() && $block->review === 'approved');

        // Most sites have none, and the dashboard asks each time.
        return $approved === [] ? 0 : self::query()->whereIn('type', array_keys($approved))->whereNotNull('violations')->get()
            ->filter(fn (self $review): bool => $review->violations !== [] && $approved[$review->type]->hash === $review->hash)
            ->count();
    }

    /**
     * Note who sent these blocks. A new content waits, and the same one keeps its answer. What was removed or needs no approval any more is
     * forgotten, so it waits when it comes back. With a block that is removed go its versions.
     *
     * @param  array<string, BlockDefinition|null>  $blocks  by type, as the Installer put them in place
     */
    public static function ask(array $blocks): void
    {
        $sent = array_filter($blocks, fn (?BlockDefinition $block): bool => $block?->hash !== null);

        DB::transaction(function () use ($blocks, $sent): void {
            self::query()->whereIn('type', array_keys(array_diff_key($blocks, $sent)))->delete();
            BlockVersion::query()->whereIn('type', array_keys(array_filter($blocks, is_null(...))))->delete();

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
                        'violations' => null,
                    ]);
                }
            }

            self::withdraw();
        });
    }

    /**
     * What the checks said of a block with code, for who wrote it.
     *
     * @return array{checks: 'not_run'|'passed'|'failed', violations?: list<array{file: string, path: string, rule: string, message: string}>}
     */
    public static function checksOf(BlockDefinition $block, ?self $review): array
    {
        $violations = $review?->hash === $block->hash ? $review?->violations : null;

        return match ($violations) {
            null => ['checks' => 'not_run'],
            [] => ['checks' => 'passed'],
            default => ['checks' => 'failed', 'violations' => $violations],
        };
    }

    /**
     * The answer of the administrator who is signed in, for exactly this content.
     *
     * @param  'approved'|'refused'  $state
     */
    public static function answer(BlockDefinition $block, string $state): void
    {
        self::note($block, ['state' => $state, 'reviewer_id' => Auth::id(), 'reviewed_at' => now()]);
        app()->forgetInstance(BlockRegistry::class);
    }

    /**
     * The same for a block with code: it is approved with the file that its source was built into, and both are kept.
     *
     * @param  array<string, string>  $files  the content of the three files of this block
     */
    public static function run(BlockDefinition $block, array $files, string $built): void
    {
        DB::transaction(function () use ($block, $files, $built): void {
            BlockVersion::keep($block, $files, $built);
            self::answer($block, 'approved');
        });
    }

    /**
     * Keep something about exactly this content.
     *
     * @param  array<string, mixed>  $values
     */
    public static function note(BlockDefinition $block, array $values): void
    {
        DB::transaction(function () use ($block, $values): void {
            // Who sent another content did not send this one.
            self::query()->where('type', $block->type)->whereNot('hash', $block->hash)->delete();
            // Nobody sent what somebody put on the disk, so there may be no row yet.
            self::query()->firstOrNew(['type' => $block->type], ['state' => 'waiting'])->fill(['hash' => $block->hash, ...$values])->save();
            self::withdraw();
        });
    }
}
