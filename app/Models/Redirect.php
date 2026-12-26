<?php

namespace App\Models;

use App\Rules\PagePath;
use App\Rules\RedirectPath;
use Closure;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * An old path of a page, or one an administrator chose, which sends visitors to where the page is now, or says that it is gone.
 *
 * It leads to a page and not to an address. So it cannot leave the site, and it follows a page that moves again: there is
 * no chain and no loop. Only App\Models\Page, add() and import() write it.
 *
 * @property int $id
 * @property string $path as form() gives it
 * @property int|null $page_id null means that what was there was removed on purpose
 * @property Carbon|null $created_at
 * @property-read Page|null $page
 */
#[Fillable(['path', 'page_id'])]
class Redirect extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return BelongsTo<Page, $this>
     */
    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class);
    }

    /** The names with which an old site, such as one of WordPress, chose the page in the query of "/". */
    public const array QUERIES = ['p', 'page_id', 'cat'];

    /** Such an address, with one of QUERIES. */
    public const string QUERY = '~^/\?(p|page_id|cat)=\d{1,18}$~D';

    /**
     * The one form in which a path is stored and looked up: decoded once, no slash at the end, the case kept, and without
     * the "/index.php" of an old site, which never arrives here. Null for what no path can hold, such as a control character,
     * which PostgreSQL may refuse even in a comparison.
     */
    public static function form(string $path): ?string
    {
        // A space that belongs to the path is written as "%20": any other was typed by mistake.
        $path = '/'.trim(rawurldecode(trim($path, ' ')), '/');
        $path = (string) preg_replace('~^/index\.php/+~', '/', $path);

        return preg_match('/^\P{Cc}*$/Du', $path) === 1 ? $path : null;
    }

    /**
     * Whether a path has a long word of letters and digits, which can be a secret, such as the one of an order or of a file: nobody may write such a path
     * down or send it on.
     */
    public static function mayHoldSecret(string $path): bool
    {
        return preg_match('/(?=[a-z]*[A-Z0-9])[A-Za-z0-9]{32}/', $path) === 1;
    }

    /**
     * Those that people see. The one of a page in the trash is not shown, and comes back with the page.
     *
     * @return Builder<self>
     */
    public static function shown(): Builder
    {
        return self::query()->where(fn (Builder $query) => $query->whereNull('page_id')->orWhereHas('page'));
    }

    /**
     * Those that visitors meet: the ones to a public page, and those that say that a page is gone.
     *
     * @return Builder<self>
     */
    public static function working(): Builder
    {
        return self::query()->where(fn (Builder $query) => $query->whereNull('page_id')->orWhereHas('page', fn (Builder $page) => $page->whereNotNull('published_at')));
    }

    /**
     * For a redirect written by hand. "target" is the path that a page has now, and what is stored is the page. In its place,
     * "gone" says that nothing replaces the old address.
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        return [
            'path' => ['bail', 'required', new RedirectPath, function (string $attribute, string $value, Closure $fail): void {
                // Nobody sees the redirect of a page in the trash, so it does not hold the path.
                if (Page::query()->where('path', self::form($value))->exists() || self::shown()->where('path', self::form($value))->exists()) {
                    $fail(__('A page or another redirect uses this path.'));
                }
            }],
            'target' => ['bail', 'nullable', 'required_unless:gone,true', 'prohibited_if:gone,true', new PagePath, Rule::exists('pages', 'path')->withoutTrashed()],
            'gone' => ['boolean:strict'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'target.required_unless' => __('The target field is required, unless the old address is gone for good.'),
            'target.prohibited_if' => __('An address that is gone for good has no target.'),
            'target.exists' => __('No page has this path.'),
        ];
    }

    /**
     * Once checked with rules().
     *
     * @param  string|null  $target  null when the old address is gone for good
     */
    public static function add(string $path, ?string $target): self
    {
        return self::query()->updateOrCreate(
            ['path' => self::form($path)],
            ['page_id' => $target === null ? null : Page::query()->where('path', $target)->valueOrFail('id')],
        );
    }

    /**
     * Check and add many: all of them, or none when one is wrong.
     *
     * @param  array<int, array<mixed>>  $rows  what rules() names
     * @return array<int, array<string, string>> why, by the key of the row and the name of the field
     */
    public static function import(array $rows, bool $dryRun): array
    {
        return DB::transaction(function () use ($rows, $dryRun): array {
            $errors = [];
            $seen = [];

            foreach ($rows as $key => $row) {
                $messages = Validator::make($row, self::rules(), self::messages())->errors()->messages();
                $path = is_string($row['path'] ?? null) ? self::form($row['path']) : null;

                if ($path !== null && isset($seen[$path])) {
                    $messages['path'] ??= ['Another row has the same path.'];
                }

                $seen[$path ?? ''] = true;

                if ($messages !== []) {
                    $errors[$key] = array_map(fn (array $messages): string => $messages[0], $messages);
                }
            }

            foreach ($errors === [] && ! $dryRun ? $rows : [] as $row) {
                // A blank target passes the rules when "gone" is true.
                self::add($row['path'], ($row['gone'] ?? false) ? null : $row['target']);
            }

            return $errors;
        });
    }

    /**
     * What a visitor of an old path meets: a redirect to a public page, or one whose "page" is null, which means gone. Null
     * when nothing is there. Ask only when no page is public at the path.
     */
    public static function at(string $path): ?self
    {
        $path = self::form($path);

        return $path === null ? null : self::working()->where('path', $path)->with('page:id,path')->first();
    }
}
