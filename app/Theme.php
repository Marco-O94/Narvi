<?php

namespace App;

use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Narvi\Core\Blocks\SchemaValidator;
use Narvi\Core\Blocks\Violation;
use stdClass;

/**
 * The look of the public site: the few choices that schemas/theme.json describes, and every colour, font and size that follows
 * from them. The blocks read the result as the CSS custom properties of resources/css/app.css, which holds the defaults.
 *
 * What tokens() gives is written into pages as it is, so each value is a constant of this class or a colour made by hex().
 */
final class Theme
{
    private const string WHITE = '#ffffff';

    private const string BLACK = '#000000';

    private const string NAVY = '#111f37';

    private const string SANS = "ui-sans-serif, system-ui, sans-serif, 'Apple Color Emoji', 'Segoe UI Emoji', 'Segoe UI Symbol', 'Noto Color Emoji'";

    private const string MONO = "ui-monospace, 'SFMono-Regular', Menlo, Consolas, monospace";

    private const string SERIF = "ui-serif, Georgia, Cambria, 'Times New Roman', Times, serif";

    /** An image of noise drawn by the browser, whose edges fit each other. Between the two goes how a point of it becomes a colour. */
    private const string GRAIN_START = 'url("data:image/svg+xml,%3Csvg xmlns=\'http://www.w3.org/2000/svg\' width=\'240\' height=\'240\'%3E%3Cfilter id=\'g\' x=\'0\' y=\'0\' width=\'1\' height=\'1\'%3E%3CfeTurbulence type=\'fractalNoise\' baseFrequency=\'.8\' numOctaves=\'3\' stitchTiles=\'stitch\'/%3E%3CfeColorMatrix values=\'';

    private const string GRAIN_END = '\'/%3E%3C/filter%3E%3Crect width=\'240\' height=\'240\' filter=\'url(%23g)\'/%3E%3C/svg%3E")';

    /** What each choice means, for a person and for an agent. */
    private const array NEUTRALS = [
        'warm' => 'Warm: off-white and sand',
        'cool' => 'Cool: blue-grey',
        'plain' => 'Plain: white and grey',
    ];

    private const array FONTS = [
        'instrument-sans' => ["'Instrument Sans', ".self::SANS, 'Instrument Sans: a clear sans serif'],
        'inter' => ["'Inter', ".self::SANS, 'Inter: a neutral sans serif'],
        'figtree' => ["'Figtree', ".self::SANS, 'Figtree: a friendly sans serif'],
        'manrope' => ["'Manrope', ".self::SANS, 'Manrope: a geometric sans serif'],
        'space-grotesk' => ["'Space Grotesk', ".self::SANS, 'Space Grotesk: technical, for titles'],
        'fraunces' => ["'Fraunces', ".self::SERIF, 'Fraunces: a soft serif, for titles'],
        'source-serif-4' => ["'Source Serif 4', ".self::SERIF, 'Source Serif 4: a serif for long texts'],
        'playfair-display' => ["'Playfair Display', ".self::SERIF, 'Playfair Display: elegant, for titles'],
        'dm-sans' => ["'DM Sans', ".self::SANS, 'DM Sans: a plain geometric sans serif, for modern services'],
        'plus-jakarta-sans' => ["'Plus Jakarta Sans', ".self::SANS, 'Plus Jakarta Sans: a wide, friendly sans serif, for young brands'],
        'outfit' => ["'Outfit', ".self::SANS, 'Outfit: a round geometric sans serif, for titles and short texts'],
        'ibm-plex-sans' => ["'IBM Plex Sans', ".self::SANS, 'IBM Plex Sans: a precise sans serif, for technical and institutional sites'],
        'newsreader' => ["'Newsreader', ".self::SERIF, 'Newsreader: a serif of newspapers, for articles and their titles'],
        'lora' => ["'Lora', ".self::SERIF, 'Lora: a warm serif, for stories and long texts'],
        'cormorant-garamond' => ["'Cormorant Garamond', ".self::SERIF, 'Cormorant Garamond: a thin classic serif, for large titles only'],
        'dm-serif-display' => ["'DM Serif Display', ".self::SERIF, 'DM Serif Display: a strong serif of one weight, for large titles only'],
        'jetbrains-mono' => ["'JetBrains Mono', ".self::MONO, 'JetBrains Mono: every letter as wide as the others, for titles of technical sites'],
    ];

    private const array RADII = [
        'none' => [['0', '0', '0'], 'Square corners'],
        'sm' => [['0.125rem', '0.25rem', '0.375rem'], 'Slightly rounded'],
        'md' => [['0.375rem', '0.5rem', '0.75rem'], 'Rounded'],
        'lg' => [['0.5rem', '0.75rem', '1.25rem'], 'Very rounded'],
    ];

    private const array DENSITIES = [
        'compact' => ['0.75', 'Compact: less space'],
        'comfortable' => ['1', 'Comfortable: the usual space'],
        'spacious' => ['1.3', 'Spacious: more space'],
    ];

    /** A grain that leaves the page, on average, between its background and the "muted" colour, on which every text is checked. */
    private const array TEXTURES = [
        'none' => [['light' => 'none', 'dark' => 'none'], 'None: an even background'],
        'paper' => [['light' => self::GRAIN_START.'0 0 0 0 0 0 0 0 0 0 0 0 0 0 0 .3 0 0 0 -.12'.self::GRAIN_END, 'dark' => self::GRAIN_START.'0 0 0 0 1 0 0 0 0 1 0 0 0 0 1 .3 0 0 0 -.12'.self::GRAIN_END], 'Paper: a fine grain behind the pages'],
    ];

    /** Background, foreground, card, popover, muted, muted foreground, border, input, ring. */
    private const array SURFACES = [
        'warm' => [
            'light' => ['#faf8f5', '#1a1c22', '#ffffff', '#ffffff', '#f1ede6', '#635e56', '#e3ddd3', '#8f887d', '#111f37'],
            'dark' => ['#131211', '#f5f0e6', '#1c1a18', '#24211e', '#282522', '#aca497', '#35312c', '#7d766a', '#f5f0e6'],
        ],
        'cool' => [
            'light' => ['#f7f9fb', '#17202b', '#ffffff', '#ffffff', '#e9eef4', '#545f6d', '#d6dee7', '#7b8898', '#17202b'],
            'dark' => ['#0f1318', '#e8eef5', '#171c23', '#1e242d', '#222933', '#9ba7b5', '#2d3641', '#6d7a8a', '#e8eef5'],
        ],
        'plain' => [
            'light' => ['#ffffff', '#1b1b1b', '#ffffff', '#ffffff', '#f2f2f2', '#5c5c5c', '#dedede', '#858585', '#1b1b1b'],
            'dark' => ['#121212', '#f2f2f2', '#1b1b1b', '#232323', '#262626', '#a6a6a6', '#343434', '#777777', '#f2f2f2'],
        ],
    ];

    /** No choice changes these. They are among the tokens so that a preview can show either mode whatever is around it. */
    private const array FIXED = [
        'light' => [
            '--destructive' => '#c0271c',
            '--danger' => '#c0271c',
            '--danger-soft' => '#fbe6e3',
            '--success' => '#1c6b3a',
            '--success-soft' => '#e2f1e6',
            '--warning' => '#7d4b00',
            '--warning-soft' => '#fdeccb',
            '--card-shadow' => '0 1px 2px rgb(26 28 34 / 0.05)',
            '--raised-shadow' => '0 1px 2px rgb(26 28 34 / 0.06), 0 8px 24px -12px rgb(26 28 34 / 0.18)',
        ],
        'dark' => [
            '--destructive' => '#c0362b',
            '--danger' => '#ff8d7f',
            '--danger-soft' => '#43201c',
            '--success' => '#7fce96',
            '--success-soft' => '#173322',
            '--warning' => '#f3bd5c',
            '--warning-soft' => '#3b2a0d',
            '--card-shadow' => '0 0 #0000',
            '--raised-shadow' => '0 0 #0000',
        ],
    ];

    /** Drawn by hand, so that a site that keeps the default colours keeps these too. */
    private const array DEFAULT_HOVER = ['light' => '#ec8700', 'dark' => '#ffa62b'];

    private const array DEFAULT_BAND = [
        'light' => [
            '--band-foreground' => '#f7f1e5',
            '--band-card' => '#1b2c49',
            '--band-secondary-foreground' => '#111f37',
            '--band-muted-foreground' => '#c3cad6',
            '--band-border' => '#34476a',
            '--band-input' => '#8e9bb2',
            '--band-danger' => '#ff9d90',
            '--band-danger-soft' => '#4a2430',
            '--band-success' => '#8fd9a6',
            '--band-success-soft' => '#1d4038',
        ],
        'dark' => [
            '--band-foreground' => '#f7f1e5',
            '--band-card' => '#24365a',
            '--band-secondary-foreground' => '#111f37',
            '--band-muted-foreground' => '#c3cad6',
            '--band-border' => '#3f5278',
            '--band-input' => '#8e9bb2',
            '--band-danger' => '#ff9d90',
            '--band-danger-soft' => '#4a2430',
            '--band-success' => '#8fd9a6',
            '--band-success-soft' => '#1d4038',
        ],
    ];

    public static function defaults(): stdClass
    {
        return (object) [
            'primary' => (object) ['light' => '#fd9401', 'dark' => '#fd9401'],
            'band' => (object) ['light' => '#111f37', 'dark' => '#1a2a47'],
            'neutral' => 'warm',
            'font_heading' => 'instrument-sans',
            'font_body' => 'instrument-sans',
            'radius' => 'md',
            'density' => 'comfortable',
            'texture' => 'none',
        ];
    }

    /**
     * The theme that the database holds, or the default when there is none, or when it is not one that this version can show.
     */
    public static function fromStored(mixed $theme): stdClass
    {
        if ($theme === null) {
            return self::defaults();
        }

        $theme = self::completed($theme);

        if (($violations = self::shapeViolations($theme)) !== []) {
            self::hourly('theme', fn () => Log::error('The stored theme of the site is not valid, so the default one is shown.', ['violations' => $violations]));

            return self::defaults();
        }

        return $theme;
    }

    /**
     * A theme stored before a choice existed had its default.
     */
    public static function completed(mixed $theme): mixed
    {
        return $theme instanceof stdClass ? (object) ((array) $theme + ['texture' => self::defaults()->texture]) : $theme;
    }

    /**
     * The theme as the database holds it. The version before the textures refuses a theme that names one, so "none" is left out.
     */
    public static function toStore(stdClass $theme): stdClass
    {
        return (object) array_filter((array) $theme, fn (mixed $value, string $name): bool => $name !== 'texture' || $value !== self::defaults()->texture, ARRAY_FILTER_USE_BOTH);
    }

    /**
     * Report something that is wrong on every page view once an hour: at the rate of the visits it would fill the disk.
     *
     * @param  Closure(): void  $report
     */
    public static function hourly(string $what, Closure $report): void
    {
        // Without a cache it is reported each time, rather than never.
        if (rescue(fn (): bool => Cache::add("narvi.reported.$what", true, now()->addHour()), true, report: false)) {
            $report();
        }
    }

    /**
     * The values of each choice that is not a colour, with what each one means.
     *
     * @return array{neutral: array<string, string>, font: array<string, string>, radius: array<string, string>, density: array<string, string>, texture: array<string, string>}
     */
    public static function options(): array
    {
        return [
            'neutral' => self::NEUTRALS,
            'font' => array_map(fn (array $font): string => $font[1], self::FONTS),
            'radius' => array_map(fn (array $radius): string => $radius[1], self::RADII),
            'density' => array_map(fn (array $density): string => $density[1], self::DENSITIES),
            'texture' => array_map(fn (array $texture): string => $texture[1], self::TEXTURES),
        ];
    }

    /**
     * Check a theme. An empty list means it can be stored and shown.
     *
     * @param  mixed  $theme  decoded JSON, with objects as stdClass
     * @return list<Violation> with "theme" as the file
     */
    public static function violations(mixed $theme): array
    {
        // The checks below read what the schema guarantees.
        return self::shapeViolations($theme) ?: self::contrastViolations($theme);
    }

    /**
     * What a theme that can be stored does to a button, when the person who chose the colours may not expect it.
     *
     * @param  stdClass  $theme  one without violations
     * @return list<Violation> with "theme" as the file
     */
    public static function warnings(stdClass $theme): array
    {
        $warnings = [];

        foreach (self::tokens($theme) as $mode => $tokens) {
            $contrast = self::contrast($tokens['--primary'], $tokens['--background']);

            if ($contrast < 1.5) {
                $warnings[] = new Violation('theme', "/primary/$mode", 'visibility', sprintf('The text of a button can be read, but the button itself hardly shows on the page, whose background is %s: the contrast is %.1f:1. Choose a shade further from it.', $tokens['--background'], $contrast), $tokens['--primary']);
            }

            if ($tokens['--band-primary'] !== $tokens['--primary']) {
                $warnings[] = new Violation('theme', "/primary/$mode", 'visibility', sprintf('On the band of the %s theme a button is %s and not in the main colour, which is too close to the band: the contrast is %.1f:1 and a button needs 3:1. Choose shades further apart if the buttons must look the same everywhere.', $mode, $tokens['--band-primary'], floor(self::contrast($tokens['--primary'], $tokens['--band-background']) * 10) / 10), $tokens['--primary']);
            }
        }

        return $warnings;
    }

    /**
     * @return list<Violation>
     */
    private static function shapeViolations(mixed $theme): array
    {
        return (new SchemaValidator)->check($theme, SchemaValidator::SCHEMA_PREFIX.'theme.json', 'theme');
    }

    /**
     * Every custom property that a theme can change, defaults included.
     *
     * @return array{light: array<string, string>, dark: array<string, string>}
     */
    public static function tokens(stdClass $theme): array
    {
        return ['light' => self::mode($theme, 'light'), 'dark' => self::mode($theme, 'dark')];
    }

    /**
     * The rules that change the defaults of resources/css/app.css, empty for the default theme.
     */
    public static function css(stdClass $theme): string
    {
        $tokens = self::tokens($theme);

        if ($tokens === self::tokens(self::defaults())) {
            return '';
        }

        // Stronger than :root and .dark, so it does not matter which style comes first.
        $css = '';

        foreach (['light' => 'html:root', 'dark' => 'html.dark:root'] as $mode => $selector) {
            $css .= "$selector{background-color:var(--background);";

            foreach ($tokens[$mode] as $name => $value) {
                $css .= "$name:$value;";
            }

            $css .= '}';
        }

        return $css;
    }

    /**
     * The fonts in use, by their alias in the build.
     *
     * @return list<string>
     */
    public static function fonts(stdClass $theme): array
    {
        return array_values(array_unique([$theme->font_body, $theme->font_heading]));
    }

    /**
     * @param  'light'|'dark'  $mode
     * @return array<string, string>
     */
    private static function mode(stdClass $theme, string $mode): array
    {
        [$background, $foreground, $card, $popover, $muted, $mutedForeground, $border, $input, $ring] = self::SURFACES[$theme->neutral][$mode];
        [$small, $medium, $large] = self::RADII[$theme->radius][0];
        $primary = self::hex(self::rgb($theme->primary->{$mode}));
        $onPrimary = self::textOn($primary);
        $hover = $primary === self::defaults()->primary->{$mode} ? self::DEFAULT_HOVER[$mode] : self::hover($primary, $onPrimary, $mode);

        return [
            '--font-sans' => self::FONTS[$theme->font_body][0],
            '--heading-font' => self::FONTS[$theme->font_heading][0],
            '--corner-sm' => $small,
            '--corner-md' => $medium,
            '--corner-lg' => $large,
            '--density' => self::DENSITIES[$theme->density][0],
            '--texture' => self::TEXTURES[$theme->texture][0][$mode],
            '--background' => $background,
            '--foreground' => $foreground,
            '--card' => $card,
            '--card-foreground' => $foreground,
            '--popover' => $popover,
            '--popover-foreground' => $foreground,
            '--primary' => $primary,
            '--primary-hover' => $hover,
            '--primary-foreground' => $onPrimary,
            '--highlight' => self::readable($primary, [$background, $card, $muted], $mode === 'light' ? self::BLACK : self::WHITE),
            '--secondary' => $muted,
            '--secondary-foreground' => $foreground,
            '--muted' => $muted,
            '--muted-foreground' => $mutedForeground,
            '--accent' => $muted,
            '--accent-foreground' => $foreground,
            ...self::FIXED[$mode],
            '--border' => $border,
            '--input' => $input,
            '--ring' => $ring,
            ...self::band(self::hex(self::rgb($theme->band->{$mode})), $primary, $hover, $onPrimary, $mode),
        ];
    }

    /**
     * What is inside a section or a card with the background "primary".
     *
     * @param  'light'|'dark'  $mode
     * @return array<string, string>
     */
    private static function band(string $band, string $primary, string $hover, string $onPrimary, string $mode): array
    {
        $tokens = $band === self::defaults()->band->{$mode} ? self::DEFAULT_BAND[$mode] : self::bandSurface($band);
        $text = $tokens['--band-foreground'];

        return [
            '--band-background' => $band,
            ...$tokens,
            '--band-highlight' => self::readable($primary, [$band, $tokens['--band-card']], $text),
            // A button of about the colour of the band would disappear in it, so it takes the colour of the text.
            ...self::contrast($primary, $band) >= 3
                ? ['--band-primary' => $primary, '--band-primary-hover' => $hover, '--band-primary-foreground' => $onPrimary]
                : ['--band-primary' => $text, '--band-primary-hover' => self::mix($text, $band, 0.1), '--band-primary-foreground' => $band],
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function bandSurface(string $band): array
    {
        $isDark = self::contrast(self::WHITE, $band) >= self::contrast(self::NAVY, $band);
        $text = $isDark ? self::WHITE : self::NAVY;
        $card = self::mix($band, $text, 0.08);

        if (self::contrast(self::mix($text, $card, 0.2), $card) < 4.5) {
            $card = self::mix($band, $isDark ? self::BLACK : self::WHITE, 0.08);
        }

        [$danger, $success] = $isDark
            ? [self::DEFAULT_BAND['light']['--band-danger'], self::DEFAULT_BAND['light']['--band-success']]
            : [self::FIXED['light']['--danger'], self::FIXED['light']['--success']];
        $dangerSoft = self::mix($band, $danger, 0.15);
        $successSoft = self::mix($band, $success, 0.15);

        return [
            '--band-foreground' => $text,
            '--band-card' => $card,
            '--band-secondary-foreground' => $band,
            '--band-muted-foreground' => self::readable(self::mix($text, $band, 0.25), [$band, $card], $text),
            '--band-border' => self::mix($text, $band, 0.8),
            '--band-input' => self::readable(self::mix($text, $band, 0.5), [$band, $card], $text, 3),
            '--band-danger' => self::readable($danger, [$band, $card, $dangerSoft], $text),
            '--band-danger-soft' => $dangerSoft,
            '--band-success' => self::readable($success, [$band, $card, $successSoft], $text),
            '--band-success-soft' => $successSoft,
        ];
    }

    /**
     * @return list<Violation> one for each colour of the theme that makes something hard to read
     */
    private static function contrastViolations(stdClass $theme): array
    {
        $violations = [];

        foreach (self::tokens($theme) as $mode => $tokens) {
            foreach (['primary' => '--', 'band' => '--band-'] as $name => $prefix) {
                $worst = self::worstPair($tokens, $prefix);

                if ($worst === null) {
                    continue;
                }

                [$what, $contrast, $limit] = $worst;
                $colour = $theme->{$name}->{$mode};
                $nearest = self::nearestReadable($theme, $name, $mode, $prefix);
                $violations[] = new Violation(
                    'theme',
                    "/$name/$mode",
                    'contrast',
                    // Rounded down, or 4.46 would read as the 4.5 it does not reach.
                    // The button of theme-editor.tsx that takes the shade finds it as the one colour of the message.
                    __(':what has a contrast of :contrast:1 and needs :limit:1.', ['what' => $what, 'contrast' => sprintf('%.1f', floor($contrast * 10) / 10), 'limit' => (string) $limit])
                        .($nearest === null ? '' : ' '.__('The nearest shade that passes is :shade.', ['shade' => $nearest])),
                    $colour,
                );
            }
        }

        return $violations;
    }

    /**
     * The pair of colours furthest below what it needs, if any.
     *
     * @param  array<string, string>  $tokens
     * @return array{string, float, float}|null what it is, its contrast, and the one it needs
     */
    private static function worstPair(array $tokens, string $prefix): ?array
    {
        $colour = fn (string $name): string => $tokens[$prefix.$name];
        $text = $colour('foreground');
        $pairs = [
            [__('The text of a button'), $colour('primary-foreground'), $colour('primary'), 4.5],
            [__('The text of a button under the pointer'), $colour('primary-foreground'), $colour('primary-hover'), 4.5],
            [__('The text of an error message on this colour'), $colour('danger'), $colour('danger-soft'), 4.5],
            [__('The text of a success message on this colour'), $colour('success'), $colour('success-soft'), 4.5],
        ];

        foreach (['background', 'card', ...($prefix === '--' ? ['muted'] : [])] as $name) {
            $surface = $colour($name);
            array_push(
                $pairs,
                [__('Text on this colour'), $text, $surface, 4.5],
                [__('Text on this colour, at the 80% strength of muted text,'), self::mix($text, $surface, 0.2), $surface, 4.5],
                [__('Muted text on this colour'), $colour('muted-foreground'), $surface, 4.5],
                [__('Highlighted text on this colour'), $colour('highlight'), $surface, 4.5],
                [__('Error text on this colour'), $colour('danger'), $surface, 4.5],
                [__('Success text on this colour'), $colour('success'), $surface, 4.5],
            );

            if ($name !== 'muted') {
                $pairs[] = [__('The border of a field on this colour'), $colour('input'), $surface, 3.0];
            }
        }

        $worst = null;

        foreach ($pairs as [$what, $one, $other, $limit]) {
            $contrast = self::contrast($one, $other);

            if ($contrast < $limit && ($worst === null || $contrast / $limit < $worst[1] / $worst[2])) {
                $worst = [$what, $contrast, $limit];
            }
        }

        return $worst;
    }

    /**
     * @param  'primary'|'band'  $name
     * @param  'light'|'dark'  $mode
     */
    private static function nearestReadable(stdClass $theme, string $name, string $mode, string $prefix): ?string
    {
        for ($step = 1; $step <= 50; $step++) {
            foreach ([self::BLACK, self::WHITE] as $toward) {
                $shade = self::mix($theme->{$name}->{$mode}, $toward, $step * 0.02);
                $changed = (object) [...(array) $theme, $name => (object) [...(array) $theme->{$name}, $mode => $shade]];

                if (self::worstPair(self::mode($changed, $mode), $prefix) === null) {
                    return $shade;
                }
            }
        }

        return null;
    }

    private static function textOn(string $colour): string
    {
        return self::contrast(self::WHITE, $colour) >= 4.5
            ? self::WHITE
            : (self::contrast(self::NAVY, $colour) >= 4.5 ? self::NAVY : self::BLACK);
    }

    private static function hover(string $colour, string $text, string $mode): string
    {
        [$toward, $otherwise] = $mode === 'light' ? [self::BLACK, self::WHITE] : [self::WHITE, self::BLACK];
        $hover = self::mix($colour, $toward, 0.1);

        return self::contrast($text, $hover) >= 4.5 ? $hover : self::mix($colour, $otherwise, 0.1);
    }

    /**
     * The colour, moved toward another only as far as it takes to be read on every one of the surfaces.
     *
     * @param  list<string>  $surfaces
     */
    private static function readable(string $colour, array $surfaces, string $toward, float $limit = 4.5): string
    {
        for ($step = 0; $step < 50; $step++) {
            $shade = self::mix($colour, $toward, $step * 0.02);

            if (array_all($surfaces, fn (string $surface): bool => self::contrast($shade, $surface) >= $limit)) {
                return $shade;
            }
        }

        return $toward;
    }

    private static function mix(string $one, string $other, float $share): string
    {
        return self::hex(array_map(
            fn (int $from, int $to): int => (int) round($from * (1 - $share) + $to * $share),
            self::rgb($one),
            self::rgb($other),
        ));
    }

    /**
     * The contrast ratio of WCAG 2, from 1 to 21.
     */
    private static function contrast(string $one, string $other): float
    {
        [$dark, $light] = [min(self::luminance($one), self::luminance($other)), max(self::luminance($one), self::luminance($other))];

        return ($light + 0.05) / ($dark + 0.05);
    }

    private static function luminance(string $colour): float
    {
        [$red, $green, $blue] = array_map(
            fn (int $channel): float => $channel / 255 <= 0.04045 ? $channel / 255 / 12.92 : (($channel / 255 + 0.055) / 1.055) ** 2.4,
            self::rgb($colour),
        );

        return 0.2126 * $red + 0.7152 * $green + 0.0722 * $blue;
    }

    /**
     * @return array{int, int, int}
     */
    private static function rgb(string $colour): array
    {
        return [(int) hexdec(substr($colour, 1, 2)), (int) hexdec(substr($colour, 3, 2)), (int) hexdec(substr($colour, 5, 2))];
    }

    /**
     * @param  array<int>  $rgb
     */
    private static function hex(array $rgb): string
    {
        return vsprintf('#%02x%02x%02x', $rgb);
    }
}
