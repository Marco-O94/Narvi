<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;
use stdClass;

/**
 * The server knows that something of schemas/events.json happened, and the visitor agreed that some tools hear of it. Sent by
 * App\Measurement::confirm().
 *
 * Sent while somebody waits for an answer: a listener writes with defer(), and never calls another service.
 */
final readonly class EventConfirmed
{
    use Dispatchable;

    /**
     * @param  string  $id  the same in the browser, so that a tool counts the two as one
     * @param  array{tools: list<string>, address: string, ip: string|null, agent: string, cookies: array<string, string>}  $visit  from App\Measurement::visit(). Only "tools" may hear of it
     */
    public function __construct(public string $name, public stdClass $fields, public string $id, public array $visit) {}
}
