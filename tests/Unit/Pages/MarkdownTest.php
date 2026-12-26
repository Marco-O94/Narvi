<?php

namespace Tests\Unit\Pages;

use Narvi\Core\Blocks\BlockDefinition;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Pages\Markdown;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use stdClass;

class MarkdownTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $props
     */
    #[DataProvider('coreBlocks')]
    public function test_a_core_block_becomes_markdown(string $type, array $props, string $expected): void
    {
        $registry = BlockRegistry::fromDirectory(dirname(__DIR__, 3).'/blocks', new NullLogger);
        $block = $registry->expand(self::json(['type' => $type, 'props' => $props, 'children' => []]));

        $this->assertSame(str_starts_with($expected, '# ') ? "$expected\n" : "# Page\n\n$expected\n", (new Markdown($registry))->of('Page', [$block]));
    }

    /**
     * @return array<string, array{string, array<string, mixed>, string}>
     */
    public static function coreBlocks(): array
    {
        return [
            'heading' => ['core/heading', ['text' => 'Oak  tables', 'level' => 2], '## Oak tables'],
            'text' => ['core/text', ['text' => "**Bold**, *italic* and [a link](/about).\n\nMore"], "**Bold**, *italic* and [a link](/about).\n\nMore"],
            'text with a level' => ['core/styled-text', ['text' => 'Since 1987', 'level' => 3, 'href' => 'tel:+39011'], '### [Since 1987](tel:+39011)'],
            'text without one' => ['core/styled-text', ['text' => '2,400'], '2,400'],
            'button' => ['core/button', ['label' => 'Write [us]', 'href' => '/a_(b)'], '[Write \[us\]](/a_%28b%29)'],
            'image' => ['core/image', ['src' => '/a.jpg', 'alt' => 'A table', 'caption' => 'In *oak*'], "![A table](/a.jpg)\n\nIn *oak*"],
            'questions' => ['core/faq', ['items' => [['question' => 'How long?', 'answer' => 'Six weeks.']]], "### How long?\n\nSix weeks."],
            'links' => ['core/nav', ['label' => 'Main', 'links' => [['label' => 'Home', 'href' => '/'], ['label' => 'Shop', 'href' => '/shop']]], "- [Home](/)\n- [Shop](/shop)"],
            'quote' => ['core/quote', ['text' => "One\n\nTwo", 'author' => 'Ada', 'source' => 'https://example.com/r'], "> One\n> \n> Two\n\nAda\n\n[https://example.com/r](https://example.com/r)"],
            'countdown' => ['core/countdown', ['date' => '2020-01-01T00:00:00Z', 'title' => 'The sale ends in', 'endedText' => 'The sale is over'], "The sale ends in\n\n2020-01-01T00:00:00Z\n\nThe sale is over"],
            'a title that ends with a sign' => ['core/heading', ['text' => 'Learn C #', 'level' => 2], '## Learn C \#'],
            'composite' => ['core/hero', ['title' => 'Oak', 'text' => 'Tables', 'buttonLabel' => 'Visit', 'buttonHref' => '/visit'], "# Oak\n\nTables\n\n[Visit](/visit)"],
        ];
    }

    public function test_what_only_the_browser_needs_is_left_out(): void
    {
        $registry = BlockRegistry::fromDirectory(dirname(__DIR__, 3).'/blocks', new NullLogger);
        $inside = self::json(['type' => 'core/tabs', 'props' => ['label' => 'Prices', 'labels' => ['Summer', 'Winter']], 'children' => [
            ['type' => 'core/box', 'props' => ['anchor' => 'summer'], 'children' => [['type' => 'core/badge', 'props' => ['text' => 'Open'], 'children' => []]]],
            ['type' => 'core/image', 'props' => ['src' => '/line.svg', 'alt' => ''], 'children' => []],
            ['type' => 'site/gone', 'props' => [], 'children' => []],
        ]]);

        $this->assertSame("# Page\n\n### Summer\n\nOpen\n\n### Winter\n", (new Markdown($registry))->of('Page', [$inside]));
    }

    public function test_a_closed_window_is_read_and_a_photo_behind_the_content_is_not(): void
    {
        $registry = BlockRegistry::fromDirectory(dirname(__DIR__, 3).'/blocks', new NullLogger);
        $section = self::json(['type' => 'core/section', 'props' => ['backgroundImage' => '/a.jpg'], 'children' => [
            ['type' => 'core/dialog', 'props' => ['label' => 'Delivery', 'title' => 'Delivery times'], 'children' => [['type' => 'core/text', 'props' => ['text' => 'Six weeks.'], 'children' => []]]],
        ]]);

        $this->assertSame("# Page\n\n### Delivery times\n\nSix weeks.\n", (new Markdown($registry))->of('Page', [$section]));
    }

    #[DataProvider('texts')]
    public function test_a_text_shows_what_it_shows_on_the_page(string $written, string $expected, bool $isInline = false): void
    {
        $this->assertSame("# Page\n\n$expected\n", self::markdown(['words' => ['type' => 'string', ...$isInline ? ['format' => 'inline'] : []]], ['words' => $written]));
    }

    /**
     * @return array<string, array{0: string, 1: string, 2?: bool}>
     */
    public static function texts(): array
    {
        return [
            'markers' => ['*a* [b](/c) \d', '\*a\* \[b\](/c) \\\\d'],
            'markers that mean something' => ['*a* [b](/c) \*d', '*a* [b](/c) \*d', true],
            'an image in a sentence' => ['Look![b](/c)', 'Look\![b](/c)', true],
            'html and code' => ['<script>x</script> `y`', '\<script>x\</script> \`y\`', true],
            'a backslash that is only one' => ['Run \`rm\` in C:\_new_ and \<b>x\</b> \\\\ \# \(a\)', 'Run \\\\\`rm\\\\\` in C:\\\\\_new\_ and \\\\\<b>x\\\\\</b> \\\\ \\\\# \(a\)', true],
            'a table and a line through' => ["Size | Price\n--- | ---\nS | ~~10~~ 8 &copy; & ACME", "Size | Price\n\\--- | ---\nS | \\~\\~10\\~\\~ 8 \\&copy; & ACME"],
            'underscores' => ['_a_ snake_case', '\_a\_ snake_case'],
            'a title' => ["# One\n#two", "\\# One\n#two"],
            'a list' => ["- one\n+ two\n3. three\n-5 °C", "\\- one\n\\+ two\n3\\. three\n-5 °C"],
            'a line' => ["Title\n===\n---", "Title\n\\===\n\\---"],
            'a quotation' => ["  > one\n\n\n\n two ", "\\> one\n\ntwo"],
        ];
    }

    public function test_a_block_without_roles_gives_its_texts(): void
    {
        $text = ['type' => 'string'];
        $props = [
            'title' => $text, 'href' => $text, 'src' => ['type' => 'string', 'format' => 'image'], 'alt' => $text,
            'size' => ['type' => 'string', 'enum' => ['sm']], 'count' => ['type' => 'integer'], 'button' => ['type' => 'string', 'default' => 'Send'],
            'points' => ['type' => 'array', 'items' => $text],
            'rows' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['name' => $text]]],
        ];

        $this->assertSame("# Page\n\nTables\n\n![A table](/a.jpg)\n\n- One\n- Two\n\nOak\n\nAsh\n", self::markdown($props, [
            'title' => 'Tables', 'href' => '/tables', 'src' => '/a.jpg', 'alt' => 'A table', 'size' => 'sm', 'count' => 3,
            'points' => ['One', 'Two'], 'rows' => [['name' => 'Oak'], ['name' => 'Ash']],
        ]));
    }

    public function test_an_address_that_a_browser_would_not_follow_is_not_written(): void
    {
        $props = ['words' => ['type' => 'string', 'role' => 'label'], 'to' => ['type' => 'string', 'role' => 'link']];

        $this->assertSame("# Page\n\nPress\n", self::markdown($props, ['words' => 'Press', 'to' => 'javascript:alert(1)']));
        $this->assertSame("# Page\n\nPress\n", self::markdown($props, ['words' => 'Press', 'to' => '//evil.example']));
    }

    public function test_a_block_with_live_data_gives_the_answer_and_not_the_question(): void
    {
        $schema = self::json(['type' => 'object', 'properties' => ['products' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['name' => ['type' => 'string', 'role' => 'heading'], 'cents' => ['type' => 'integer'], 'price' => ['type' => 'string', 'role' => 'text']]]]]]);
        $props = ['category' => ['type' => 'string']];
        $data = ['products' => [['name' => 'Chair', 'cents' => 100, 'price' => '1 €']]];

        $this->assertSame("# Page\n\n### Chair\n\n1 €\n", self::markdown($props, ['category' => 'chairs'], (object) ['source' => 'x/y', 'schema' => $schema], $data));
        $this->assertSame("# Page\n", self::markdown($props, [], (object) ['source' => 'x/y', 'schema' => $schema]));
    }

    /**
     * @param  array<string, mixed>  $props  the schema of each
     * @param  array<string, mixed>  $values
     * @param  array<string, mixed>|null  $answer
     */
    private static function markdown(array $props, array $values, ?stdClass $data = null, ?array $answer = null): string
    {
        $definition = new BlockDefinition('x/y', 1, 'primitive', 'X', 'A block', self::json(['type' => 'object', 'properties' => $props]), [], [], null, '', data: $data);
        $block = (object) ['type' => 'x/y', 'props' => self::json($values), 'children' => [], 'data' => $answer === null ? null : self::json($answer)];

        return (new Markdown(new BlockRegistry(['x/y' => $definition])))->of('Page', [$block]);
    }

    /**
     * @param  array<string, mixed>  $value
     */
    private static function json(array $value): stdClass
    {
        return (object) json_decode((string) json_encode($value), flags: JSON_THROW_ON_ERROR);
    }
}
