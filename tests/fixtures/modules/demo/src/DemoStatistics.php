<?php

namespace Tests\fixtures\modules\demo\src;

use App\Models\Integration;
use Illuminate\Support\Facades\Http;
use Narvi\Core\Modules\IntegrationGroup;
use Narvi\Core\Modules\MeasurementAdapter;
use Narvi\Core\Modules\Purpose;
use Narvi\Core\Modules\TestableIntegration;

/**
 * A service that an administrator connects, and that a page then loads.
 */
class DemoStatistics implements MeasurementAdapter, TestableIntegration
{
    public function title(): string
    {
        return 'Demo statistics';
    }

    public function description(): string
    {
        return 'Counts the visits.';
    }

    public function group(): IntegrationGroup
    {
        return IntegrationGroup::Statistics;
    }

    public function visitorData(): ?string
    {
        return 'The address of each page that a visitor opens goes to Demo.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'required' => ['property'], 'properties' => [
            'property' => ['type' => 'string', 'pattern' => '^A-[0-9]+$', 'description' => 'The code of the site, such as "A-1".'],
            'anonymous' => ['type' => 'boolean', 'default' => true, 'description' => 'Leave out the end of the address of each visitor.'],
        ]];
    }

    public function secrets(): array
    {
        return ['key' => ['label' => 'Key'], 'backupKey' => ['label' => 'Second key', 'required' => false, 'for' => 'property']];
    }

    public function sendTest(Integration $connection): array
    {
        $answer = Http::timeout(5)->withToken($connection->secrets['key'])->post('https://demo.example/test', ['property' => $connection->settings->property]);

        return ['ok' => $answer->successful(), 'sent' => "A test event for {$connection->settings->property}", 'received' => $answer->successful() ? 'Demo took it.' : 'Demo refused it: '.$answer->body()];
    }

    public function purpose(): Purpose
    {
        return Purpose::Statistics;
    }

    public function settings(): ?array
    {
        $connection = Integration::connected('demo/statistics');

        return $connection === null ? null : (array) $connection->settings;
    }

    public function names(): array
    {
        return ['cart_add' => 'add_to_cart'];
    }

    public function hosts(): array
    {
        return ['https://demo.example'];
    }

    public function leaves(): array
    {
        return ['_demo_'];
    }
}
