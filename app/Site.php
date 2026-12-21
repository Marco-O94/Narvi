<?php

namespace App;

use App\Models\Setting;
use App\Rules\LanguageTag;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * What every page of the public site shares, stored in the settings table.
 *
 * Every writer checks the text with rules() and each list of blocks with Narvi\Core\Pages\PageValidator.
 */
final readonly class Site
{
    /** The settings that are lists of blocks. */
    public const array BLOCKS = ['header', 'footer'];

    /**
     * @param  list<stdClass>  $header
     * @param  list<stdClass>  $footer
     */
    private function __construct(
        public string $name,
        public ?string $description,
        public string $language,
        public array $header,
        public array $footer,
    ) {}

    public static function current(): self
    {
        $stored = Setting::query()->where('key', 'like', 'site.%')->get()->pluck('value', 'key');

        $description = $stored['site.description'] ?? '';

        return new self(
            name: $stored['site.name'] ?? config('app.name'),
            description: $description === '' ? null : $description,
            language: $stored['site.language'] ?? str_replace('_', '-', app()->getLocale()),
            header: $stored['site.header'] ?? [],
            footer: $stored['site.footer'] ?? [],
        );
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
        ];
    }

    /**
     * Store some of the settings, once checked. The others stay as they are.
     *
     * @param  array<string, mixed>  $values  by the names of the properties above
     */
    public static function save(array $values): void
    {
        DB::transaction(function () use ($values): void {
            foreach ($values as $name => $value) {
                // The column takes no null, and an empty description means none.
                Setting::write("site.$name", $value ?? '');
            }
        });
    }
}
