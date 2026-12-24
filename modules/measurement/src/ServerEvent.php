<?php

namespace Narvi\Measurement;

use App\Events\EventConfirmed;
use App\Models\Integration;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Narvi\Measurement\Tools\TakesServerEvents;
use Narvi\Measurement\Tools\Tool;
use Throwable;

/**
 * An event that the server confirmed, waiting for the scheduler to give it to one tool. Narvi needs no queue worker, so nobody waits for a
 * tool while a form is sent or an order is made.
 *
 * What it holds of the visitor goes away once it is sent or given up. The rest stays, so that the same order said again counts once.
 *
 * @property int $id
 * @property string $tool the name of the integration
 * @property string $name in schemas/events.json
 * @property string $event_id the same as in the browser
 * @property array{fields: array<string, mixed>, visit: array{address: string, ip: string|null, agent: string, cookies: array<string, string>}}|null $payload
 * @property CarbonInterface $happened_at
 * @property int $tries
 * @property CarbonInterface $try_at
 */
#[Table('measurement_server_events', timestamps: false)]
class ServerEvent extends Model
{
    use MassPrunable;

    /** After 5, 25, 125 and 625 minutes: about 13 hours in all. */
    private const int TRIES = 5;

    /** Meta and OpenAI refuse what is older. */
    private const int MAX_AGE_DAYS = 7;

    private const int KEEP_DAYS = 30;

    /** For each tool in one run of the scheduler. */
    private const int AT_ONCE = 200;

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['payload' => 'encrypted:array', 'happened_at' => 'datetime', 'try_at' => 'datetime'];
    }

    /**
     * Keep it for each tool that the visitor agreed to and that takes events from the server.
     *
     * @param  list<class-string<Tool>>  $tools
     */
    public static function store(EventConfirmed $event, CarbonInterface $at, array $tools): void
    {
        foreach ($tools as $tool) {
            $name = 'measurement/'.$tool::name();

            // visit() asked the same. The order may be paid days later, when the key is gone.
            if (! is_subclass_of($tool, TakesServerEvents::class) || ! in_array($name, $event->visit['tools'], true) || ! app($tool)->hearsServer()) {
                continue;
            }

            self::query()->createOrFirst(
                ['tool' => $name, 'name' => $event->name, 'event_id' => $event->id],
                ['payload' => ['fields' => $event->fields, 'visit' => array_diff_key($event->visit, ['tools' => true])], 'happened_at' => $at, 'try_at' => $at],
            );
        }
    }

    /**
     * Give what waits to the tools. For the scheduler.
     *
     * @param  list<class-string<Tool>>  $tools
     */
    public static function send(array $tools): void
    {
        self::query()->whereNotNull('payload')->where('happened_at', '<', now()->subDays(self::MAX_AGE_DAYS))->update(['payload' => null]);

        foreach ($tools as $class) {
            $tool = app($class);

            if (! $tool instanceof TakesServerEvents) {
                continue;
            }

            $name = 'measurement/'.$class::name();
            $connection = Integration::connected($name);
            $waiting = self::query()->where('tool', $name)->whereNotNull('payload');

            // Somebody disconnected it, so it gets nothing more.
            if (! isset($connection?->savedSecrets()['key'])) {
                $waiting->update(['payload' => null]);

                continue;
            }

            // By tool: what waits for one that refuses holds up no other.
            foreach ($waiting->where('try_at', '<=', now())->orderBy('id')->limit(self::AT_ONCE)->get() as $event) {
                try {
                    $tool->take($connection, $event);
                    $event->update(['payload' => null, 'tries' => $event->tries + 1]);
                    $connection->worked();
                } catch (Throwable $exception) {
                    if (! $exception instanceof ServiceRefused) {
                        report($exception);
                    }

                    $tries = $event->tries + 1;
                    $event->update(['tries' => $tries, 'try_at' => now()->addMinutes(5 ** $tries), ...$tries >= self::TRIES ? ['payload' => null] : []]);
                    $connection->failed($exception instanceof ServiceRefused ? $exception->getMessage() : $tool->title().' did not answer when the server said that something happened. The log of the application says more.');

                    // The others wait for the next minute: a tool that does not answer would hold each one for seconds.
                    break;
                }
            }
        }
    }

    /**
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return self::query()->where('happened_at', '<', now()->subDays(self::KEEP_DAYS));
    }

    /**
     * An amount as most tools want it, 12.9 for 1290 cents: decimal() of resources/js/lib/measure-tool.ts, with the same list.
     */
    public static function decimal(int $amount, string $currency): float
    {
        $digits = json_decode((string) file_get_contents(base_path('schemas/currencies.json')), true, flags: JSON_THROW_ON_ERROR)[$currency] ?? 2;

        return round($amount / 10 ** $digits, $digits);
    }
}
