<?php

namespace Narvi\Seo;

use App\Models\Integration;
use App\Models\Setting;
use App\Site;
use App\Sitemap;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Narvi\Core\Modules\IntegrationGroup;
use Narvi\Core\Modules\TestableIntegration;
use stdClass;
use Throwable;

/**
 * IndexNow: tells Bing and other search engines which addresses changed.
 *
 * The scheduler compares the sitemap with what it said before, so nothing here runs while a page is saved or shown, and a draft,
 * a page with "noindex" and a site that search engines should leave out are never named.
 *
 * @see https://www.indexnow.org/documentation
 */
class IndexNow implements TestableIntegration
{
    public const string NAME = 'seo/indexnow';

    /** The setting that says for which connection the addresses of before are known: IndexNow asks not to be told of older changes. */
    private const string STARTED = 'seo.indexnow_started';

    private const string TABLE = 'seo_indexnow_addresses';

    /** For one request. */
    private const int MAX_ADDRESSES = 10000;

    public function title(): string
    {
        return 'IndexNow';
    }

    public function description(): string
    {
        return 'Tells Bing and the other search engines that take part within minutes when a page is published, changed or removed. Google does not take part. It needs no account.';
    }

    public function group(): IntegrationGroup
    {
        return IntegrationGroup::SearchEngines;
    }

    public function visitorData(): ?string
    {
        return null;
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'properties' => new stdClass];
    }

    public function secrets(): array
    {
        return [];
    }

    /**
     * What proves that a message comes from this site: the same text is in the file /<key>.txt. Search engines read it there, so
     * it is no secret, and nobody has to type it.
     */
    public static function key(): string
    {
        return substr(hash_hmac('sha256', 'indexnow', (string) config('app.key')), 0, 32);
    }

    public function sendTest(Integration $connection): array
    {
        $path = array_key_first(app(Sitemap::class)->addresses);

        if ($path === null) {
            return ['ok' => false, 'sent' => 'Nothing', 'received' => 'The site has no address for search engines: no page is public, or the whole site is hidden from them.'];
        }

        $answer = $this->send([$path]);

        return ['ok' => $answer->successful(), 'sent' => 'The address '.Site::url($path), 'received' => match (true) {
            $answer->status() === 202 => 'IndexNow took it, and will look for the key at '.$this->keyFile().'.',
            $answer->successful() => 'IndexNow took it.',
            default => $this->why($answer),
        }];
    }

    /**
     * Say what is new, changed or gone since the last time.
     */
    public function tell(): void
    {
        $connection = Integration::connected(self::NAME);

        // After an error it waits an hour.
        if ($connection === null || $connection->failed_at > max($connection->worked_at, now()->subHour())) {
            return;
        }

        $sitemap = app(Sitemap::class);

        $since = $connection->connected_at?->getTimestamp() ?? 0;

        // Connected again counts too: what changed while nobody listened is as old as what was there before.
        if (Setting::read(self::STARTED) !== $since) {
            DB::transaction(function () use ($sitemap, $since): void {
                DB::table(self::TABLE)->delete();
                $this->remember(array_filter($sitemap->addresses, fn (?string $changed): bool => $changed === null || strtotime($changed) <= $since));
                Setting::write(self::STARTED, $since);
            });
        }

        if (Site::current()->discourage_search) {
            return;
        }

        $known = DB::table(self::TABLE)->pluck('changed_at', 'path')->all();
        $changed = array_diff_assoc($sitemap->addresses, $known);
        $gone = $sitemap->isComplete ? array_diff_key($known, $sitemap->addresses) : [];

        foreach (array_chunk([...array_keys($changed), ...array_keys($gone)], self::MAX_ADDRESSES) as $paths) {
            try {
                $answer = $this->send($paths);
            } catch (Throwable $exception) {
                report($exception);
                $connection->failed('IndexNow did not answer. The log of the application says more.');

                return;
            }

            if (! $answer->successful()) {
                $connection->failed($this->why($answer));

                return;
            }

            $this->remember(array_intersect_key($changed, array_flip($paths)));
            DB::table(self::TABLE)->whereIn('path', array_keys(array_intersect_key($gone, array_flip($paths))))->delete();
            $connection->worked();
        }
    }

    /**
     * @param  array<string, string|null>  $addresses  as Sitemap has them
     */
    private function remember(array $addresses): void
    {
        foreach (array_chunk($addresses, self::MAX_ADDRESSES, preserve_keys: true) as $some) {
            DB::table(self::TABLE)->upsert(
                array_map(fn (string $path, ?string $changed): array => ['path' => $path, 'changed_at' => $changed], array_keys($some), $some),
                'path',
                ['changed_at'],
            );
        }
    }

    /**
     * @param  list<string>  $paths
     */
    private function send(array $paths): Response
    {
        return Http::timeout(15)->withHeader('Content-Type', 'application/json; charset=utf-8')->post('https://api.indexnow.org/indexnow', [
            'host' => parse_url(Site::url('/'), PHP_URL_HOST),
            'key' => self::key(),
            'keyLocation' => $this->keyFile(),
            'urlList' => array_map(Site::url(...), $paths),
        ]);
    }

    private function keyFile(): string
    {
        return Site::url('/'.self::key().'.txt');
    }

    private function why(Response $answer): string
    {
        return match ($answer->status()) {
            403 => 'IndexNow did not find the key of the site. It must be able to open '.$this->keyFile().'.',
            422 => 'IndexNow refused the addresses. They start with APP_URL, '.Site::url('/').', which must be the public address of the site.',
            429 => 'IndexNow received too many messages, and wants to wait.',
            default => "IndexNow answered with the status {$answer->status()}.",
        };
    }
}
