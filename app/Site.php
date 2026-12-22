<?php

namespace App;

use App\Models\Revision;
use App\Models\Setting;
use App\Rules\LanguageTag;
use App\Rules\LibraryImage;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;
use Narvi\Core\Blocks\Violation;
use Narvi\Core\Pages\PageValidator;
use stdClass;

/**
 * What every page of the public site shares, stored in the settings table.
 *
 * Every writer checks the text with rules() and the lists of blocks and the theme with violations(), and first compares the
 * revision its change is based on with App\RevisionConflict.
 */
final readonly class Site
{
    /** The settings that are lists of blocks. */
    public const array BLOCKS = ['header', 'footer'];

    /**
     * @param  list<stdClass>  $header
     * @param  list<stdClass>  $footer
     * @param  string|null  $share_image  the address of an image of the media library, for the pages that have none
     * @param  bool  $discourage_search  asks search engines to leave out every page
     * @param  stdClass  $theme  the look of the public site, as schemas/theme.json describes it
     * @param  int  $revision  goes up by one with each change, 0 before the first
     */
    private function __construct(
        public string $name,
        public ?string $description,
        public string $language,
        public ?string $share_image,
        public bool $discourage_search,
        public array $header,
        public array $footer,
        public stdClass $theme,
        public int $revision,
    ) {}

    public static function current(): self
    {
        $stored = Setting::query()->where('key', 'like', 'site.%')->get()->pluck('value', 'key');

        $description = $stored['site.description'] ?? '';

        return new self(
            name: $stored['site.name'] ?? config('app.name'),
            description: $description === '' ? null : $description,
            language: $stored['site.language'] ?? str_replace('_', '-', app()->getLocale()),
            share_image: ($stored['site.share_image'] ?? '') ?: null,
            discourage_search: $stored['site.discourage_search'] ?? false,
            header: $stored['site.header'] ?? [],
            footer: $stored['site.footer'] ?? [],
            theme: Theme::fromStored($stored['site.theme'] ?? null),
            revision: $stored['site.revision'] ?? 0,
        );
    }

    /**
     * The address of a path for those outside the site, such as a search engine. From APP_URL and not from the request, whose host may be
     * an alias, and which behind a proxy that ends TLS starts with http://.
     */
    public static function url(string $path): string
    {
        return rtrim(config('app.url'), '/').$path;
    }

    /**
     * @return array<string, list<ValidationRule|string>>
     */
    public static function rules(): array
    {
        // PostgreSQL refuses NUL characters in text.
        $noNul = 'not_regex:/\x00/';

        return [
            'name' => ['required', 'string', 'max:255', $noNul],
            'description' => ['nullable', 'string', 'max:500', $noNul],
            'language' => ['required', new LanguageTag],
            'share_image' => ['nullable', new LibraryImage],
            'discourage_search' => ['sometimes', 'boolean:strict'],
        ];
    }

    /**
     * @param  array<string, mixed>  $values  by the names of the properties above
     * @return list<Violation> with the name of the list, or "theme", as the file
     */
    public static function violations(array $values, PageValidator $validator): array
    {
        $violations = [];

        foreach (array_intersect(self::BLOCKS, array_keys($values)) as $list) {
            foreach ($validator->check($values[$list]) as $violation) {
                $violations[] = new Violation($list, $violation->path, $violation->rule, $violation->message, $violation->found);
            }
        }

        return array_key_exists('theme', $values) ? [...$violations, ...Theme::violations($values['theme'])] : $violations;
    }

    /**
     * What the site was at a revision, by the names of the properties above.
     *
     * @return array<string, mixed>|null
     */
    public static function at(int $revision): ?array
    {
        $values = Revision::content(null, $revision);

        // A state from before the themes had the default one: without it, restoring that state would keep the theme of today.
        return $values === null ? null : $values + ['theme' => Theme::defaults()];
    }

    /**
     * Store some of the settings, once checked. The others stay as they are.
     *
     * Refused when the site is no longer at the revision of this object. The state it had goes to the history.
     *
     * @param  array<string, mixed>  $values  by the names of the properties above
     * @param  string|null  $summary  for the history, by default the names of what changed
     * @return int the revision the site has now
     */
    public function save(array $values, ?string $summary = null): int
    {
        return DB::transaction(function () use ($values, $summary): int {
            // Before the first change there is no row to lock, and two writers would both go on.
            Setting::query()->insertOrIgnore(['key' => 'site.revision', 'value' => '0']);
            RevisionConflict::check('site', $this->revision, Setting::query()->lockForUpdate()->findOrFail('site.revision')->value);

            $state = array_diff_key(get_object_vars($this), ['revision' => null]);

            foreach ($values as $name => $value) {
                // The column takes no null, and an empty description means none.
                Setting::write("site.$name", $value ?? '');
            }

            $changed = array_keys(array_filter(
                $values,
                fn (mixed $value, string $name): bool => ! Revision::sameJson((string) json_encode($value === '' ? null : $value), (string) json_encode($state[$name])),
                ARRAY_FILTER_USE_BOTH,
            ));

            if ($changed === []) {
                return $this->revision;
            }

            Revision::record(null, $this->revision, $state, $summary ?? str_replace('_', ' ', implode(', ', $changed)).' changed');
            Setting::write('site.revision', $this->revision + 1);

            return $this->revision + 1;
        });
    }
}
