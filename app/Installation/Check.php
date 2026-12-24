<?php

namespace App\Installation;

/**
 * The outcome of one step of narvi:install or narvi:doctor.
 */
final readonly class Check
{
    /**
     * @param  'ok'|'warning'|'failed'|'skipped'  $status  a warning is about a site that works, and could do better
     * @param  string|null  $fix  what to do about a failure or a warning
     */
    public function __construct(
        public string $name,
        public string $status,
        public string $message,
        public ?string $fix = null,
    ) {}
}
