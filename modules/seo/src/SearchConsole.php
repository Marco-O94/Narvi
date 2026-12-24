<?php

namespace Narvi\Seo;

use App\Models\Integration;
use App\Models\Redirect;
use App\Models\Setting;
use App\Site;
use Firebase\JWT\JWT;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Narvi\Core\Modules\IntegrationGroup;
use Narvi\Core\Modules\TestableIntegration;
use Throwable;

/**
 * Google Search Console, read-only: how often each page was shown and opened, and for which searches. Only the scheduler and the
 * test of the panel ask Google.
 *
 * @see https://developers.google.com/webmaster-tools/v1/searchanalytics/query
 * @see https://developers.google.com/identity/protocols/oauth2/service-account
 */
class SearchConsole implements TestableIntegration
{
    public const string NAME = 'seo/search-console';

    /** The setting with the first and the last day of the numbers. */
    public const string PERIOD = 'seo.search_console';

    private const int DAYS = 28;

    /** The numbers of a day are final after two or three. */
    private const int DELAY = 3;

    /** The searches kept for each page. */
    private const int QUERIES = 10;

    private const string TOKEN = 'https://oauth2.googleapis.com/token';

    private const string SCOPE = 'https://www.googleapis.com/auth/webmasters.readonly';

    public function title(): string
    {
        return 'Google Search Console';
    }

    public function description(): string
    {
        return 'Reads once a day how often Google showed each page, how many people opened it and what they searched for, so that your AI agent works on the pages that people look for.';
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
        return ['type' => 'object', 'additionalProperties' => false, 'required' => ['property'], 'properties' => [
            'property' => [
                'type' => 'string',
                'maxLength' => 255,
                'pattern' => '^(sc-domain:[a-z0-9.-]+|https?://[^\s?#]+/)$',
                'description' => 'The property as Search Console names it: "sc-domain:example.com" for a domain, or the whole address with the "/" at the end, such as "https://www.example.com/".',
            ],
        ]];
    }

    public function secrets(): array
    {
        return ['key' => [
            'label' => 'Google key',
            'hint' => 'The whole content of the JSON key of a service account that is a user of the property, with the permission “Restricted”. The Search Console API must be on in its Google Cloud project. A JSON of the type "authorized_user", for your own account, works too.',
        ]];
    }

    public function sendTest(Integration $connection): array
    {
        $sent = "A question about the last days of {$connection->settings?->property}";

        try {
            $pages = $this->pages($connection, $this->token($connection));
        } catch (ServiceRefused $refused) {
            return ['ok' => false, 'sent' => $sent, 'received' => $refused->getMessage()];
        }

        return ['ok' => true, 'sent' => $sent, 'received' => $pages === []
            ? 'Google answered, and has no numbers for these days.'
            : sprintf('Google showed the pages of the site %d times in %d days, and people opened them %d times. The numbers of each page come with the next daily reading.', array_sum(array_column($pages, 'impressions')), self::DAYS, array_sum(array_column($pages, 'clicks')))];
    }

    /**
     * Replace the numbers of every page with those of today. Those of yesterday stay when Google does not answer.
     */
    public function read(): void
    {
        if (($connection = Integration::connected(self::NAME)) === null) {
            return;
        }

        try {
            $token = $this->token($connection);
            $pages = $this->pages($connection, $token);
            $queries = $this->rows($connection, $token, ['page', 'query']);
            // Newer than the rest, and the rest is worth keeping without it.
            $ai = rescue(fn (): array => $this->byPath($this->rows($connection, $token, ['page'], ['scope' => 'generativeAi'])));
            $this->store($pages, $queries, $ai);
            $connection->worked();
        } catch (ServiceRefused $refused) {
            $connection->failed($refused->getMessage());
        } catch (Throwable $exception) {
            report($exception);
            $connection->failed('Google Search Console did not answer, or not in the way that was expected. The log of the application says more.');
        }
    }

    /**
     * @param  array<string, array{clicks: int, impressions: int, position: float}>  $pages
     * @param  list<array{keys: list<string>, clicks: int, impressions: int, position: float}>  $queries  by address and search
     * @param  array<string, array{clicks: int, impressions: int, position: float}>|null  $ai
     */
    private function store(array $pages, array $queries, ?array $ai): void
    {
        $searches = [];

        foreach ($queries as $row) {
            // PostgreSQL takes no NUL character.
            $searches[Str::limit(str_replace("\0", '', $row['keys'][1] ?? ''), 200)][] = $row;
        }

        $byPage = [];

        foreach ($searches as $query => $rows) {
            foreach ($this->byPath($rows) as $path => $numbers) {
                $byPage[$path][] = ['query' => (string) $query, ...$numbers];
            }
        }

        $records = [];

        foreach ($pages as $path => $numbers) {
            $found = $byPage[$path] ?? [];
            usort($found, fn (array $a, array $b): int => [$b['clicks'], $b['impressions'], $a['query']] <=> [$a['clicks'], $a['impressions'], $b['query']]);
            $records[] = [
                'path' => $path,
                ...$numbers,
                'ai_clicks' => $ai === null ? null : $ai[$path]['clicks'] ?? 0,
                'ai_impressions' => $ai === null ? null : $ai[$path]['impressions'] ?? 0,
                'queries' => (string) json_encode(array_slice($found, 0, self::QUERIES), JSON_UNESCAPED_UNICODE),
            ];
        }

        DB::transaction(function () use ($records): void {
            SearchedPage::query()->delete();

            foreach (array_chunk($records, 1000) as $some) {
                SearchedPage::query()->insert($some);
            }

            Setting::write(self::PERIOD, $this->period());
        });
    }

    /**
     * The numbers of each page of this site.
     *
     * shortcut: the 25000 rows with the most clicks, as for the searches. Ask for the next ones with "startRow" when a site has more.
     *
     * @return array<string, array{clicks: int, impressions: int, position: float}>
     */
    private function pages(Integration $connection, string $token): array
    {
        $rows = $this->rows($connection, $token, ['page']);
        $pages = $this->byPath($rows);

        return $rows === [] || $pages !== [] ? $pages : throw new ServiceRefused(
            "Google has numbers for {$connection->settings?->property}, and none is for a page of ".Site::url('/').'. The property and APP_URL must be of the same site.',
        );
    }

    /**
     * The numbers of each path of this site. One page can have more than one address, such as with a query or without "www".
     *
     * @param  list<array{keys: list<string>, clicks: int, impressions: int, position: float}>  $rows
     * @return array<string, array{clicks: int, impressions: int, position: float}>
     */
    private function byPath(array $rows): array
    {
        $host = fn (string $url): string => preg_replace('/^www\./', '', strtolower((string) parse_url($url, PHP_URL_HOST)));
        $own = $host(Site::url('/'));
        $pages = [];

        foreach ($rows as $row) {
            $url = $row['keys'][0] ?? '';
            $path = $host($url) === $own ? Redirect::form((string) parse_url($url, PHP_URL_PATH)) : null;

            if ($path === null || mb_strlen($path) > 255) {
                continue;
            }

            $before = $pages[$path] ?? ['clicks' => 0, 'impressions' => 0, 'position' => 0.0];
            $impressions = $before['impressions'] + $row['impressions'];
            $pages[$path] = [
                'clicks' => $before['clicks'] + $row['clicks'],
                'impressions' => $impressions,
                'position' => round(($before['position'] * $before['impressions'] + $row['position'] * $row['impressions']) / max($impressions, 1), 1),
            ];
        }

        return $pages;
    }

    /**
     * @param  list<string>  $dimensions
     * @param  array<string, string>  $more
     * @return list<array{keys: list<string>, clicks: int, impressions: int, position: float}>
     */
    private function rows(Integration $connection, string $token, array $dimensions, array $more = []): array
    {
        $answer = Http::timeout(30)->withToken($token)->post(
            'https://www.googleapis.com/webmasters/v3/sites/'.rawurlencode((string) $connection->settings?->property).'/searchAnalytics/query',
            ['startDate' => $this->period()['from'], 'endDate' => $this->period()['to'], 'dimensions' => $dimensions, 'rowLimit' => 25000, ...$more],
        );

        if (! $answer->successful()) {
            throw new ServiceRefused(match ($answer->status()) {
                403, 404 => 'Google does not let this key read the property. Check its name, that the address "client_email" of the key is a user of it in Search Console, and that the Search Console API is on. ',
                429 => 'Google received too many questions. The next reading is tomorrow. ',
                default => "Google answered with the status {$answer->status()}. ",
            }.$this->said($answer, 'error.message'));
        }

        // The AI features have no position.
        return array_map(fn (array $row): array => [
            'keys' => $row['keys'] ?? [], 'clicks' => (int) $row['clicks'], 'impressions' => (int) $row['impressions'], 'position' => (float) ($row['position'] ?? 0),
        ], array_values($answer->json('rows') ?? []));
    }

    /**
     * What opens Search Console for an hour, in exchange for the key.
     */
    private function token(Integration $connection): string
    {
        $key = json_decode($connection->secrets['key'] ?? '', true);
        $key = is_array($key) ? array_filter($key, is_string(...)) : [];

        try {
            $form = match (true) {
                isset($key['client_email'], $key['private_key']) => ['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => JWT::encode([
                    'iss' => $key['client_email'], 'scope' => self::SCOPE, 'aud' => self::TOKEN, 'iat' => time(), 'exp' => time() + 3600,
                ], $key['private_key'], 'RS256')],
                isset($key['client_id'], $key['client_secret'], $key['refresh_token']) => [
                    'grant_type' => 'refresh_token', 'client_id' => $key['client_id'], 'client_secret' => $key['client_secret'], 'refresh_token' => $key['refresh_token'],
                ],
                default => null,
            };
        } catch (Throwable) {
            $form = null;
        }

        if ($form === null) {
            throw new ServiceRefused('The Google key is not the JSON file of a service account, or a part of it is missing. Download it again and paste all of it.');
        }

        $answer = Http::timeout(15)->asForm()->post(self::TOKEN, $form);

        return is_string($token = $answer->json('access_token')) && $token !== ''
            ? $token
            : throw new ServiceRefused("Google refused the key, with the status {$answer->status()}. ".$this->said($answer, 'error_description'));
    }

    private function said(Response $answer, string $key): string
    {
        return is_string($said = $answer->json($key)) ? "It said: $said" : '';
    }

    /**
     * The last days with final numbers. The days of Google are those of California.
     *
     * @return array{from: string, to: string}
     */
    private function period(): array
    {
        $to = now('America/Los_Angeles')->subDays(self::DELAY);

        return ['from' => $to->copy()->subDays(self::DAYS - 1)->toDateString(), 'to' => $to->toDateString()];
    }
}
