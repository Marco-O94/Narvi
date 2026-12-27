<?php

namespace Tests\Unit;

use App\Theme;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use stdClass;
use Tests\TestCase;

class ThemeTest extends TestCase
{
    /**
     * The defaults are written twice: in the stylesheet, which the panel and a site without a theme use, and in the class.
     */
    public function test_the_default_tokens_are_those_of_the_stylesheet(): void
    {
        $css = (string) file_get_contents(resource_path('css/app.css'));
        $theme = self::declarations($css, '@theme');
        $light = self::declarations($css, ':root');
        $dark = self::declarations($css, '.dark');
        $tokens = Theme::tokens(Theme::defaults());

        foreach (['light' => $light, 'dark' => [...$light, ...$dark]] as $mode => $stylesheet) {
            foreach ($tokens[$mode] as $name => $value) {
                $expected = $stylesheet[$name] ?? $theme[$name] ?? null;
                $this->assertSame($expected === 'var(--font-sans)' ? $theme['--font-sans'] : $expected, $value, "$name, $mode");
            }
        }

        // And the other way round: what the band reads is all there.
        preg_match_all('/var\((--band-[a-z-]+)\)/', $css, $band);
        $this->assertSame([], array_diff($band[1], array_keys($tokens['light'])));
    }

    public function test_the_choices_offered_are_those_of_the_schema(): void
    {
        $schema = json_decode((string) file_get_contents(base_path('schemas/theme.json')));
        $options = array_map(array_keys(...), Theme::options());

        $this->assertSame($schema->properties->neutral->enum, $options['neutral']);
        $this->assertSame($schema->{'$defs'}->font->enum, $options['font']);
        $this->assertSame($schema->properties->radius->enum, $options['radius']);
        $this->assertSame($schema->properties->density->enum, $options['density']);
        $this->assertSame($schema->properties->texture->enum, $options['texture']);

        // The build holds each font, by its family: "Source Serif 4" is source-serif-4.
        preg_match_all("/^ +'([A-Z][\w ]+)',$|bunny\('([\w ]+)'/m", (string) file_get_contents(base_path('vite.config.ts')), $built);
        $this->assertEqualsCanonicalizing($options['font'], array_map(Str::slug(...), array_map(fn (string $one, string $other): string => $one ?: $other, $built[1], $built[2])));
    }

    public function test_only_a_theme_that_changes_something_has_css(): void
    {
        $this->assertSame('', Theme::css(self::theme(['primary' => ['light' => '#FD9401', 'dark' => '#fd9401']])));

        $css = Theme::css(self::theme(['font_heading' => 'fraunces', 'radius' => 'none', 'density' => 'spacious']));

        $this->assertStringStartsWith('html:root{', $css);
        $this->assertStringContainsString('html.dark:root{', $css);
        $this->assertStringContainsString("--heading-font:'Fraunces', ui-serif", $css);
        $this->assertStringContainsString('--corner-lg:0;--density:1.3;', $css);
        // Another font does not move the colours drawn by hand.
        $this->assertStringContainsString('--primary-hover:#ec8700;', $css);
        $this->assertStringContainsString('--band-foreground:#f7f1e5;', $css);
    }

    public function test_the_texture_has_the_grain_of_each_mode_and_leaves_the_colours(): void
    {
        $plain = Theme::tokens(Theme::defaults());
        $paper = Theme::tokens(self::theme(['texture' => 'paper']));

        foreach (['light', 'dark'] as $mode) {
            $this->assertStringStartsWith('url("data:image/svg+xml,', $paper[$mode]['--texture']);
            $this->assertSame(['--texture' => 'none'], array_diff_assoc($plain[$mode], $paper[$mode]));
        }

        $this->assertNotSame($paper['light']['--texture'], $paper['dark']['--texture']);
        // It is written into a <style> as it is.
        $this->assertStringNotContainsString('<', Theme::css(self::theme(['texture' => 'paper'])));
    }

    #[DataProvider('refusedColours')]
    public function test_a_colour_that_is_not_six_digits_is_refused(mixed $colour): void
    {
        foreach (['primary', 'band'] as $name) {
            $violations = Theme::violations(self::theme([$name => ['light' => $colour, 'dark' => '#111111']]));

            $this->assertSame(['theme', "/$name/light"], [$violations[0]->file, $violations[0]->path]);
        }
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function refusedColours(): array
    {
        return [
            'three digits' => ['#fff'],
            'name' => ['red'],
            'line break after it' => ["#ffffff\n"],
            'end of the style' => ['red;}</style><script>'],
            'address' => ['url(https://example.com/a.png)'],
            'digits of another script' => ['#११११११'],
            'nothing' => [null],
        ];
    }

    public function test_a_theme_is_complete_and_closed(): void
    {
        $this->assertSame([], Theme::violations(Theme::defaults()));
        $this->assertSame('required', Theme::violations((object) ['radius' => 'md'])[0]->rule);
        $this->assertSame('additionalProperties', Theme::violations(self::theme(['css' => 'a{}']))[0]->rule);
        $this->assertSame('/font_body', Theme::violations(self::theme(['font_body' => 'Comic Sans']))[0]->path);
        $this->assertSame('type', Theme::violations(null)[0]->rule);
    }

    /**
     * The derivation keeps everything readable whatever the main colour is, also with a band that passes.
     */
    public function test_every_main_colour_can_be_read(): void
    {
        foreach (['warm', 'cool', 'plain'] as $neutral) {
            foreach (self::grid() as $colour) {
                foreach (['#111f37', '#fff7ed', $colour] as $band) {
                    $violations = Theme::violations(self::theme(['neutral' => $neutral, 'primary' => ['light' => $colour, 'dark' => $colour], 'band' => ['light' => $band, 'dark' => $band]]));

                    $this->assertSame([], array_filter($violations, fn ($violation): bool => $band !== $colour || ! str_starts_with($violation->path, '/band/')), "$neutral $colour $band");
                }
            }
        }
    }

    public function test_a_band_on_which_text_is_hard_to_read_is_refused_with_a_shade_that_passes(): void
    {
        $violations = Theme::violations(self::theme(['band' => ['light' => '#dc2626', 'dark' => '#1a2a47']]));

        $this->assertCount(1, $violations);
        $this->assertSame(['theme', '/band/light', 'contrast', '#dc2626'], [$violations[0]->file, $violations[0]->path, $violations[0]->rule, $violations[0]->found]);
        $this->assertSame('Text on this colour, at the 80% strength of muted text, has a contrast of 3.5:1 and needs 4.5:1. The nearest shade that passes is #b92020.', $violations[0]->message);

        $refused = 0;

        foreach (self::grid() as $colour) {
            $band = fn (string $colour): stdClass => self::theme(['band' => ['light' => $colour, 'dark' => $colour]]);

            foreach (Theme::violations($band($colour)) as $violation) {
                $refused++;
                $this->assertSame(1, preg_match('/ is (#[0-9a-f]{6})\.$/', $violation->message, $nearest), $violation->message);
                $this->assertSame([], Theme::violations($band($nearest[1])), $colour);
            }
        }

        $this->assertGreaterThan(0, $refused);
    }

    public function test_a_design_has_its_own_page_and_text(): void
    {
        $theme = self::theme(['background' => ['light' => '#FCF1E2', 'dark' => null], 'text' => ['light' => '#191412', 'dark' => null]]);
        $tokens = Theme::tokens($theme);

        $this->assertSame([], Theme::violations($theme));
        $this->assertSame(['#fcf1e2', '#191412', '#191412'], [$tokens['light']['--background'], $tokens['light']['--foreground'], $tokens['light']['--card-foreground']]);
        $this->assertSame(Theme::tokens(Theme::defaults())['dark'], $tokens['dark']);
    }

    /**
     * A page of any colour is refused with a shade that passes, or everything on it can be read. In both modes, whatever the mode is called.
     */
    public function test_every_page_colour_can_be_read_or_has_a_shade_that_can(): void
    {
        $refused = 0;

        foreach (self::grid() as $colour) {
            $page = fn (string $colour): stdClass => self::theme(['background' => ['light' => $colour, 'dark' => $colour]]);

            foreach (Theme::violations($page($colour)) as $violation) {
                $refused++;
                $this->assertStringStartsWith('/background/', $violation->path);
                $this->assertSame(1, preg_match('/ is (#[0-9a-f]{6})\.$/', $violation->message, $nearest), $violation->message);
                $this->assertSame([], Theme::violations($page($nearest[1])), $colour);
            }
        }

        $this->assertGreaterThan(0, $refused);
        $this->assertSame([], Theme::violations(self::theme(['background' => ['light' => '#0b1528', 'dark' => '#fcf1e2']])));
    }

    public function test_a_text_that_cannot_be_read_gives_way_before_the_page(): void
    {
        $violations = Theme::violations(self::theme(['background' => ['light' => '#fcf1e2', 'dark' => null], 'text' => ['light' => '#c0a080', 'dark' => null]]));

        $this->assertSame([['/text/light', 'contrast']], array_map(fn ($violation): array => [$violation->path, $violation->rule], $violations));
        $this->assertStringStartsWith('This colour on the page has a contrast of ', $violations[0]->message);
    }

    /**
     * A version from before a choice refuses a theme that names it.
     */
    public function test_what_a_theme_does_not_use_is_not_stored(): void
    {
        $stored = Theme::toStore(json_decode('{"background": {"dark": null, "light": null}}'));
        $this->assertEquals(new stdClass, $stored);
        $this->assertSame([], array_diff(['background', 'text', 'texture', 'texture_image'], array_keys((array) Theme::fromStored((object) array_diff_key((array) Theme::defaults(), array_flip(['background', 'text', 'texture', 'texture_image']))))));

        $own = self::theme(['background' => ['light' => '#fcf1e2', 'dark' => null]]);
        $this->assertEquals($own, Theme::fromStored(Theme::toStore($own)));
    }

    public function test_a_button_that_may_surprise_is_said_and_not_refused(): void
    {
        $this->assertSame([], Theme::warnings(Theme::defaults()));

        // As pale as the page in light mode, and of about the colour of the band in dark mode.
        $theme = self::theme(['neutral' => 'plain', 'primary' => ['light' => '#ffffff', 'dark' => '#2a3a57']]);

        $this->assertSame([], Theme::violations($theme));
        $this->assertSame(['/primary/light', '/primary/dark'], array_column(Theme::warnings($theme), 'path'));
    }

    public function test_a_button_of_the_colour_of_the_band_is_inverted(): void
    {
        $colours = ['light' => '#1e3a8a', 'dark' => '#1e3a8a'];
        $tokens = Theme::tokens(self::theme(['primary' => $colours, 'band' => $colours]))['light'];

        $this->assertSame(['#1e3a8a', '#ffffff'], [$tokens['--primary'], $tokens['--primary-foreground']]);
        $this->assertSame(['#ffffff', '#1e3a8a'], [$tokens['--band-primary'], $tokens['--band-primary-foreground']]);
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private static function theme(array $changes): stdClass
    {
        return json_decode((string) json_encode([...(array) Theme::defaults(), ...$changes]));
    }

    /**
     * @return iterable<string>
     */
    private static function grid(): iterable
    {
        foreach (range(0, 255, 85) as $red) {
            foreach (range(0, 255, 85) as $green) {
                foreach (range(0, 255, 85) as $blue) {
                    yield sprintf('#%02x%02x%02x', $red, $green, $blue);
                }
            }
        }
    }

    /**
     * The custom properties of the first rule with this selector.
     *
     * @return array<string, string>
     */
    private static function declarations(string $css, string $selector): array
    {
        self::assertSame(1, preg_match('/^'.preg_quote($selector, '/').' \{(.+?)^\}/ms', $css, $rule), $selector);
        preg_match_all('/(--[a-z-]+):\s*([^;]+);/', $rule[1], $found);

        return array_combine($found[1], array_map(fn (string $value): string => (string) preg_replace('/\s+/', ' ', $value), $found[2]));
    }
}
