<?php

namespace Narvi\Seo;

use App\Models\Page;
use App\Models\Redirect;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * An address of the public site that visitors asked for and that is not there. Nothing about who asked is kept.
 *
 * @property string $path as App\Models\Redirect::form() gives it. Strangers write it
 * @property int $hits
 * @property string|null $referrer the path of the last page of this site that led there
 * @property Carbon $first_seen_at
 * @property Carbon $last_seen_at
 * @property-read string|null $draft only from open()
 */
#[Table('seo_missing_addresses', key: 'path', keyType: 'string', incrementing: false, timestamps: false)]
class MissingAddress extends Model
{
    use MassPrunable;

    public const int MAX_ROWS = 1000;

    public const int KEEP_DAYS = 90;

    /**
     * What programs ask of every site to find a weak one, and what browsers ask by themselves. An image of an old WordPress, in
     * wp-content/uploads, is a real address.
     */
    private const string PROBES = '~(^|/)(\.|wp-(login|admin|includes|json|config|cron|signup|content/(plugins|themes))|xmlrpc\.php|phpmyadmin|pma/|adminer|phpinfo|phpunit|cgi-bin|actuator|boaform|hnap1|autodiscover|apple-touch-icon)~i';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['first_seen_at' => 'datetime', 'last_seen_at' => 'datetime'];
    }

    /**
     * What model:prune deletes.
     *
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return self::query()->where('last_seen_at', '<=', now()->subDays(self::KEEP_DAYS));
    }

    /**
     * The path of the page of this site with the link that was followed, if it was one. Not one with a secret, such as that of an order.
     */
    public static function referrer(Request $request): ?string
    {
        $referrer = parse_url((string) $request->headers->get('referer'));
        $path = is_array($referrer) && ($referrer['host'] ?? null) === $request->getHost() ? Redirect::form($referrer['path'] ?? '/') : null;

        return $path !== null && mb_strlen($path) <= 255 && ! Redirect::mayHoldSecret($path) ? $path : null;
    }

    public static function record(string $path, ?string $referrer): void
    {
        // A redirect cannot start at a longer one either.
        if (mb_strlen($path) > 255 || preg_match(self::PROBES, $path) === 1) {
            return;
        }

        $now = now();

        self::query()->upsert(
            [['path' => $path, 'hits' => 1, 'referrer' => $referrer, 'first_seen_at' => $now, 'last_seen_at' => $now]],
            'path',
            ['hits' => DB::raw('seo_missing_addresses.hits + 1'), 'referrer' => DB::raw('coalesce(excluded.referrer, seo_missing_addresses.referrer)'), 'last_seen_at'],
        );

        // Half of the places are for those asked for the most, which a program that tries a thousand addresses does not push out. The
        // others are for those asked for last, so that a new one always gets in: however often the old ones were asked for.
        if (self::query()->count() > self::MAX_ROWS) {
            $half = intdiv(self::MAX_ROWS, 2);
            $most = self::query()->select('path')->orderByDesc('hits')->orderByDesc('last_seen_at')->orderBy('path')->limit($half);

            self::query()->whereIn('path', self::query()->select('path')->whereNotIn('path', $most)
                ->orderByRaw('path = ? desc', [$path])->orderByDesc('last_seen_at')->orderBy('path')->offset($half))->delete();
        }
    }

    /**
     * Those that still lead nowhere, the most asked for first. "draft" is the path of the page that would answer once it is
     * published: a redirect cannot start there, because the page or its redirect has the path.
     *
     * @return Builder<self>
     */
    public static function open(): Builder
    {
        return self::query()
            ->whereNotIn('path', Page::query()->whereNotNull('published_at')->select('path'))
            ->whereNotIn('path', Redirect::working()->select('path'))
            ->addSelect(['draft' => Page::query()->select('path')->where(fn (Builder $query) => $query
                ->whereColumn('path', 'seo_missing_addresses.path')
                ->orWhereIn('id', Redirect::query()->select('page_id')->whereColumn('path', 'seo_missing_addresses.path')))->limit(1)])
            ->orderByDesc('hits')->orderByDesc('last_seen_at')->orderBy('path');
    }

    /**
     * The path as a redirect takes it, which decodes it once.
     */
    public function written(): string
    {
        return strtr($this->path, ['%' => '%25', '?' => '%3F', '#' => '%23']);
    }
}
