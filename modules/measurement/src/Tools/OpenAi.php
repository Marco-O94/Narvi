<?php

namespace Narvi\Measurement\Tools;

use App\Models\Integration;
use Illuminate\Support\Facades\Http;
use Narvi\Core\Modules\IntegrationGroup;
use Narvi\Measurement\ServerEvent;
use Narvi\Measurement\ServiceRefused;
use stdClass;

class OpenAi extends Tool implements TakesServerEvents
{
    public static function name(): string
    {
        return 'openai';
    }

    public function title(): string
    {
        return 'OpenAI (ChatGPT Ads)';
    }

    public function group(): IntegrationGroup
    {
        return IntegrationGroup::Advertising;
    }

    public function description(): string
    {
        return __('Which of your ads in ChatGPT lead to a message, a call or an order.');
    }

    public function visitorData(): ?string
    {
        return __('The path of each page that a visitor opens, which ad they came from, their messages and orders without their content, their IP address and a code that recognizes their browser go to OpenAI. Keep "Automatic advanced matching" off in Ads Manager, or it also reads what visitors type. With a key for the events from the server, the server also says each form and order, with the same data.');
    }

    protected function properties(): array
    {
        return ['pixelId' => ['type' => 'string', 'title' => __('Pixel ID'), 'pattern' => '^[A-Za-z0-9_-]{6,100}$', 'description' => __('The code of the pixel, from the conversions of Ads Manager.')]];
    }

    protected function script(stdClass $settings): string
    {
        return 'https://bzrcdn.openai.com/sdk/oaiq.min.js';
    }

    public function hosts(): array
    {
        return ['https://bzrcdn.openai.com', 'https://bzr.openai.com'];
    }

    public function leaves(): array
    {
        return ['__opp', '__obref', 'oaiq_', '__oaiq_'];
    }

    public function secrets(): array
    {
        return ['key' => ['label' => __('Key for the events from the server'), 'required' => false, 'hint' => __('The API key for conversions, from Ads Manager. Without it only the browser says what happened, and some browsers block that. Also with it nothing is sent for who did not agree.')]];
    }

    /**
     * @see https://developers.openai.com/ads/conversions-api
     */
    public function take(Integration $connection, ServerEvent $event): void
    {
        ['fields' => $fields, 'visit' => $visit] = $event->payload ?? throw new ServiceRefused('Nothing to send.');

        $answer = Http::timeout(10)->withToken($connection->secrets['key'] ?? '')->post('https://bzr.openai.com/v1/events?pid='.$connection->settings?->pixelId, ['events' => [[
            'id' => $event->event_id,
            'type' => $this->names()[$event->name],
            'timestamp_ms' => $event->happened_at->getTimestampMs(),
            'action_source' => 'web',
            'source_url' => $visit['address'],
            // The ad that brought the visitor here, from the script of OpenAI.
            ...isset($visit['cookies']['__oppref']) ? ['oppref' => $visit['cookies']['__oppref']] : [],
            'user' => (object) array_filter(['ip_address' => $visit['ip'], 'user_agent' => $visit['agent'], 'obref' => $visit['cookies']['__obref'] ?? null]),
            'data' => $event->name === 'purchase' ? [
                'type' => 'contents',
                'amount' => $fields['value'],
                'currency' => $fields['currency'],
                'contents' => array_map(fn (array $item): array => [
                    'id' => $item['sku'], 'content_type' => 'product', 'quantity' => $item['quantity'], 'amount' => $item['value'], 'currency' => $fields['currency'],
                ], $fields['items']),
            ] : ['type' => 'customer_action'],
        ]]]);

        if (! $answer->successful()) {
            throw ServiceRefused::answer($this->title(), $answer, 'error.message');
        }
    }
}
