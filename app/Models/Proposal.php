<?php

namespace App\Models;

use App\RevisionConflict;
use App\Site;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

/**
 * A version of a public page that an agent left next to it, for a person to accept or refuse. A page has at most one.
 *
 * Only leave() writes one. It never changes: another one takes its place, with another id, so that a person accepts what they read.
 *
 * @property int $id
 * @property int $page_id
 * @property int $revision the one of the page that it is based on
 * @property stdClass $content the fields of the page, but for whether it is public
 * @property bool $keep_redirect whether visitors of the path of today are sent to the new one
 * @property int|null $user_id who left it, null for a command or the local MCP server
 * @property string|null $token_name the access token that left it, over HTTP
 * @property Carbon $created_at
 * @property-read User|null $user
 */
#[Fillable(['page_id', 'revision', 'content', 'keep_redirect', 'user_id', 'token_name'])]
class Proposal extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        // Not "array": it would turn the empty props {} of a block into [], which no block accepts.
        return ['content' => 'object', 'keep_redirect' => 'boolean'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * How Narvi\Core\Blocks\Installer names the blocks of the version that waits next to the page at this path.
     */
    public static function owner(string $path): string
    {
        return "proposed version of page $path";
    }

    /**
     * Leave the unsaved, checked change of a public page next to it, in place of the one that waits there.
     */
    public static function leave(Page $page, bool $keepRedirect): self
    {
        return DB::transaction(function () use ($page, $keepRedirect): self {
            RevisionConflict::check('page', $page->revision, Page::query()->lockForUpdate()->find($page->id, ['id', 'revision'])?->revision);
            self::query()->where('page_id', $page->id)->delete();

            return self::query()->create([
                'page_id' => $page->id,
                'revision' => $page->revision,
                'content' => Arr::except($page->only($page->getFillable()), 'published_at'),
                'keep_redirect' => $keepRedirect,
                ...Revision::author(),
            ]);
        });
    }

    /**
     * Put it in the place of the page, for everyone. Refused when the page has changed since.
     *
     * @param  Page  $page  already filled with the content, and checked with publicationViolations()
     */
    public function accept(Page $page): void
    {
        RevisionConflict::check('page', $this->revision, $page->revision);

        DB::transaction(function () use ($page): void {
            // Two persons may press at once: the one who comes second finds nothing to accept.
            self::query()->lockForUpdate()->findOrFail($this->id);
            $page->save(['summary' => $this->summary(), 'keep_redirect' => $this->keep_redirect]);
            $this->delete();
        });
    }

    private function summary(): string
    {
        return 'accepted a proposed version'.($this->token_name === null ? '' : ' of "'.Str::limit($this->token_name, 100).'"');
    }

    /**
     * What a person has to look at before they accept it, also what a picture of the page does not show, such as the address of a link.
     *
     * @return array{fields: list<array{name: string, from: string|null, to: string|null}>, blocks: list<array{id: string, type: string, change: 'added'|'removed'|'changed', props: list<array{name: string, from: string|null, to: string|null}>}>, moved: bool}
     */
    public function changes(Page $page): array
    {
        $from = self::blocksOf($page->blocks);
        $to = self::blocksOf($this->content->blocks);
        $blocks = [];

        foreach ($to + $from as $id => $block) {
            $props = [
                ...isset($from[$id], $to[$id]) ? self::differences(['type of the block' => $from[$id]['type']], ['type of the block' => $to[$id]['type']]) : [],
                ...self::differences($from[$id]['values'] ?? [], $to[$id]['values'] ?? []),
            ];

            if ($props !== [] || ! isset($from[$id], $to[$id])) {
                $blocks[] = [
                    'id' => (string) $id,
                    'type' => $block['type'],
                    'change' => match (true) {
                        ! isset($from[$id]) => 'added',
                        ! isset($to[$id]) => 'removed',
                        default => 'changed',
                    },
                    'props' => $props,
                ];
            }
        }

        $fields = self::differences(
            Arr::except($page->only(array_keys((array) $this->content)), 'blocks'),
            Arr::except((array) $this->content, 'blocks'),
        );

        foreach ($fields as &$field) {
            // Nobody knows a group by its name.
            if ($field['name'] === 'translation_group') {
                $field = ['name' => 'versions in other languages', 'from' => self::pathsOf($page->group(), $page), 'to' => self::pathsOf($field['to'] ?? (string) $page->id, $page)];
            }
        }

        // The order of the blocks that are in both, each with the block it is in and its place there.
        $order = fn (array $blocks, array $others): array => array_map(fn (array $block): string => $block['parent'], array_intersect_key($blocks, $others));

        return [
            'fields' => $fields,
            'blocks' => $blocks,
            'moved' => $order($from, $to) !== $order($to, $from),
        ];
    }

    /**
     * The paths of the pages in a group, without this page.
     */
    private static function pathsOf(string $group, Page $page): ?string
    {
        return implode(', ', array_column(Page::versionsOf([$page->id => $group], Site::current())[$page->id], 'path')) ?: null;
    }

    /**
     * Every block at any depth, by id, from top to bottom.
     *
     * @param  list<stdClass>  $blocks
     * @return array<array-key, array{type: string, parent: string, values: array<string, mixed>}>
     */
    private static function blocksOf(array $blocks, string $parent = ''): array
    {
        $found = [];

        foreach ($blocks as $block) {
            $found += [$block->id => ['type' => $block->type, 'parent' => $parent.'/'.($block->slot ?? ''), 'values' => (array) $block->props]];
            $found += self::blocksOf($block->children, $block->id);
        }

        return $found;
    }

    /**
     * @param  array<string, mixed>  $from
     * @param  array<string, mixed>  $to
     * @return list<array{name: string, from: string|null, to: string|null}>
     */
    private static function differences(array $from, array $to): array
    {
        $text = fn (mixed $value): ?string => $value === null || is_string($value) ? $value : (string) json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $differences = [];

        foreach (array_keys($from + $to) as $name) {
            [$old, $new] = [$from[$name] ?? null, $to[$name] ?? null];

            if (! Revision::sameJson((string) json_encode($old), (string) json_encode($new))) {
                $differences[] = ['name' => $name, 'from' => $text($old), 'to' => $text($new)];
            }
        }

        return $differences;
    }
}
