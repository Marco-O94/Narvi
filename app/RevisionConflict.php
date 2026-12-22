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
     * @param  'page'|'site'  $subject
     * @param  int|null  $current  null when the page is gone
     */
    public static function check(string $subject, int $expected, ?int $current): void
    {
        if ($expected === $current) {
            return;
        }

        $conflict = self::withMessages(['revision' => $current === null
            ? __('This page was deleted in the meantime. Nothing was saved.')
            : __("This $subject was changed after you opened it. Nothing was saved, so that the other change is not lost."),
        ]);
        $conflict->violation = new Violation($subject, '', 'conflict', $current === null
            ? 'The page was deleted in the meantime. Nothing was written.'
            : "The $subject changed: it is now at revision $current, and this call is based on revision $expected. Nothing was written. Read it again with get_$subject, apply your change to what you read, and send its revision.", $current);

        throw $conflict;
    }
}
