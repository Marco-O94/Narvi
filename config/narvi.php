<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Updates
    |--------------------------------------------------------------------------
    |
    | "on" looks for new releases once a day and lets the panel install them.
    | "notify" only looks: an administrator updates from the command line.
    | "off" does not look. A site deployed with git is on "notify" at most. No
    | setting changes where a release comes from or which key must sign it.
    |
    */

    'updates' => env('NARVI_UPDATES'),

    // The path of pg_dump, with pg_restore in the same folder, when it is not where Narvi looks for it.
    'pg_dump' => env('NARVI_PG_DUMP'),

];
