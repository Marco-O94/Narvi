<?php

namespace Narvi\Measurement;

use App\Measurement;
use App\Models\Page;
use App\Models\Setting;
use App\Models\User;
use App\RevisionConflict;
use App\Site;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Narvi\Core\Blocks\Installer;
use Narvi\Core\Modules\ConsentPolicy;
use stdClass;

/**
 * What visitors are asked, and the tools about which the owner stated that nobody needs to be asked.
 */
final readonly class Consent implements ConsentPolicy
{
    /** The words of the question, those of lang/<language>/consent.php, with their longest length. */
    public const array WORDS = [
        'title' => 100, 'text' => 1000, 'policy' => 60, 'statistics' => 60, 'statistics_text' => 300, 'marketing' => 60, 'marketing_text' => 300,
        'refuse' => 40, 'selected' => 40, 'accept' => 40, 'saved' => 100, 'link' => 60,
    ];

    /** Without one of them nobody is asked, or nobody can change their mind. */
    private const array BLOCKS = ['measurement/consent', 'measurement/choices'];

    private const string QUESTION = 'measurement.consent';

    private const string EXEMPT = 'measurement.exempt';

    /** @var int goes up by one with each change of the words or of the policy page */
    public int $version;

    /** @var array<string, array<string, string>> those that somebody wrote, by language */
    public array $words;

    /** @var int|null the page with the information for visitors, by its id so that it can move */
    public ?int $policyPage;

    /** @var array<string, array{by: string, at: string, settings: string}> by tool */
    public array $exempt;

    public function __construct()
    {
        /** @var Collection<string, mixed> $stored */
        $stored = Setting::query()->whereKey([self::QUESTION, self::EXEMPT])->pluck('value', 'key')->map(fn (mixed $value): mixed => json_decode((string) json_encode($value), true));
        $question = $stored[self::QUESTION] ?? [];

        $this->version = $question['version'] ?? 1;
        $this->words = $question['words'] ?? [];
        $this->policyPage = $question['policy_page'] ?? null;
        $this->exempt = $stored[self::EXEMPT] ?? [];
    }

    public function version(): string
    {
        return (string) $this->version;
    }

    public function isExempt(string $tool, stdClass $settings): bool
    {
        return ($this->exempt[$tool]['settings'] ?? null) === Measurement::fingerprint($settings);
    }

    /**
     * The words of Narvi in a language. In English when there are none.
     *
     * @return array<string, string>
     */
    public static function defaults(string $language): array
    {
        $language = strtolower(explode('-', $language)[0]);

        /** @var array<string, string> */
        return Lang::get('measurement::consent', [], Lang::hasForLocale('measurement::consent.title', $language) ? $language : 'en');
    }

    /**
     * @return array<string, string> by the names of WORDS
     */
    public function words(string $language): array
    {
        return [...self::defaults($language), ...$this->words[$language] ?? []];
    }

    /**
     * What the block of the question shows.
     *
     * @return array<string, mixed>
     */
    public function question(string $language): array
    {
        $words = Arr::except($this->words($language), ['link', 'policy']);
        $path = $this->policyPath($language);

        return [
            ...Arr::mapWithKeys($words, fn (string $word, string $name): array => [lcfirst(str_replace('_', '', ucwords($name, '_'))) => $word]),
            ...$path === null ? [] : ['policy' => ['label' => $this->words($language)['policy'], 'href' => $path]],
        ];
    }

    /**
     * Where a visitor who reads this language finds the information. Null when the page is not public.
     */
    private function policyPath(string $language): ?string
    {
        $page = $this->policyPage === null ? null : Page::query()->find($this->policyPage);

        if ($page === null) {
            return null;
        }

        $site = Site::current();
        $paths = array_column(array_filter([
            ['language' => $page->language ?? $site->language, 'path' => $page->path, 'published' => $page->published_at !== null],
            ...$page->versions($site),
        ], fn (array $version): bool => $version['published']), 'path', 'language');

        return $paths[$language] ?? array_first($paths);
    }

    /**
     * Store the words of some languages and the policy page, once checked. Any change is another question, so every visitor is asked again.
     *
     * @param  array<string, array<string, string|null>>  $words  by language. An empty one is that of Narvi
     * @param  int  $version  the one that the change is based on
     * @return int the version of the question now
     */
    public static function save(array $words, ?string $policyPage, int $version): int
    {
        return DB::transaction(function () use ($words, $policyPage, $version): int {
            $current = self::locked(self::QUESTION);
            RevisionConflict::check('site', $version, $current->version);

            $written = array_map(fn (array $own): array => array_filter(array_intersect_key($own, self::WORDS), filled(...)), $words);
            $new = [
                'words' => array_filter([...$current->words, ...$written]),
                'policy_page' => $policyPage === null ? null : Page::query()->where('path', $policyPage)->firstOrFail()->id,
            ];

            // Their order says nothing, and PostgreSQL gives the keys in its own.
            if (Arr::sortRecursive($new) === Arr::sortRecursive(['words' => $current->words, 'policy_page' => $current->policyPage])) {
                return $version;
            }

            Setting::write(self::QUESTION, ['version' => $version + 1, ...$new]);

            return $version + 1;
        });
    }

    /**
     * The owner states that a tool needs no consent as it is set up now. With other settings the statement does not count.
     */
    public static function sign(string $tool, stdClass $settings, User $owner): void
    {
        DB::transaction(fn () => Setting::write(self::EXEMPT, [
            ...self::locked(self::EXEMPT)->exempt,
            $tool => ['by' => $owner->name, 'at' => now()->toIso8601String(), 'settings' => Measurement::fingerprint($settings)],
        ]));
    }

    public static function withdraw(string $tool): void
    {
        DB::transaction(fn () => Setting::write(self::EXEMPT, (object) Arr::except(self::locked(self::EXEMPT)->exempt, [$tool])));
    }

    /**
     * @return list<string> the blocks that no page and no part of the site has
     */
    public static function missingBlocks(): array
    {
        return array_values(array_filter(self::BLOCKS, fn (string $type): bool => app(Installer::class)->usages($type) === []));
    }

    /**
     * What is stored, with nobody else writing it until the end of the transaction.
     */
    private static function locked(string $key): self
    {
        // Before the first change there is no row to lock, and two writers would both go on.
        Setting::query()->insertOrIgnore(['key' => $key, 'value' => '{}']);
        Setting::query()->lockForUpdate()->findOrFail($key);

        return new self;
    }
}
