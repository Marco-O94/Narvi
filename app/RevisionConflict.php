<?php

namespace App;

use Illuminate\Validation\ValidationException;
use Narvi\Core\Blocks\Violation;

/**
 * A write based on a state that is no longer the current one. Nothing is written.
 *
 * The panel shows it as an error of the field "revision", and the tools of the MCP server as the violation.
 */
final class RevisionConflict extends ValidationException
{
    public Violation $violation;

    /**
     * @param  string  $subject  what changed: "page", "site", or the name of something of a module
     * @param  int|null  $current  null when it is gone
     * @param  string|null  $reader  the tool that reads the current state, when it is not get_page or get_site
     */
    public static function check(string $subject, int $expected, ?int $current, ?string $reader = null): void
    {
        if ($expected === $current) {
            return;
        }

        $reader ??= "get_$subject";

        // One whole text for each subject, because another language needs its gender. They are in lang/keys/, and those of a module in its own.
        $says = $current === null
            ? "This $subject was deleted in the meantime. Nothing was saved."
            : "This $subject was changed after you opened it. Nothing was saved, so that the other change is not lost.";

        $conflict = self::withMessages(['revision' => __($says)]);
        $conflict->violation = new Violation($subject, '', 'conflict', $current === null
            ? "The $subject was deleted in the meantime. Nothing was written."
            : "The $subject changed: it is now at revision $current, and this call is based on revision $expected. Nothing was written. Read it again with $reader, apply your change to what you read, and send its revision.", $current);

        throw $conflict;
    }

    /**
     * What is stored without a revision, in few characters, for a form that saves all of it at once.
     *
     * @param  array<int|string, mixed>  $stored
     */
    public static function seen(array $stored): string
    {
        return hash('xxh128', (string) json_encode($stored));
    }

    /**
     * Refuse a form that was opened before somebody else saved the same. Call it where nobody can write in the meantime.
     *
     * @param  string  $seen  from seen(), as the form got it
     * @param  array<int|string, mixed>  $stored
     *
     * @throws ValidationException
     */
    public static function refuseUnlessSeen(string $seen, array $stored): void
    {
        if (! hash_equals(self::seen($stored), $seen)) {
            throw ValidationException::withMessages(['revision' => __('Somebody changed this after you opened it. Nothing was saved, so that the other change is not lost.')]);
        }
    }
}
