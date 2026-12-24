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

        $conflict = self::withMessages(['revision' => $current === null
            ? __("This $subject was deleted in the meantime. Nothing was saved.")
            : __("This $subject was changed after you opened it. Nothing was saved, so that the other change is not lost."),
        ]);
        $conflict->violation = new Violation($subject, '', 'conflict', $current === null
            ? "The $subject was deleted in the meantime. Nothing was written."
            : "The $subject changed: it is now at revision $current, and this call is based on revision $expected. Nothing was written. Read it again with $reader, apply your change to what you read, and send its revision.", $current);

        throw $conflict;
    }
}
