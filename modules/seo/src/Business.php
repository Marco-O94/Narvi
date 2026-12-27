<?php

namespace Narvi\Seo;

use App\Models\Page;
use App\Models\Setting;
use App\RevisionConflict;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * The facts of the business, written once. Whoever writes them checks them with rules().
 *
 * A page is stored by its id, so that it can move, and read and written by its path.
 */
final readonly class Business
{
    /** Who runs the site, how to reach them, and how they work. */
    public const array PAGES = ['about_page', 'contact_page', 'policies_page'];

    private const string KEY = 'seo.business';

    private const array DAYS = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];

    /**
     * @param  int  $revision  goes up by one with each change, 0 before the first
     * @param  array<string, mixed>  $facts  by the names of rules(). A page is its id, and what nobody filled in is null or an empty list
     */
    private function __construct(public int $revision, public array $facts) {}

    public static function current(): self
    {
        $stored = json_decode((string) json_encode(Setting::read(self::KEY)), true) ?? [];

        return new self($stored['revision'] ?? 0, self::withFloats([
            ...self::defaults(),
            ...array_intersect_key($stored['facts'] ?? [], self::defaults()),
        ]));
    }

    public function isEmpty(): bool
    {
        return $this->facts === self::defaults();
    }

    /**
     * The facts as people and agents read them, with the path of each page. Null for one that was deleted.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [...$this->facts, ...$this->pages()];
    }

    /**
     * @param  bool  $published  only those that visitors see
     * @param  bool  $trashed  also those that were deleted
     * @return array<string, string|null> the path of each of PAGES
     */
    public function pages(bool $published = false, bool $trashed = false): array
    {
        $ids = Arr::only($this->facts, self::PAGES);
        $paths = array_filter($ids) === [] ? [] : Page::query()->whereKey(array_filter($ids))
            ->when($published, fn ($query) => $query->whereNotNull('published_at'))
            // Not when another page has taken its path: that one would seem to be chosen.
            ->when($trashed, fn ($query) => $query->withTrashed()->where(fn ($query) => $query
                ->whereNull('deleted_at')->orWhereNotIn('path', Page::query()->select('path'))))
            ->pluck('path', 'id')->all();

        return array_map(fn (?int $id): ?string => $paths[$id ?? 0] ?? null, $ids);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        // PostgreSQL refuses NUL characters and text that is not UTF-8, which does not match a pattern with /u.
        $text = ['bail', 'nullable', 'string', 'regex:/^\P{Cc}*$/Du', 'max:255'];
        $time = 'date_format:H:i';

        return [
            'kind' => ['in:organization,local_business'],
            'name' => $text,
            'legal_name' => $text,
            'tax_number' => $text,
            'street' => $text,
            'postal_code' => $text,
            'city' => $text,
            'region' => $text,
            'country' => ['bail', 'nullable', 'string', 'regex:/^[A-Z]{2}$/D'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'telephone' => ['bail', 'nullable', 'string', 'regex:~^\+?[0-9][0-9 ()/.-]{3,29}$~D'],
            'email' => [...$text, 'email'],
            'hours' => ['array', 'list', 'max:28'],
            'hours.*' => ['array:days,opens,closes'],
            'hours.*.days' => ['required', 'array', 'list'],
            'hours.*.days.*' => [Rule::in(self::DAYS)],
            'hours.*.opens' => ['required', $time],
            'hours.*.closes' => ['required', $time, 'different:hours.*.opens'],
            'exceptions' => ['array', 'list', 'max:50'],
            'exceptions.*' => ['array:from,to,opens,closes'],
            'exceptions.*.from' => ['required', 'date_format:Y-m-d'],
            'exceptions.*.to' => ['required', 'date_format:Y-m-d', 'after_or_equal:exceptions.*.from'],
            'exceptions.*.opens' => ['nullable', $time, 'required_with:exceptions.*.closes'],
            'exceptions.*.closes' => ['nullable', $time, 'required_with:exceptions.*.opens', 'different:exceptions.*.opens'],
            'profiles' => ['array', 'list', 'max:20'],
            'profiles.*' => ['bail', 'required', 'string', 'regex:/^[^\p{Cc}\s]*$/Du', 'max:255', 'url:https', 'distinct'],
            ...array_fill_keys(self::PAGES, [...$text, Rule::exists('pages', 'path')->withoutTrashed()]),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'country.regex' => __('The country must be its code of two capital letters, such as IT.'),
            'telephone.regex' => __('The telephone must be a number with its prefix, such as +39 06 1234567.'),
            'hours.*.closes.different' => __('The opening and the closing time must be different.'),
            'exceptions.*.closes.different' => __('The opening and the closing time must be different.'),
            ...array_fill_keys(array_map(fn (string $name): string => "$name.exists", self::PAGES), __('No page has this path.')),
        ];
    }

    /**
     * Store some of the facts, once checked. The others stay as they are.
     *
     * @param  array<string, mixed>  $facts  by the names of rules()
     * @return int the revision the facts have now
     */
    public static function save(array $facts, int $revision): int
    {
        return DB::transaction(function () use ($facts, $revision): int {
            // Before the first change there is no row to lock, and two writers would both go on.
            Setting::query()->insertOrIgnore(['key' => self::KEY, 'value' => '{}']);
            Setting::query()->lockForUpdate()->findOrFail(self::KEY);
            $current = self::current();
            RevisionConflict::check('site', $revision, $current->revision, 'seo_get_business');

            $pages = Arr::only($facts, self::PAGES);
            $ids = Page::query()->whereIn('path', array_filter($pages))->pluck('id', 'path')->all();

            $new = self::withFloats([
                ...$current->facts,
                ...array_intersect_key($facts, self::defaults()),
                ...array_map(fn (?string $path): ?int => $ids[$path ?? ''] ?? null, $pages),
            ]);

            // Not "==", for which the postal codes "100" and "00100" are the same number. PostgreSQL gives the keys of a row in its
            // own order.
            if (Arr::sortRecursive(Arr::dot($new)) === Arr::sortRecursive(Arr::dot($current->facts))) {
                return $revision;
            }

            Setting::write(self::KEY, ['revision' => $revision + 1, 'facts' => $new]);

            return $revision + 1;
        });
    }

    /**
     * In JSON a whole coordinate comes back as an integer, and a form sends a text.
     *
     * @param  array<string, mixed>  $facts
     * @return array<string, mixed>
     */
    private static function withFloats(array $facts): array
    {
        return [...$facts, ...array_map(fn (mixed $value): ?float => $value === null ? null : (float) $value, Arr::only($facts, ['latitude', 'longitude']))];
    }

    /**
     * @return array<string, mixed>
     */
    private static function defaults(): array
    {
        return [
            'kind' => 'organization',
            ...array_fill_keys(['name', 'legal_name', 'tax_number', 'street', 'postal_code', 'city', 'region', 'country', 'latitude', 'longitude', 'telephone', 'email'], null),
            'hours' => [],
            'exceptions' => [],
            'profiles' => [],
            ...array_fill_keys(self::PAGES, null),
        ];
    }
}
