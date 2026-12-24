<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use stdClass;

/**
 * What the site knows of a service that a module can talk to: a Narvi\Core\Modules\IntegrationAdapter.
 *
 * @property int $id
 * @property string $name "<module>/<name>", as Modules::integration() got them
 * @property stdClass|null $settings valid against the schema of the adapter when they were saved
 * @property array<string, string>|null $secrets reading it throws when APP_KEY is not the one that encrypted it
 * @property Carbon|null $connected_at since when with these secrets, null while it is not connected
 * @property Carbon|null $worked_at
 * @property Carbon|null $failed_at
 * @property string|null $error the last one, in plain words
 * @property stdClass|null $proposal settings that an agent proposes, until a person saves or refuses them
 * @property Carbon|null $proposed_at
 */
#[Fillable(['name', 'settings', 'secrets', 'connected_at', 'worked_at', 'failed_at', 'error', 'proposal', 'proposed_at'])]
#[Hidden(['secrets'])]
class Integration extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            // Not "array": it would turn an empty object into [], which no schema accepts.
            'settings' => 'object',
            'proposal' => 'object',
            'secrets' => 'encrypted:array',
            'connected_at' => 'datetime',
            'worked_at' => 'datetime',
            'failed_at' => 'datetime',
            'proposed_at' => 'datetime',
        ];
    }

    /**
     * The settings and the secrets of a service, or null while nobody connected it.
     */
    public static function connected(string $name): ?self
    {
        return self::query()->where('name', $name)->whereNotNull('connected_at')->first();
    }

    /**
     * Say that the service took what was sent, or gave what was asked.
     */
    public function worked(): void
    {
        $this->update(['worked_at' => now()]);
    }

    /**
     * Say what went wrong, for whoever looks at the panel. In plain words, and never the message of an exception.
     */
    public function failed(string $error): void
    {
        $this->update(['failed_at' => now(), 'error' => $this->plain($error)]);
    }

    /**
     * A text that may hold the answer of another service, without the secrets and as the database takes it.
     */
    public function plain(string $text): string
    {
        return Str::limit(str_replace(array_values($this->savedSecrets()), '•••', str_replace("\0", '', mb_scrub($text))), 500);
    }

    /**
     * The secrets that can be read. None when APP_KEY changed: a person then types them again.
     *
     * @return array<string, string>
     */
    public function savedSecrets(): array
    {
        return rescue(fn (): array => $this->secrets ?? [], [], report: false);
    }
}
