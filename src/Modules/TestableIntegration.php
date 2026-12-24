<?php

namespace Narvi\Core\Modules;

use App\Models\Integration;

/**
 * An integration that can send a test, when an administrator asks for one.
 */
interface TestableIntegration extends IntegrationAdapter
{
    /**
     * Ask the service, with a short timeout: a person is waiting. When it throws, the panel says that the service did not answer.
     *
     * @return array{ok: bool, sent: string, received: string} what was sent and what came back, in plain words
     */
    public function sendTest(Integration $connection): array;
}
