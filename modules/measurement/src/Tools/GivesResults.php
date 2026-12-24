<?php

namespace Narvi\Measurement\Tools;

use App\Models\Integration;
use Narvi\Core\Modules\TestableIntegration;
use Narvi\Measurement\ServiceRefused;
use stdClass;

/**
 * A tool whose numbers the server can read, once a person gives it the key. Narvi\Measurement\Results asks once a day.
 */
interface GivesResults extends TestableIntegration
{
    /** Which site the tool counts with these settings: the numbers of another one are never mixed with them. */
    public function counted(stdClass $settings): string;

    /** What its numbers do not say, in plain words for a person and for an agent. Null when they say all. */
    public function gaps(): ?string;

    /**
     * How many times each event of schemas/events.json happened on a day, by the days of the tool.
     *
     * @param  string  $day  as YYYY-MM-DD
     * @return list<array{string|null, string, int}> the path or the address of the page, null when the tool does not say it, our name of the event, and how many
     *
     * @throws ServiceRefused
     */
    public function day(Integration $connection, string $day): array;
}
