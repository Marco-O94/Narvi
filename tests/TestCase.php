<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;
use Monolog\Handler\TestHandler;
use Narvi\Core\Modules\Modules;

require_once __DIR__.'/disk.php';

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Or the calls of the tests would mix with those of a site in the audit log.
        config(['logging.channels.mcp' => ['driver' => 'monolog', 'handler' => TestHandler::class]]);
    }

    /**
     * Turn on a module that starts off, before anything else in setUp(). Without its package the test is skipped.
     */
    protected function loadModule(string $module): void
    {
        $modules = app(Modules::class);

        if (in_array($module, $modules->off, true)) {
            $modules->load($this->app, $module);
        }

        if (! in_array($module, $modules->names(), true)) {
            $this->markTestSkipped('The module is not installed.');
        }
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
