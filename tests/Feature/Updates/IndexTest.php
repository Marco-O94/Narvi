<?php

namespace Tests\Feature\Updates;

use App\Updates\Index;
use App\Updates\ReleaseKeys;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class IndexTest extends TestCase
{
    use FakesASite;

    private const string ADDRESS = self::SOURCE.'/latest/download/releases.json';

    public function test_it_keeps_a_signed_answer_and_gives_what_is_newer(): void
    {
        $this->publishIndex([$this->entry('1.0.0'), $this->entry('1.10.0'), $this->entry('1.9.0'), $this->entry('0.9.0')]);
        $this->index()->fetch();

        $this->assertSame(['1.10.0', '1.9.0'], array_column($this->index()->newerThan('1.0.0'), 'version'));
        $this->assertSame([], $this->index()->newerThan('1.10.0'));
        $this->assertNull($this->index()->lastCheck()['error']);
        $this->assertNotNull($this->index()->lastCheck()['checked_at']);
    }

    public function test_the_request_says_nothing_about_the_site(): void
    {
        $this->publishIndex([]);
        $this->index()->fetch();

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->url() === self::ADDRESS
            && $request->method() === 'GET' && $request->body() === ''
            && $request->headers() === ['User-Agent' => ['Narvi'], 'Host' => ['github.com']]);
    }

    /**
     * @param  string  $reason  a part of the message
     */
    #[DataProvider('untrusted')]
    public function test_an_answer_that_it_cannot_trust_changes_nothing(string $case, string $reason): void
    {
        $this->publishIndex([$this->entry('1.1.0')]);
        $this->index()->fetch();
        $before = $this->read('storage/updates/index.json');
        $checked = $this->index()->lastCheck()['checked_at'];

        $good = $this->publishIndex([$this->entry('6.6.6')], '2028-01-01T00:00:00Z');
        $this->answers[self::ADDRESS] = match ($case) {
            'changed' => Http::response(str_replace('6.6.6', '6.6.7', $good)),
            'unknown key' => Http::response($this->sign((string) json_encode(['format' => 1, 'published_at' => '2028-01-01T00:00:00Z', 'releases' => []]), 'other')),
            'wrong length' => Http::response((string) preg_replace('/"signature":"[^"]+"/', '"signature":"AAAA"', $good)),
            'older' => Http::response($this->publishIndex([$this->entry('6.6.6')], '2027-01-20T09:59:59Z')),
            'another format' => Http::response($this->sign('{"format":2,"published_at":"2028-01-01T00:00:00Z","releases":[]}')),
            'a path as a version' => Http::response($this->publishIndex([$this->entry('../1.2.0')], '2028-01-01T00:00:00Z')),
            'not JSON' => Http::response('<html>'),
            'too large' => Http::response($good.str_repeat(' ', 1024 * 1024)),
            '404' => Http::response('', 404),
            '500' => Http::response('', 500),
            'timeout' => Http::failedConnection('cURL error 28: Operation timed out'),
            'redirect to http' => Http::response('', 302, ['Location' => 'http://github.com/releases.json']),
        };

        try {
            $this->index()->fetch();
            $this->fail('The answer was accepted.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString($reason, $exception->getMessage());
        }

        $this->assertSame($before, $this->read('storage/updates/index.json'));
        $this->assertSame(['1.1.0'], array_column($this->index()->newerThan('1.0.0'), 'version'));
        $this->assertSame($checked, $this->index()->lastCheck()['checked_at']);
        $this->assertStringContainsString($reason, (string) $this->index()->lastCheck()['error']);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function untrusted(): array
    {
        return array_map(fn (string $reason, string $case): array => [$case, $reason], $cases = [
            'changed' => 'not signed with a key',
            'unknown key' => 'not signed with a key',
            'wrong length' => 'not signed with a key',
            'older' => 'older index',
            'another format' => 'cannot read the index',
            'a path as a version' => 'names a version that is not one',
            'not JSON' => 'not JSON',
            'too large' => 'larger than 1 MB',
            '404' => 'answered 404',
            '500' => 'answered 500',
            'timeout' => 'cannot be reached',
            'redirect to http' => 'cannot be reached',
        ], array_keys($cases));
    }

    public function test_it_follows_a_redirect_as_github_answers(): void
    {
        $index = $this->publishIndex([$this->entry('1.1.0')]);
        $this->answers[self::ADDRESS] = Http::response('', 302, ['Location' => 'https://objects.example/releases.json']);
        $this->answers['https://objects.example/releases.json'] = Http::response($index);

        $this->index()->fetch();

        $this->assertCount(1, $this->index()->newerThan('1.0.0'));
    }

    public function test_without_a_key_nobody_is_asked_and_nothing_is_offered(): void
    {
        $this->publishIndex([$this->entry('1.1.0')]);
        $this->index()->fetch();
        $this->app->instance(ReleaseKeys::class, new ReleaseKeys([]));

        $this->assertThrows(fn () => $this->index()->fetch(), RuntimeException::class, 'This version has no release key.');
        $this->assertSame([], $this->index()->newerThan('1.0.0'));
        Http::assertSentCount(1);
    }

    public function test_the_signature_of_the_kept_index_is_checked_at_each_read(): void
    {
        $this->publishIndex([$this->entry('1.1.0')]);
        $this->index()->fetch();
        File::replaceInFile('1.1.0', '1.1.1', "$this->site/storage/updates/index.json");

        $this->assertSame([], $this->index()->newerThan('1.0.0'));
    }

    /**
     * @param  list<string>  $expected
     */
    #[DataProvider('levels')]
    public function test_a_level_allows_only_some_releases(string $installed, string $level, array $expected): void
    {
        $this->publishIndex(array_map($this->entry(...), ['0.2.1', '0.2.2', '0.3.0', '0.10.0', '1.0.0', '1.0.1', '1.1.0', '2.0.0']));
        $this->index()->fetch();

        $this->assertSame($expected, array_column($this->index()->automatic($installed, $level), 'version'));
    }

    /**
     * @return list<array{string, string, list<string>}>
     */
    public static function levels(): array
    {
        return [
            ['0.2.1', 'off', []],
            ['0.2.1', 'fixes', ['0.2.2']],
            ['0.2.2', 'fixes', []],
            ['0.2.1', 'all', ['0.10.0', '0.3.0', '0.2.2']],
            ['0.10.0', 'all', []],
            ['1.0.0', 'off', []],
            ['1.0.0', 'fixes', ['1.0.1']],
            ['1.0.0', 'all', ['1.1.0', '1.0.1']],
            ['1.1.0', 'all', []],
        ];
    }

    public function test_a_way_that_crosses_a_one_way_release_is_one_way(): void
    {
        $this->publishIndex([$this->entry('1.3.0'), ['database' => 'one-way'] + $this->entry('1.2.0'), $this->entry('1.1.0')]);
        $this->index()->fetch();
        [$newest, $oneWay, $first] = $this->index()->newerThan('1.0.0');

        $this->assertSame([false, true, true, false], [
            $this->index()->isOneWay('1.0.0', $first), $this->index()->isOneWay('1.0.0', $oneWay),
            $this->index()->isOneWay('1.0.0', $newest), $this->index()->isOneWay('1.2.0', $newest),
        ]);
    }

    private function index(): Index
    {
        return app(Index::class);
    }
}
