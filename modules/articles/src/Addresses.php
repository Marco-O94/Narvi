<?php

namespace Narvi\Articles;

use App\Models\Page;
use App\Models\Setting;
use App\RevisionConflict;
use App\Rules\PagePath;
use App\Site;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The words with which the addresses of the module are made, for each language of the site: the base of the articles and the word before
 * a category. An administrator chooses them, so no route can hold them.
 *
 * The articles are pages, and no word moves a page. What has to go on working are the pages of the categories and the feed: a language keeps
 * every pair of words that it had, and an address made of one of them leads at once to the present one.
 *
 * @phpstan-type Words array{base: string, word: string}
 */
final readonly class Addresses
{
    private const string KEY = 'articles.addresses';

    private const array DEFAULTS = ['base' => 'articles', 'word' => 'category'];

    /**
     * @param  int  $revision  goes up by one with each change, 0 before the first
     * @param  array<string, array{base: string, word: string, earlier: list<Words>}>  $chosen  by language, only where somebody changed them
     */
    private function __construct(public int $revision, private array $chosen, private Site $site) {}

    public static function current(): self
    {
        $stored = json_decode((string) json_encode(Setting::read(self::KEY)), true) ?? [];

        return new self($stored['revision'] ?? 0, $stored['languages'] ?? [], Site::current());
    }

    /**
     * What an address of the module is of, and where that is now. Null when it has not the form of one.
     *
     * @return array{language: string, slug: string|null, isMarkdown: bool, now: string}|null without a slug it is the feed
     */
    public static function at(string $path): ?array
    {
        // Most requests stop here, before a query.
        if (preg_match('~^((?:/[a-z0-9-]+)?/[a-z0-9-]+)/(?:feed\.xml|([a-z0-9-]+)/([a-z0-9-]+)(\.md)?)$~D', $path, $match, PREG_UNMATCHED_AS_NULL) !== 1) {
            return null;
        }

        [, $base, $word, $slug, $end] = $match;
        $addresses = self::current();

        foreach ($addresses->site->allLanguages() as $language) {
            foreach ([$addresses->words($language), ...$addresses->chosen[$language]['earlier'] ?? []] as $words) {
                if ($base === $addresses->start($language)."/{$words['base']}" && in_array($word, [null, $words['word']], true)) {
                    return [
                        'language' => $language,
                        'slug' => $slug,
                        'isMarkdown' => $end !== null,
                        'now' => $slug === null ? $addresses->feed($language) : $addresses->category($slug, $language).$end,
                    ];
                }
            }
        }

        return null;
    }

    /**
     * Where the articles of a language start.
     */
    public function base(string $language): string
    {
        return $this->start($language).'/'.$this->words($language)['base'];
    }

    /**
     * The path to propose for a new article, as pathOf() of resources/js/pages/articles.tsx does. Null for a title without what an address can hold.
     */
    public function article(string $title, string $language): ?string
    {
        // Str::slug() would join the words around a sign, such as an apostrophe.
        $name = trim(substr(Str::slug((string) preg_replace('/[^\p{L}\p{M}\p{N}]+/u', ' ', $title)), 0, 200), '-');

        return $name === '' ? null : "{$this->base($language)}/$name";
    }

    /**
     * The page with the articles of a category. See PublicController.
     */
    public function category(string $slug, string $language): string
    {
        return $this->base($language).'/'.$this->words($language)['word']."/$slug";
    }

    public function feed(string $language): string
    {
        return $this->base($language).'/feed.xml';
    }

    /**
     * What the addresses in a language begin with: nothing in that of the site, as those of the pages.
     */
    public function start(string $language): string
    {
        return $language === $this->site->language ? '' : '/'.strtolower($language);
    }

    /**
     * @return Words
     */
    public function words(string $language): array
    {
        ['base' => $base, 'word' => $word] = $this->chosen[$language] ?? self::DEFAULTS;

        return ['base' => $base, 'word' => $word];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        // Those of a segment in App\Rules\PagePath. With 40 characters the path that is suggested for an article never gets too long.
        $word = ['bail', 'sometimes', 'required', 'string', 'regex:/^[a-z0-9-]+$/D', 'max:40'];

        return [
            'revision' => ['required', 'integer'],
            'languages' => ['required', 'array:'.implode(',', Site::current()->allLanguages())],
            'languages.*' => ['array:base,word'],
            'languages.*.base' => $word,
            'languages.*.word' => $word,
        ];
    }

    /**
     * Store some of the words, once checked with rules(). The others stay as they are.
     *
     * @param  array<string, array{base?: string, word?: string}>  $languages
     *
     * @throws ValidationException when one of them cannot be used, and then nothing changed
     */
    public static function save(array $languages, int $revision): void
    {
        DB::transaction(function () use ($languages, $revision): void {
            // Before the first change there is no row to lock, and two writers would both go on.
            Setting::query()->insertOrIgnore(['key' => self::KEY, 'value' => '{}']);
            Setting::query()->lockForUpdate()->findOrFail(self::KEY);
            $before = self::current();
            RevisionConflict::check('site', $revision, $before->revision);
            $chosen = $before->chosen;

            foreach ($languages as $language => $words) {
                $old = $before->words($language);
                $new = [...$old, ...$words];

                // Words that stay are not checked: a module that came later may answer there, and nobody could save the others.
                if ($new !== $old) {
                    $chosen[$language] = [...$new, 'earlier' => array_values(array_filter([$old, ...$chosen[$language]['earlier'] ?? []], fn (array $words): bool => $words !== $new))];
                }
            }

            if ($chosen === $before->chosen) {
                return;
            }

            $after = new self($revision + 1, $chosen, $before->site);
            $refused = array_merge(...array_map(fn (string $language): array => $before->words($language) === $after->words($language) ? [] : $after->refusals($language, $before), $before->site->allLanguages()));

            if ($refused !== []) {
                throw ValidationException::withMessages($refused);
            }

            Setting::write(self::KEY, ['revision' => $after->revision, 'languages' => $chosen]);
        });
    }

    /**
     * Why the words of a language cannot be used, by the name of the field.
     *
     * @return array<string, string>
     */
    private function refusals(string $language, self $before): array
    {
        ['base' => $base, 'word' => $word] = $this->words($language);

        if ($base !== $before->words($language)['base']) {
            if (in_array($base, array_map(strtolower(...), $this->site->allLanguages()), true)) {
                return ["languages.$language.base" => __('“:word” is a language of the site, and the addresses of its pages start with it. Choose another word.', ['word' => $base])];
            }

            if (PagePath::isTaken("/$base") || in_array($base, self::startsOfRoutes(), true)) {
                return ["languages.$language.base" => __('Narvi or one of its modules answers under “/:word”. Choose another word.', ['word' => $base])];
            }
        }

        // Every category, also one without articles yet: its page would hide this one on the day it gets some.
        $hidden = Page::query()->whereIn('path', Category::query()->pluck('slug')->map(fn (string $slug): string => $this->category($slug, $language)))->orderBy('path')->value('path');

        return $hidden === null ? [] : ["languages.$language.word" => __('The page of a category would hide the page at :path. Move that page first, or choose other words.', ['path' => $hidden])];
    }

    /**
     * The first words of what the application answers, those of the modules included, also the ones after a language, such as "products" of
     * "{language}/products/{slug}".
     *
     * @return list<string>
     */
    private static function startsOfRoutes(): array
    {
        return array_map(fn ($route): string => (string) array_find(explode('/', $route->uri()), fn (string $part): bool => ! str_starts_with($part, '{')), array_values(Route::getRoutes()->getRoutes()));
    }
}
