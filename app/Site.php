<?php

namespace App;

use App\Models\Media;
use App\Models\Page;
use App\Models\Revision;
use App\Models\Setting;
use App\Rules\LanguageTag;
use App\Rules\LibraryImage;
use App\Rules\VerificationCode;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Narvi\Core\Blocks\SchemaValidator;
use Narvi\Core\Blocks\Violation;
use Narvi\Core\Pages\PageValidator;
use stdClass;

/**
 * What every page of the public site shares, stored in the settings table.
 *
 * Every writer checks the text with rules(), the lists of blocks and the theme with violations(), and the dashboard with App\Dashboard, and first
 * compares the revision its change is based on with App\RevisionConflict.
 */
final readonly class Site
{
    /** The settings that are lists of blocks. */
    public const array BLOCKS = ['header', 'footer'];

    /**
     * The crawlers that /robots.txt names, by the setting that lets them in. The panel shows them. Those that open a page because a
     * person asked for it, such as ChatGPT-User, are left alone.
     *
     * @see https://developers.openai.com/api/docs/bots
     * @see https://support.claude.com/en/articles/8896518-does-anthropic-crawl-data-from-the-web-and-how-can-site-owners-block-the-crawler
     * @see https://docs.perplexity.ai/docs/resources/perplexity-crawlers
     * @see https://developers.google.com/crawling/docs/crawlers-fetchers/google-common-crawlers
     * @see https://support.apple.com/en-us/119829
     * @see https://commoncrawl.org/ccbot
     * @see https://developers.facebook.com/docs/sharing/webmasters/web-crawlers
     */
    public const array AI_CRAWLERS = [
        'allow_ai_search' => ['OAI-SearchBot', 'Claude-SearchBot', 'PerplexityBot'],
        'allow_ai_training' => ['GPTBot', 'ClaudeBot', 'Google-Extended', 'CCBot', 'Applebot-Extended', 'Bytespider', 'meta-externalagent'],
    ];

    /**
     * @param  array<string, bool>  $modules  the modules that somebody turned on or off. App\ModuleSwitch does it
     * @param  list<stdClass>  $header
     * @param  list<stdClass>  $footer
     * @param  stdClass  $languages  the other languages of the site, each with its "header" and "footer" when it does not show those above
     * @param  string|null  $share_image  the address of an image of the media library, for the pages that have none
     * @param  bool  $discourage_search  asks search engines to leave out every page
     * @param  string|null  $icon  the address of a square image of the media library, for the browser tab
     * @param  string|null  $google_verification  the code that proves to Google who owns the site
     * @param  string|null  $bing_verification  the same for Bing
     * @param  bool  $allow_ai_search  lets the crawlers of AI search read the site
     * @param  bool  $allow_ai_training  lets the crawlers that collect text to train AI models read the site
     * @param  bool  $person_publishes  refuses every call of the MCP server that would change what visitors see
     * @param  stdClass  $theme  the look of the public site, as schemas/theme.json describes it
     * @param  list<stdClass>|null  $dashboard  the sections of the dashboard of the panel, which App\Dashboard reads and checks. Null until somebody changes them
     * @param  int  $revision  goes up by one with each change, 0 before the first
     */
    private function __construct(
        public string $name,
        public ?string $description,
        public string $language,
        public ?string $share_image,
        public bool $discourage_search,
        public ?string $icon,
        public ?string $google_verification,
        public ?string $bing_verification,
        public bool $allow_ai_search,
        public bool $allow_ai_training,
        public bool $person_publishes,
        public array $modules,
        public array $header,
        public array $footer,
        public stdClass $languages,
        public stdClass $theme,
        public ?array $dashboard,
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
            icon: ($stored['site.icon'] ?? '') ?: null,
            // Not "?:", which would drop a code that is "0".
            google_verification: ($stored['site.google_verification'] ?? '') === '' ? null : $stored['site.google_verification'],
            bing_verification: ($stored['site.bing_verification'] ?? '') === '' ? null : $stored['site.bing_verification'],
            allow_ai_search: $stored['site.allow_ai_search'] ?? true,
            allow_ai_training: $stored['site.allow_ai_training'] ?? true,
            person_publishes: $stored['site.person_publishes'] ?? false,
            modules: (array) ($stored['site.modules'] ?? []),
            header: $stored['site.header'] ?? [],
            footer: $stored['site.footer'] ?? [],
            // An empty object comes back from the history as it was written, and from a release before this one as a list.
            languages: (object) ($stored['site.languages'] ?? []),
            theme: Theme::fromStored($stored['site.theme'] ?? null),
            dashboard: ($stored['site.dashboard'] ?? '') ?: null,
            revision: $stored['site.revision'] ?? 0,
        );
    }

    /**
     * The site as the pages in a language show it: with this language, its header and its footer. The description is written in the language
     * of the site, so a page in another one has only its own.
     *
     * @param  string|null  $language  as a page stores it, null for that of the site
     */
    public function in(?string $language): self
    {
        if ($language === null || $language === $this->language) {
            return $this;
        }

        $own = $this->languages->{$language} ?? new stdClass;

        return clone ($this, [
            'language' => $language,
            'description' => null,
            'header' => $own->header ?? $this->header,
            'footer' => $own->footer ?? $this->footer,
        ]);
    }

    /**
     * @return list<string> that of the site first
     */
    public function allLanguages(): array
    {
        return [$this->language, ...array_map(strval(...), array_keys((array) $this->languages))];
    }

    /**
     * The language of what is at a path: that of the page there, or else of the public pages that share the longest start of the path. That of
     * the site when there are none. For an address that no page has, such as one that does not exist or that of a module.
     */
    public function languageOf(string $path): string
    {
        $start = '';
        $starts = [];

        foreach (array_slice(array_filter(explode('/', str_replace("\0", '', $path)), fn (string $part): bool => $part !== ''), 0, 10) as $part) {
            $starts[] = $start .= "/$part";
        }

        $found = $starts === [] || (array) $this->languages === [] ? null : DB::selectOne(<<<'SQL'
            select pages.language
            from pages join jsonb_array_elements_text(?::jsonb) as start on pages.path = start or starts_with(pages.path, start || '/')
            where pages.published_at is not null and pages.deleted_at is null
            group by start, pages.language
            order by length(start) desc, bool_or(pages.path = start) desc, count(*) desc, pages.language nulls first
            limit 1
            SQL, [json_encode($starts, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE)]);

        return $found->language ?? $this->language;
    }

    /**
     * The path of the public home page in a language: the version of the one at "/", or "/" itself when there is none.
     */
    public static function home(string $language): string
    {
        $site = self::current();
        $versions = $language === $site->language || (array) $site->languages === [] ? [] : Page::query()->firstWhere('path', '/')?->versions($site) ?? [];

        // Not Page::alternates(), which is for search engines and leaves out what they may not list.
        return array_find($versions, fn (array $version): bool => $version['language'] === $language && $version['published'])['path'] ?? '/';
    }

    /**
     * Every list of blocks that the settings hold, by a name for who reads it.
     *
     * @return array<string, list<stdClass>>
     */
    public function lists(): array
    {
        $lists = ['header' => $this->header, 'footer' => $this->footer];

        foreach ((array) $this->languages as $language => $own) {
            foreach (array_intersect(self::BLOCKS, array_keys((array) $own)) as $list) {
                $lists["$list in $language"] = $own->{$list};
            }
        }

        return $lists;
    }

    /**
     * What lists() calls a list, for a person, and the address of the builder that changes it, for who can open that.
     *
     * @return array{name: string, href: string|null}
     */
    public static function place(string $list): array
    {
        [$part, $language] = [...explode(' in ', $list), null];

        return [
            'name' => "$part of the site".($language === null ? '' : ' in '.Languages::name($language)),
            'href' => Gate::allows('administer') ? route('admin.site.part.edit', ['part' => $part, ...$language === null ? [] : ['language' => $language]], absolute: false) : null,
        ];
    }

    /**
     * The other languages after a change that names only what changes: a language with null goes away, a "header" or a "footer" with null
     * becomes that of the site again.
     *
     * @param  mixed  $change  decoded JSON, such as {"en": {"header": [...]}, "de": null}. violations() refuses what is not
     */
    public function withLanguages(mixed $change): mixed
    {
        if (! $change instanceof stdClass) {
            return $change;
        }

        $languages = (array) $this->languages;

        foreach ((array) $change as $language => $own) {
            $languages[$language] = $own instanceof stdClass
                ? (object) array_filter([...(array) ($languages[$language] ?? []), ...(array) $own], fn (mixed $list): bool => $list !== null)
                : $own;
        }

        return (object) array_filter($languages, fn (mixed $own): bool => $own !== null);
    }

    /**
     * Whether the pages are also there as Markdown, with /llms.txt. Only AI services read them, so the choice about those counts.
     */
    public function offersMarkdown(): bool
    {
        return ! $this->discourage_search && $this->allow_ai_search;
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
            'icon' => ['nullable', new LibraryImage(square: max(MediaVariants::ICONS))],
            'google_verification' => ['nullable', new VerificationCode],
            'bing_verification' => ['nullable', new VerificationCode],
            'allow_ai_search' => ['sometimes', 'boolean:strict'],
            'allow_ai_training' => ['sometimes', 'boolean:strict'],
            'person_publishes' => ['sometimes', 'boolean:strict'],
        ];
    }

    /**
     * @param  array<string, mixed>  $values  by the names of the properties above
     * @param  bool  $restored  they come from the history: a language of then may be one that can no longer be chosen
     * @return list<Violation> with the name of the list, or "theme", as the file
     */
    public static function violations(array $values, PageValidator $validator, bool $restored = false): array
    {
        $violations = [];

        foreach (array_intersect(self::BLOCKS, array_keys($values)) as $list) {
            foreach ($validator->check($values[$list]) as $violation) {
                $violations[] = new Violation($list, $violation->path, $violation->rule, $violation->message, $violation->found);
            }
        }

        if (array_key_exists('language', $values) || array_key_exists('languages', $values)) {
            array_push($violations, ...self::languageViolations($values, $validator, $restored));
        }

        return array_key_exists('theme', $values) ? [...$violations, ...Theme::violations($values['theme'])] : $violations;
    }

    /**
     * @param  array<string, mixed>  $values
     * @return list<Violation>
     */
    private static function languageViolations(array $values, PageValidator $validator, bool $restored): array
    {
        $site = self::current();
        $main = $values['language'] ?? $site->language;
        // A null is a wrong value, and not one that is left out.
        $languages = array_key_exists('languages', $values) ? $values['languages'] : $site->languages;
        $refuse = fn (string $path, string $message, mixed $found = null): Violation => new Violation('languages', $path, 'language', $message, $found);

        if (! $languages instanceof stdClass) {
            return [$refuse('', 'The other languages must be an object by language, such as {"en": {}}.')];
        }

        $violations = [];
        $seen = [strtolower(is_string($main) ? $main : '') => true];

        foreach ((array) $languages as $language => $own) {
            $language = (string) $language;
            $path = SchemaValidator::pointer($language);

            $unknown = $restored ? '' : Validator::make(['language' => $language], ['language' => ['required', new LanguageTag]])->errors()->first();

            if ($unknown !== '') {
                $violations[] = $refuse($path, $unknown, $language);
            } elseif (isset($seen[strtolower($language)])) {
                $violations[] = $refuse($path, "\"$language\" is the language of the site, or is there twice. The others are those that some pages have in its place.", $language);
            } elseif (! $own instanceof stdClass || array_diff_key((array) $own, array_flip(self::BLOCKS)) !== []) {
                $violations[] = $refuse($path, 'A language holds only "header" and "footer", or nothing to show those of the site.');
            } else {
                foreach ((array) $own as $list => $blocks) {
                    foreach ($validator->check($blocks) as $violation) {
                        $violations[] = new Violation('languages', "$path/$list$violation->path", $violation->rule, $violation->message, $violation->found);
                    }
                }
            }

            $seen[strtolower($language)] = true;
        }

        // Those of the trash and of the history are checked when they come back.
        foreach (Page::query()->toBase()->whereNotNull('language')->selectRaw('language, count(*) as pages')->groupBy('language')->orderBy('language')->get() as $used) {
            if (! property_exists($languages, $used->language)) {
                $violations[] = $refuse(SchemaValidator::pointer($used->language), "The site must keep the language \"$used->language\": $used->pages ".Str::plural('page', $used->pages).' of the site '.($used->pages === 1 ? 'is' : 'are').' in it. Change or delete them first.', $used->language);
            }
        }

        return $violations;
    }

    /**
     * What the site was at a revision, by the names of the properties above, but for "person_publishes" and "modules": whoever brings back
     * an old header must not change them without knowing.
     *
     * @return array<string, mixed>|null
     */
    public static function at(int $revision): ?array
    {
        $values = Revision::content(null, $revision);

        if ($values !== null) {
            // A language that the site got since stays: there may be pages in it. Not the one that was that of the site then.
            $values['languages'] = (object) array_filter(
                [...(array) self::current()->languages, ...(array) ($values['languages'] ?? [])],
                fn (string $language): bool => strcasecmp($language, $values['language']) !== 0,
                ARRAY_FILTER_USE_KEY,
            );
        }

        // A state from before a setting existed had its default: without it, restoring that state would keep the value of today.
        return $values === null ? null : array_diff_key($values, ['person_publishes' => null, 'modules' => null]) + [
            'theme' => Theme::defaults(),
            'dashboard' => null,
            'icon' => null,
            'google_verification' => null,
            'bing_verification' => null,
            'allow_ai_search' => true,
            'allow_ai_training' => true,
        ];
    }

    /**
     * Where the change that replaced a revision was made: the name of the first property above that it changed, or the header or the footer
     * of another language, as "languages/en/header". What at() brings back comes first, then what it leaves as it is now, but for "modules",
     * which the settings do not show. Ask before the restore, which changes the current state.
     */
    public static function changedAfter(int $revision): ?string
    {
        $current = get_object_vars(self::current());
        $before = self::at($revision) ?? [];
        $after = self::at($revision + 1) ?? $current;
        $name = self::firstChange($before, $after) ?? self::firstChange(
            array_intersect_key(Revision::content(null, $revision) ?? [], ['languages' => null, 'person_publishes' => null]),
            Revision::content(null, $revision + 1) ?? $current,
        );

        foreach ($name === 'languages' ? (array) $before[$name] : [] as $language => $own) {
            foreach (isset($after[$name]->{$language}) ? self::BLOCKS : [] as $list) {
                if (! self::same($own->{$list} ?? null, $after[$name]->{$language}->{$list} ?? null)) {
                    return "$name/$language/$list";
                }
            }
        }

        return $name;
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    private static function firstChange(array $before, array $after): ?string
    {
        return array_find_key($before, fn (mixed $value, string $name): bool => ! self::same($value, $after[$name] ?? null));
    }

    private static function same(mixed $one, mixed $other): bool
    {
        return Revision::sameJson((string) json_encode($one), (string) json_encode($other));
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
        $revision = DB::transaction(function () use ($values, $summary): int {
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
                fn (mixed $value, string $name): bool => ! self::same($value === '' ? null : $value, $state[$name]),
                ARRAY_FILTER_USE_BOTH,
            ));

            if ($changed === []) {
                return $this->revision;
            }

            Revision::record(null, $this->revision, $state, $summary ?? str_replace('_', ' ', implode(', ', $changed)).' changed');
            Setting::write('site.revision', $this->revision + 1);

            return $this->revision + 1;
        });

        if (($icon = Media::findBySrc($values['icon'] ?? null)) !== null && $icon->src() !== $this->icon) {
            // Without the copies the site shows the image itself.
            rescue(fn () => app(MediaVariants::class)->generateIcons($icon));
        }

        return $revision;
    }
}
