<?php

namespace App;

use App\Events\EventConfirmed;
use App\Models\Redirect;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Narvi\Core\Blocks\SchemaValidator;
use Narvi\Core\Modules\Modules;
use Narvi\Core\Modules\Purpose;
use Narvi\Core\Modules\ServerMeasurementAdapter;
use stdClass;
use Throwable;
use UnexpectedValueException;

/**
 * The tools that measure the public pages. resources/js/lib/measure.ts connects them, once the visitor has agreed.
 */
final readonly class Measurement
{
    /** What visitors chose. resources/js/lib/measure.ts writes it, so it is not encrypted. */
    public const string CHOICE = 'narvi_consent';

    /** The events that the server can confirm: for the others only the browser knows. */
    private const array CONFIRMED = ['form_sent', 'purchase'];

    public function __construct(private Modules $modules) {}

    /**
     * Every event that a page can send, by name: "description", the JSON Schema of its "fields" and an "example".
     */
    public static function events(): stdClass
    {
        return (object) json_decode((string) file_get_contents(base_path('schemas/events.json')), flags: JSON_THROW_ON_ERROR);
    }

    /**
     * The tools that the site has connected, in alphabetical order.
     *
     * @return list<array{name: string, title: string, purpose: Purpose, settings: stdClass, leaves: list<string>, hosts: list<string>, names: array<string, string>}>
     */
    public function tools(): array
    {
        $tools = [];

        foreach ($this->modules->measurement as $module => $adapters) {
            foreach ($adapters as $script => ['adapter' => $class]) {
                try {
                    $adapter = app($class);

                    if (($settings = $adapter->settings()) === null) {
                        continue;
                    }

                    if ($adapter->purpose() === Purpose::Necessary) {
                        throw new UnexpectedValueException("The measurement \"$module/$script\" says that it is necessary. Only the owner of a site can state that a tool needs no consent.");
                    }

                    $settings = (object) json_decode(json_encode($settings, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR);
                    $violations = (new SchemaValidator)->check($settings, (object) json_decode(json_encode($adapter->schema(), JSON_THROW_ON_ERROR)), 'settings');

                    if ($violations !== []) {
                        throw new UnexpectedValueException("The settings of the measurement \"$module/$script\" are not those of its schema. At \"{$violations[0]->path}\": {$violations[0]->message}");
                    }

                    $tools[] = ['name' => "$module/$script", 'title' => $adapter->title(), 'purpose' => $adapter->purpose(), 'settings' => $settings, 'leaves' => $adapter->leaves(), 'hosts' => $adapter->hosts(), 'names' => $adapter->names()];
                } catch (Throwable $exception) {
                    Theme::hourly("measurement-$module-$script", fn () => report($exception));
                }
            }
        }

        usort($tools, fn (array $a, array $b): int => mb_strtolower($a['title']) <=> mb_strtolower($b['title']));

        return $tools;
    }

    /**
     * What a public page gives to the browser, or null when nothing measures it. A tool that the owner exempted is "necessary".
     *
     * @return array{consent: string|null, tools: list<array{name: string, title: string, purpose: string, settings: stdClass, version: string, leaves: list<string>}>}|null
     */
    public function forPage(): ?array
    {
        if (($tools = $this->tools()) === []) {
            return null;
        }

        try {
            $class = array_first($this->modules->consentPolicy);
            $policy = $class === null ? null : app($class);

            return [
                'consent' => $policy?->version(),
                'tools' => array_map(fn (array $tool): array => [
                    'name' => $tool['name'],
                    'title' => $tool['title'],
                    'settings' => $tool['settings'],
                    // A yes is for the tool as it is set up now: with other settings it can collect more, or send it elsewhere.
                    'version' => self::fingerprint($tool['settings']),
                    'leaves' => $tool['leaves'],
                    // Nothing else can be: advertising always needs a yes.
                    'purpose' => ($tool['purpose'] === Purpose::Statistics && $policy?->isExempt($tool['name'], $tool['settings']) ? Purpose::Necessary : $tool['purpose'])->value,
                ], $tools),
            ];
        } catch (Throwable $exception) {
            // Without an answer nobody is measured.
            Theme::hourly('consent', fn () => report($exception));

            return null;
        }
    }

    /**
     * What settings are, in few characters. The order of their names says nothing: PostgreSQL gives them in its own.
     */
    public static function fingerprint(stdClass $settings): string
    {
        return hash('xxh128', (string) json_encode(Arr::sortRecursive((array) json_decode((string) json_encode($settings), true))));
    }

    /**
     * The connected tools that wait for the visitor to agree.
     *
     * @return list<string> their names
     */
    public function asked(): array
    {
        return array_column(array_filter($this->forPage()['tools'] ?? [], fn (array $tool): bool => $tool['purpose'] !== Purpose::Necessary->value), 'name');
    }

    /**
     * What the tools need for an event that the server confirms with confirm(): those that this visitor agreed to and that take events from the
     * server. Null when there are none: then nothing of the visitor may be kept for them.
     *
     * An order that is paid later keeps it, encrypted, because the payment comes without the visitor. It holds personal data.
     *
     * @return array{tools: list<string>, address: string, ip: string|null, agent: string, cookies: array<string, string>}|null
     */
    public function visit(Request $request): ?array
    {
        return rescue(function () use ($request): ?array {
            $page = $this->forPage();
            $tools = array_filter($page['tools'] ?? [], fn (array $tool): bool => $this->isAllowed($request, $tool, $page['consent'] ?? null) && $this->hearsServer($tool['name']));

            if ($tools === []) {
                return null;
            }

            $starts = array_merge([], ...array_column($tools, 'leaves'));
            $path = url()->previousPath();
            $isMeasured = ! Redirect::mayHoldSecret($path) && (new SchemaValidator)->check((object) ['path' => $path], self::events()->page_view->fields, 'page') === [];

            return [
                'tools' => array_column($tools, 'name'),
                // Without the query, which can hold a code or an email.
                'address' => Site::url($isMeasured ? $path : '/'),
                'ip' => $request->ip(),
                'agent' => Str::limit(mb_scrub((string) $request->userAgent()), 1000, ''),
                // Those that these tools left. Laravel gives the ones of others only when somebody takes them out of the encryption.
                'cookies' => array_filter($request->cookies->all(), fn (mixed $value, int|string $name): bool => is_string($value) && strlen($value) <= 500 && mb_check_encoding($value) && Str::startsWith((string) $name, $starts), ARRAY_FILTER_USE_BOTH),
            ];
        });
    }

    /**
     * Say from the server that something happened, to the tools of visit(). It never throws, and nobody waits for a tool.
     *
     * @param  array<string, mixed>  $fields  those of schemas/events.json
     * @param  array{tools: list<string>, address: string, ip: string|null, agent: string, cookies: array<string, string>}|null  $visit  of the request in which the visitor acted
     * @param  string  $id  the same that the browser says: the code of the order, or what the flash "sent_id" gives to BlockForm
     */
    public function confirm(string $name, array $fields, ?array $visit, string $id): void
    {
        if ($visit === null) {
            return;
        }

        rescue(function () use ($name, $fields, $visit, $id): void {
            $fields = (object) json_decode(json_encode($fields, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR);
            $violations = in_array($name, self::CONFIRMED, true) ? (new SchemaValidator)->check($fields, self::events()->{$name}->fields, 'fields') : null;

            if ($violations !== []) {
                // Never the value, which could be what must not leave the site.
                throw new UnexpectedValueException("The server cannot confirm the event \"$name\": ".($violations === null ? 'only '.implode(' and ', self::CONFIRMED).'.' : "see \"{$violations[0]->path}\" in schemas/events.json."));
            }

            EventConfirmed::dispatch($name, $fields, $id, $visit);
        });
    }

    private function hearsServer(string $tool): bool
    {
        [$module, $script] = explode('/', $tool, 2);
        $adapter = app($this->modules->measurement[$module][$script]['adapter']);

        return $adapter instanceof ServerMeasurementAdapter && $adapter->hearsServer();
    }

    /**
     * The same rule as isAllowed() in resources/js/lib/measure.ts. The choice comes from a browser, so it can be anything.
     *
     * @param  array{name: string, title: string, purpose: string, settings: stdClass, version: string, leaves: list<string>}  $tool
     */
    private function isAllowed(Request $request, array $tool, ?string $version): bool
    {
        if ($tool['purpose'] === Purpose::Necessary->value) {
            return true;
        }

        $choice = $request->cookie(self::CHOICE);
        $choice = is_string($choice) ? json_decode($choice, true) : null;

        // Global Privacy Control or Do Not Track, turned on after the yes, takes it back.
        $refuses = $request->header('Sec-GPC') === '1' || $request->header('DNT') === '1';

        return $version !== null
            && is_array($choice)
            && ($choice['version'] ?? null) === $version
            && (! $refuses || ($choice['signal'] ?? null) === true)
            && is_array($choice['purposes'] ?? null) && in_array($tool['purpose'], $choice['purposes'], true)
            && is_array($choice['tools'] ?? null) && in_array("{$tool['name']}@{$tool['version']}", $choice['tools'], true);
    }
}
