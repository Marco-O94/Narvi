<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A site-wide setting changed from the admin panel.
 *
 * @property string $key
 * @property mixed $value
 */
#[Fillable(['key', 'value'])]
class Setting extends Model
{
    public const string REGISTRATION_OPEN = 'registration_open';

    /** Which releases the site installs by itself at night: "off", "fixes" or "all". Missing until somebody chooses. */
    public const string AUTOMATIC_UPDATES = 'automatic_updates';

    /** The release that the last mail of each kind was about, so that nobody reads the same one every day. */
    public const string UPDATES_MAILED = 'updates_mailed';

    public const array UPDATE_LEVELS = ['off', 'fixes', 'all'];

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        // Not "json": it would turn the empty props {} of a block into [], which no block accepts.
        return ['value' => 'object'];
    }

    public static function read(string $key, mixed $default = null): mixed
    {
        return self::query()->find($key)->value ?? $default;
    }

    public static function write(string $key, mixed $value): void
    {
        self::query()->updateOrCreate(['key' => $key], ['value' => $value]);
    }

    public static function registrationIsOpen(): bool
    {
        return self::read(self::REGISTRATION_OPEN, true) === true;
    }

    /**
     * @return 'off'|'fixes'|'all'
     */
    public static function automaticUpdates(): string
    {
        $level = self::read(self::AUTOMATIC_UPDATES);

        return in_array($level, self::UPDATE_LEVELS, true) ? $level : 'off';
    }
}
