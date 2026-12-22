<?php

namespace App\Installation;

/**
 * The outcome of one step of narvi:install or narvi:doctor.
 */
final readonly class Check
{
    /**
     * @param  'ok'|'failed'|'skipped'  $status
     * @param  string|null  $fix  what to do about a failure
     */
    public function __construct(
        public string $name,
        public string $status,
        public string $message,
        public ?string $fix = null,
    ) {}
}
