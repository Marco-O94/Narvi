<?php

namespace Narvi\Core\Modules;

/**
 * A tool that can take events from the server too, those of App\Events\EventConfirmed. For the others nothing of a visitor is kept.
 */
interface ServerMeasurementAdapter extends MeasurementAdapter
{
    /** Whether it takes them now, such as once a person typed the key for them. */
    public function hearsServer(): bool;
}
