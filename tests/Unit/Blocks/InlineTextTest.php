<?php

namespace Tests\Unit\Blocks;

use Narvi\Core\Blocks\InlineText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class InlineTextTest extends TestCase
{
    /**
     * @param  list<string>  $links
     */
    #[DataProvider('texts')]
    public function test_it_reads_the_links_that_the_public_site_shows(string $input, array $links, bool $valid): void
    {
        $this->assertSame($links, InlineText::links($input));
        $this->assertSame($valid, InlineText::violation($input) === null);
    }

    /**
     * @return iterable<string, array{string, list<string>, bool}>
     */
    public static function texts(): iterable
    {
        foreach (json_decode((string) file_get_contents(__DIR__.'/../../fixtures/inline.json'), true, flags: JSON_THROW_ON_ERROR) as $case) {
            yield $case['name'] => [$case['input'], self::addresses($case['tokens']), $case['valid']];
        }
    }

    #[DataProvider('pieces')]
    public function test_a_long_text_is_read_in_a_moment(string $piece): void
    {
        $start = hrtime(true);
        InlineText::violation(str_repeat($piece, 100_000));

        $this->assertLessThan(1e9, hrtime(true) - $start);
    }

    /**
     * @return list<array{string}>
     */
    public static function pieces(): array
    {
        return [['*'], ['['], ['[a]('], ['[a]'], ['[a](/x)'], ['\\'], ["\n"], ["\n "], ['[ ']];
    }

    /**
     * @param  list<mixed>  $tokens
     * @return list<string>
     */
    private static function addresses(array $tokens): array
    {
        return array_merge([], ...array_map(fn (mixed $token): array => match (true) {
            is_string($token) => [],
            isset($token['href']) => [$token['href']],
            default => self::addresses($token['bold'] ?? $token['italic']),
        }, $tokens));
    }
}
