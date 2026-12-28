<?php

namespace App;

use App\Models\BlockReview;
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
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\SchemaValidator;
use Narvi\Core\Blocks\Violation;
use Narvi\Core\Modules\Modules;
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

    /** The settings about what an agent may do and what code runs: no tool of the MCP server changes them, and no old revision brings them back. */
    public const array FOR_A_PERSON = ['person_publishes', 'agents_send_markup', 'agents_send_code', 'runs_code_blocks'];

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
     * @param  stdClass  $texts  for the others: by language, the translation of each text of the header and the footer above and of the templates below, by that text
     * @param  stdClass  $templates  what goes around the content of some pages: the blocks of each template that somebody saved, by the name that the module gave it with
     *                               Modules::pageTemplate(). App\SiteFrame has the others too
     * @param  string|null  $share_image  the address of an image of the media library, for the pages that have none
     * @param  bool  $discourage_search  asks search engines to leave out every page
     * @param  string|null  $icon  the address of a square image of the media library, for the browser tab
     * @param  string|null  $google_verification  the code that proves to Google who owns the site
     * @param  string|null  $bing_verification  the same for Bing
     * @param  bool  $allow_ai_search  lets the crawlers of AI search read the site
     * @param  bool  $allow_ai_training  lets the crawlers that collect text to train AI models read the site
     * @param  bool  $person_publishes  refuses every call of the MCP server that would change what visitors see
     * @param  bool  $agents_send_markup  lets the MCP server take markup blocks, each of which waits for an administrator
     * @param  bool  $agents_send_code  the same for blocks with code
     * @param  bool  $runs_code_blocks  gives visitors the blocks with code that came in at runtime and that an administrator approved. Without it they get the fallbacks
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
        public bool $agents_send_markup,
        public bool $agents_send_code,
        public bool $runs_code_blocks,
        public array $modules,
        public array $header,
        public array $footer,
        public stdClass $languages,
        public stdClass $texts,
        public stdClass $templates,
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
            language: $stored['site.language'] ?? str_replace('_', '-', config()->string('app.site_locale')),
            share_image: ($stored['site.share_image'] ?? '') ?: null,
            discourage_search: $stored['site.discourage_search'] ?? false,
            icon: ($stored['site.icon'] ?? '') ?: null,
            // Not "?:", which would drop a code that is "0".
            google_verification: ($stored['site.google_verification'] ?? '') === '' ? null : $stored['site.google_verification'],
            bing_verification: ($stored['site.bing_verification'] ?? '') === '' ? null : $stored['site.bing_verification'],
            allow_ai_search: $stored['site.allow_ai_search'] ?? true,
            allow_ai_training: $stored['site.allow_ai_training'] ?? true,
            person_publishes: $stored['site.person_publishes'] ?? false,
            agents_send_markup: $stored['site.agents_send_markup'] ?? false,
            agents_send_code: $stored['site.agents_send_code'] ?? false,
            runs_code_blocks: $stored['site.runs_code_blocks'] ?? true,
            modules: (array) ($stored['site.modules'] ?? []),
            header: $stored['site.header'] ?? [],
            footer: $stored['site.footer'] ?? [],
            // An empty object comes back from the history as it was written, and from a release before this one as a list.
            languages: (object) ($stored['site.languages'] ?? []),
            // Without those of a language that the site no longer has.
            texts: (object) array_intersect_key((array) ($stored['site.texts'] ?? []), (array) ($stored['site.languages'] ?? [])),
            templates: (object) ($stored['site.templates'] ?? []),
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
     * The lists that this language shows as the site has them, with its own texts and links: see App\SiteFrame. None for the language of the site.
     *
     * @return list<string> of BLOCKS
     */
    public function borrowed(): array
    {
        $own = $this->languages->{$this->language} ?? null;

        return $own === null ? [] : array_values(array_diff(self::BLOCKS, array_keys((array) $own)));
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

        // Not Page::alternates(), which is for search engines and leaves out what they may not list.
        return $language === $site->language || (array) $site->languages === [] ? '/' : Page::homePaths($site)[$language] ?? '/';
    }

    /**
     * Every list of blocks that the settings hold, by a name for who reads it.
     *
     * @return array<string, list<stdClass>>
     */
    public function lists(): array
    {
        $lists = ['header' => $this->header, 'footer' => $this->footer];

        foreach ((array) $this->templates as $name => $blocks) {
            $lists["template $name"] = $blocks;
        }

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
        if (str_starts_with($list, 'template ')) {
            $name = substr($list, strlen('template '));
            // None while its module is off.
            $template = app(Modules::class)->templates()[$name] ?? null;

            return [
                'name' => __('template ":title"', ['title' => $template === null ? $name : __($template['title'])]),
                'href' => $template !== null && Gate::allows('administer') ? route('admin.site.template.edit', explode('/', $name), absolute: false) : null,
            ];
        }

        [$part, $language] = [...explode(' in ', $list), null];

        return [
            'name' => match (true) {
                $language === null => $part === 'header' ? __('header of the site') : __('footer of the site'),
                $part === 'header' => __('header of the site in :language', ['language' => Languages::inPanel($language)]),
                default => __('footer of the site in :language', ['language' => Languages::inPanel($language)]),
            },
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
     * The templates after a change that names only what changes: one with null is again the one that its module gives.
     *
     * @param  mixed  $change  decoded JSON, such as {"module/name": [...]}. violations() refuses what is not
     */
    public function withTemplates(mixed $change): mixed
    {
        return $change instanceof stdClass
            ? (object) array_filter(array_replace((array) $this->templates, (array) $change), fn (mixed $blocks): bool => $blocks !== null)
            : $change;
    }

    /**
     * The translated texts after a change that names only what changes: a text with null or with nothing in it is no longer translated.
     *
     * @param  mixed  $change  decoded JSON, such as {"en": {"Chi siamo": "About us", "Contatti": null}}. violations() refuses what is not
     * @param  mixed  $languages  what withLanguages() gives when they change too: the texts of one that goes away go with it
     */
    public function withTexts(mixed $change, mixed $languages = null): mixed
    {
        if (! $change instanceof stdClass) {
            return $change;
        }

        $texts = array_intersect_key((array) $this->texts, (array) ($languages ?? $this->languages));

        foreach ((array) $change as $language => $own) {
            $texts[$language] = $own instanceof stdClass
                // Not "...", which would count a text such as "24" from 0.
                ? (object) array_filter(array_replace((array) ($texts[$language] ?? []), (array) $own), fn (mixed $text): bool => $text !== null && (! is_string($text) || trim($text) !== ''))
                : $own;
        }

        return (object) array_filter($texts, fn (mixed $own): bool => (array) $own !== []);
    }

    /**
     * The site with other lists of blocks and languages, for a look at them before they are stored. Never save that object.
     *
     * @param  array<string, mixed>  $values  by the names of the properties above. It takes only "header", "footer", "languages" and "templates"
     */
    public function with(array $values): self
    {
        return clone ($this, array_intersect_key($values, ['header' => null, 'footer' => null, 'languages' => null, 'templates' => null]));
    }

    /**
     * The pages with a look of their own that the theme among these values would make hard to read. Ask before save(): the theme of today changes nothing.
     *
     * @param  array<string, mixed>  $values  by the names of the properties above
     * @return list<Violation> as Page::notReadableWith() gives them
     */
    public function pagesNotReadableWith(array $values): array
    {
        $theme = $values['theme'] ?? $this->theme;

        // Loose, because PostgreSQL gives the two modes of a colour back in another order.
        return $theme == $this->theme ? [] : Page::notReadableWith($theme);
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
            ...array_fill_keys(self::FOR_A_PERSON, ['sometimes', 'boolean:strict']),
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

        if (array_key_exists('templates', $values)) {
            array_push($violations, ...self::templateViolations($values['templates'], $validator, $restored));
        }

        if (array_key_exists('theme', $values)) {
            array_push($violations, ...Theme::violations($values['theme']));
        }

        // They are about the blocks and the languages above. Those of the history were checked when they were written.
        return $violations !== [] || $restored || ! array_key_exists('texts', $values) ? $violations : self::textViolations($values);
    }

    /**
     * @return list<Violation>
     */
    private static function templateViolations(mixed $templates, PageValidator $validator, bool $restored): array
    {
        if (! $templates instanceof stdClass) {
            return [new Violation('templates', '', 'template', __('The templates must be an object by name, each with its list of blocks.'))];
        }

        $now = self::current()->templates;
        $known = app(Modules::class)->templates();
        $violations = [];

        foreach ((array) $templates as $name => $blocks) {
            $isKnown = isset($known[$name]);

            // One that stays as it is must not stop the change of another: its module may be off, and then its blocks are not there.
            if (! $restored && ! $isKnown && self::same($blocks, $now->{$name} ?? null)) {
                continue;
            }

            $found = match (true) {
                $isKnown => $validator->checkTemplate($blocks),
                $restored => $validator->storable($blocks),
                default => [new Violation('templates', '', 'template', $known === []
                    ? __('No module that is on has templates of pages.')
                    : __('There is no template with this name. There are: :names.', ['names' => implode(', ', array_keys($known))]), $name)],
            };

            foreach ($found as $violation) {
                $violations[] = new Violation('templates', SchemaValidator::pointer((string) $name).$violation->path, $violation->rule, $violation->message, $violation->found);
            }
        }

        return $violations;
    }

    /**
     * @param  array<string, mixed>  $values  what is not here is as the site has it
     * @return list<Violation>
     */
    private static function textViolations(array $values): array
    {
        $now = self::current();
        $site = $now->with($values);
        $texts = $values['texts'];
        $refuse = fn (string $path, string $message, mixed $found = null): Violation => new Violation('texts', $path, 'texts', $message, $found);

        if (! $texts instanceof stdClass || array_any((array) $texts, fn (mixed $own): bool => ! $own instanceof stdClass || array_any((array) $own, fn (mixed $text): bool => ! is_string($text)))) {
            return [$refuse('', __('The translated texts must be an object by language, each with the translation of a text by that text, such as {"en": {"Chi siamo": "About us"}}.'))];
        }

        if (! SchemaValidator::isStorable($texts) || strlen((string) json_encode($texts)) > BlockRegistry::MAX_BYTES) {
            return [$refuse('', __('The translated texts hold a NUL character, or are more than :max bytes of JSON.', ['max' => BlockRegistry::MAX_BYTES]))];
        }

        $schemas = new SchemaValidator;
        $violations = [];

        foreach ((array) $texts as $language => $own) {
            $language = (string) $language;
            $path = SchemaValidator::pointer($language);

            if (! property_exists($site->languages, $language)) {
                $violations[] = $refuse($path, __('":language" is not one of the other languages of the site.', ['language' => $language]), $language);

                continue;
            }

            foreach (app(SiteFrame::class)->texts($site->in($language)) as ['text' => $text, 'schemas' => $holds]) {
                $translation = $own->{$text} ?? null;

                // One that was there may no longer fit where its text is now, and must not stop the change of another.
                foreach ($translation === null || $translation === ($now->texts->{$language}->{$text} ?? null) ? [] : $holds as $schema) {
                    if (($refused = $schemas->check($translation, $schema, 'texts', $path.SchemaValidator::pointer($text))) !== []) {
                        array_push($violations, ...$refused);

                        break;
                    }
                }
            }
        }

        return $violations;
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
            return [$refuse('', __('The other languages must be an object by language, such as {"en": {}}.'))];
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
                $violations[] = $refuse($path, __('":language" is the language of the site, or is there twice. The others are those that some pages have in its place.', ['language' => $language]), $language);
            } elseif (! $own instanceof stdClass || array_diff_key((array) $own, array_flip(self::BLOCKS)) !== []) {
                $violations[] = $refuse($path, __('A language holds only "header" and "footer", or nothing to show those of the site.'));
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
                $violations[] = $refuse(SchemaValidator::pointer($used->language), trans_choice('The site must keep the language ":language": :count page of the site is in it. Change or delete them first.|The site must keep the language ":language": :count pages of the site are in it. Change or delete them first.', $used->pages, ['language' => $used->language]), $used->language);
            }
        }

        return $violations;
    }

    /**
     * What the site was at a revision, by the names of the properties above, but for those of FOR_A_PERSON and "modules": whoever brings back
     * an old header must not change them without knowing.
     *
     * @return array<string, mixed>|null
     */
    public static function at(int $revision): ?array
    {
        $values = Revision::content(null, $revision);

        if ($values !== null) {
            $now = self::current();
            // A site that went back to this release has states with the settings of a later one.
            $values = array_intersect_key($values, get_object_vars($now));
            $then = (array) ($values['languages'] ?? []);
            // A language that the site got since stays: there may be pages in it. Not the one that was that of the site then.
            $values['texts'] = (object) [...array_diff_key((array) $now->texts, $then), ...(array) ($values['texts'] ?? [])];
            $values['languages'] = (object) array_filter(
                [...(array) $now->languages, ...$then],
                fn (string $language): bool => strcasecmp($language, $values['language']) !== 0,
                ARRAY_FILTER_USE_KEY,
            );
        }

        if (isset($values['theme'])) {
            $values['theme'] = Theme::completed($values['theme']);
        }

        // A state from before a setting existed had its default: without it, restoring that state would keep the value of today.
        return $values === null ? null : array_diff_key($values, array_flip([...self::FOR_A_PERSON, 'modules'])) + [
            'templates' => new stdClass,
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
     * of another language, as "languages/en/header", or its translated texts, as "texts/en". What at() brings back comes first, then what it leaves as it is now, but for "modules",
     * which the settings do not show. Ask before the restore, which changes the current state.
     */
    public static function changedAfter(int $revision): ?string
    {
        $current = get_object_vars(self::current());
        $before = self::at($revision) ?? [];
        $after = self::at($revision + 1) ?? $current;
        $name = self::firstChange($before, $after) ?? self::firstChange(
            array_intersect_key(Revision::content(null, $revision) ?? [], array_flip(['languages', ...self::FOR_A_PERSON])),
            Revision::content(null, $revision + 1) ?? $current,
        );

        foreach ($name === 'languages' ? (array) $before[$name] : [] as $language => $own) {
            foreach (isset($after[$name]->{$language}) ? self::BLOCKS : [] as $list) {
                if (! self::same($own->{$list} ?? null, $after[$name]->{$language}->{$list} ?? null)) {
                    return "$name/$language/$list";
                }
            }
        }

        if ($name === 'texts') {
            [$before, $after] = [(array) $before[$name], (array) $after[$name]];

            return "$name/".(self::firstChange($before, $after) ?? array_key_first(array_diff_key($after, $before)));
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

            $state = [...array_diff_key(get_object_vars($this), ['revision' => null]), 'theme' => Theme::toStore($this->theme)];

            if (isset($values['theme'])) {
                $values['theme'] = Theme::toStore($values['theme']);
            }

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

            if (in_array('runs_code_blocks', $changed, true)) {
                app()->forgetInstance(BlockRegistry::class);
                BlockReview::withdraw();
            }

            // A release from before the templates cannot bring back a state that names them: at() completes it.
            if ((array) $this->templates === []) {
                unset($state['templates']);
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
