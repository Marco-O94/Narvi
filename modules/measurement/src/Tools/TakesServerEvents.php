<?php

namespace Narvi\Measurement\Tools;

use App\Models\Integration;
use Narvi\Core\Modules\ServerMeasurementAdapter;
use Narvi\Core\Modules\TestableIntegration;
use Narvi\Measurement\ServerEvent;
use Narvi\Measurement\ServiceRefused;

/**
 * A tool that takes an event from the server too, and counts it once with the same one from the browser.
 */
interface TakesServerEvents extends ServerMeasurementAdapter, TestableIntegration
{
    /**
     * Send it, with its id. Nothing of a customer goes with it, not even hashed: only what the script of the tool already gets from the browser.
     *
     * @throws ServiceRefused
     */
    public function take(Integration $connection, ServerEvent $event): void;
}
