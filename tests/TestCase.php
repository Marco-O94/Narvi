<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;
use Monolog\Handler\TestHandler;

require_once __DIR__.'/disk.php';

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Or the calls of the tests would mix with those of a site in the audit log.
        config(['logging.channels.mcp' => ['driver' => 'monolog', 'handler' => TestHandler::class]]);
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
