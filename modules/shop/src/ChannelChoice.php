<?php

namespace Narvi\Shop;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Whether a category, or one product, goes to a sales channel. The last one that does not wait holds, and the others are the history: a row is
 * never changed. Without any, nothing goes there. What an agent asks for waits until an administrator confirms it.
 *
 * @property int $id
 * @property string $channel a key of Channel::ALL
 * @property int|null $category_id
 * @property int|null $product_id one of the two
 * @property 'in'|'out'|'category' $choice "category" only for a product, which then goes where its category goes
 * @property string $reason
 * @property string|null $policy the address of the rule of the channel
 * @property bool $by_agent
 * @property bool $waits
 * @property int|null $user_id who chose or confirmed it
 * @property Carbon|null $created_at
 * @property-read User|null $user
 */
#[Table('shop_channel_choices')]
#[Fillable(['channel', 'category_id', 'product_id', 'choice', 'reason', 'policy', 'by_agent', 'waits', 'user_id'])]
class ChannelChoice extends Model
{
    public const UPDATED_AT = null;

    /** The reasons that Narvi writes itself, in hold(). Stored in English, and never those of a person. */
    private const array OWN_REASONS = [
        'kept' => 'It stays as it was, because an AI agent changed the category or published the product.',
        'asked' => 'An AI agent changed the category or published the product.',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['by_agent' => 'boolean', 'waits' => 'boolean'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The rules of one row of decide(). "category" is a slug and "product" an id.
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        return [
            'choices' => ['required', 'array', 'list', 'max:100'],
            'choices.*' => ['array:category,product,choice,reason,policy'],
            'choices.*.category' => ['bail', 'required_without:choices.*.product', 'prohibits:choices.*.product', 'string', 'max:255', 'not_regex:/\x00/', 'distinct'],
            'choices.*.product' => ['bail', 'integer:strict', 'distinct'],
            'choices.*.choice' => ['bail', 'required', Rule::in(['in', 'out', 'category'])],
            'choices.*.reason' => ['bail', 'required', 'string', 'regex:/^[^\x00]*$/Du', 'max:500'],
            'choices.*.policy' => ['bail', 'nullable', 'string', 'regex:/^\P{Cc}*$/Du', 'url:https', 'max:2000'],
        ];
    }

    /**
     * Choose for some categories and products, all or none.
     *
     * @param  list<array{category?: string, product?: int, choice: 'in'|'out'|'category', reason: string, policy?: string|null}>  $rows  checked with rules()
     * @param  int|null  $user  null for an agent, whose choices wait
     * @return list<array{of: string|int|null, now: string|null, choice: string, waits: bool}> "of" is the category or the product that was sent
     *
     * @throws ValidationException
     */
    public static function decide(string $channel, array $rows, ?int $user): array
    {
        return DB::transaction(function () use ($channel, $rows, $user): array {
            $categories = Category::query()->whereIn('slug', array_column($rows, 'category'))->pluck('id', 'slug');
            // An id too large for the column is an unknown product, not a database error.
            $products = Product::query()->whereKey(array_filter(array_column($rows, 'product'), fn (int $id): bool => $id > 0))->pluck('id', 'id');
            $current = self::current($channel);
            $errors = [];
            $answers = [];

            foreach ($rows as $index => $row) {
                $kind = isset($row['product']) ? 'product' : 'category';
                $id = $kind === 'product' ? $products[$row['product']] ?? null : $categories[$row['category'] ?? ''] ?? null;

                if ($id === null) {
                    $errors["choices.$index.$kind"] = __($kind === 'product' ? 'No product has this id.' : 'No category has this name in its address.');
                } elseif ($kind === 'category' && $row['choice'] === 'category') {
                    $errors["choices.$index.choice"] = __('A category is in or out. Only a product can follow its category.');
                } else {
                    $now = $current[$kind][$id] ?? null;
                    $waits = $user === null && $now !== $row['choice'];
                    $about = ['channel' => $channel, "{$kind}_id" => $id];

                    self::query()->where([...$about, 'waits' => true])->delete();

                    if ($user !== null || $waits) {
                        self::query()->create([...$about, ...Arr::only($row, ['choice', 'reason', 'policy']), 'by_agent' => $user === null, 'waits' => $waits, 'user_id' => $user]);
                    }

                    $answers[] = ['of' => $row[$kind] ?? null, 'now' => $now, 'choice' => $row['choice'], 'waits' => $waits];
                }
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            return $answers;
        });
    }

    /**
     * Leave a product where it was in each channel, after an agent moved it to another category or published it. Where it would follow its category
     * to or from a channel, it keeps the present choice as its own, and following the category waits for an administrator.
     *
     * @param  int|null  $before  the category in which visitors saw it, null when they did not
     * @return list<string> the channels in which something waits
     */
    public static function hold(Product $product, ?int $before): array
    {
        $held = [];

        foreach ($product->published_at === null ? [] : array_keys(Channel::ALL) as $channel) {
            $current = self::current($channel);
            $was = ($current['category'][$before] ?? 'out') === 'in';

            if (isset($current['product'][$product->id]) || $was === (($current['category'][$product->category_id] ?? 'out') === 'in')) {
                continue;
            }

            $about = ['channel' => $channel, 'product_id' => $product->id];
            self::query()->create([...$about, 'choice' => $was ? 'in' : 'out', 'reason' => self::OWN_REASONS['kept']]);

            // What an agent asked for this product before is still the question.
            if (self::query()->where([...$about, 'waits' => true])->doesntExist()) {
                self::query()->create([...$about, 'choice' => 'category', 'reason' => self::OWN_REASONS['asked'], 'by_agent' => true, 'waits' => true]);
            }

            $held[] = $channel;
        }

        return $held;
    }

    /**
     * Let what an agent asked for hold from now on.
     */
    public function accept(int $user): void
    {
        DB::transaction(function () use ($user): void {
            // Two people can press at once, and an agent can have taken it back: then it is not there any more.
            if (self::query()->whereKey($this->id)->where('waits', true)->delete() === 0) {
                throw ValidationException::withMessages(['choice' => __('This is no longer what the agent asks for. Nothing was saved: reload to see it.')]);
            }

            // A new row, because the last one holds.
            self::query()->create([...$this->only(['channel', 'category_id', 'product_id', 'choice', 'reason', 'policy', 'by_agent']), 'waits' => false, 'user_id' => $user]);
        });
    }

    /**
     * What holds for a channel, by id.
     *
     * @return array{category: array<int, string>, product: array<int, string>} without the products that follow their category
     */
    public static function current(string $channel): array
    {
        $rows = self::query()->where('channel', $channel)->where('waits', false)->distinct(['category_id', 'product_id'])
            ->orderBy('category_id')->orderBy('product_id')->orderByDesc('id')->get(['category_id', 'product_id', 'choice']);

        return [
            'category' => $rows->whereNotNull('category_id')->pluck('choice', 'category_id')->all(),
            'product' => $rows->whereNotNull('product_id')->where('choice', '!=', 'category')->pluck('choice', 'product_id')->all(),
        ];
    }

    /**
     * For the panel: what waits and the history of these categories or products, the newest first.
     *
     * @param  'category_id'|'product_id'  $column
     * @param  list<int>  $ids
     * @return Collection<int, self>
     */
    public static function of(string $column, array $ids): Collection
    {
        return self::query()->whereIn($column, $ids)->with('user')->orderByDesc('id')->get();
    }

    /**
     * @param  Collection<int, self>  $rows  of one category or product in one channel, from of()
     * @return array{choice: string|null, waiting: array<string, mixed>|null, history: list<array<string, mixed>>}
     */
    public static function shown(Collection $rows): array
    {
        $shown = fn (self $row): array => [
            ...$row->only(['id', 'choice', 'policy', 'by_agent']),
            'reason' => in_array($row->reason, self::OWN_REASONS, true) ? __($row->reason) : $row->reason,
            'by' => $row->user?->name,
            'at' => $row->created_at?->toIso8601String(),
        ];
        $held = $rows->where('waits', false)->values();
        $waiting = $rows->firstWhere('waits', true);

        return [
            'choice' => $held->first()?->choice,
            'waiting' => $waiting === null ? null : $shown($waiting),
            'history' => array_values($held->take(20)->map($shown)->all()),
        ];
    }
}
