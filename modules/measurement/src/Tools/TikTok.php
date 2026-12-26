<?php

namespace Narvi\Measurement\Tools;

use App\Models\Integration;
use Illuminate\Support\Facades\Http;
use Narvi\Core\Modules\IntegrationGroup;
use Narvi\Measurement\ServerEvent;
use Narvi\Measurement\ServiceRefused;
use stdClass;

class TikTok extends Tool implements TakesServerEvents
{
    public static function name(): string
    {
        return 'tiktok';
    }

    public function title(): string
    {
        return 'TikTok';
    }

    public function group(): IntegrationGroup
    {
        return IntegrationGroup::Advertising;
    }

    public function description(): string
    {
        return __('Which of your ads on TikTok lead to a message, a call or an order.');
    }

    public function visitorData(): ?string
    {
        return __('The whole address of each page that a visitor opens, which ad they came from, their messages and orders without their content, their IP address and a code that recognizes their browser go to TikTok, which can use them for its own advertising. Keep "Automatic advanced matching" off in TikTok, or it also reads what visitors type. With a key for the events from the server, the server also says each form and order, with the same data.');
    }

    protected function properties(): array
    {
        return ['pixelId' => ['type' => 'string', 'title' => __('Pixel ID'), 'pattern' => '^[A-Z0-9]{10,30}$', 'description' => __('The code of the pixel in the Events Manager of TikTok, such as "C4ABCDEFGH1234567890".')]];
    }

    protected function script(stdClass $settings): string
    {
        return "https://analytics.tiktok.com/i18n/pixel/events.js?sdkid={$settings->pixelId}&lib=ttq";
    }

    public function hosts(): array
    {
        return ['https://analytics.tiktok.com'];
    }

    public function leaves(): array
    {
        return ['_tt', 'tt_', 'ttcsid'];
    }

    public function secrets(): array
    {
        return ['key' => ['label' => __('Key for the events from the server'), 'required' => false, 'hint' => __('The access token of the Events API, from the settings of the pixel in the Events Manager. Without it only the browser says what happened, and some browsers block that. Also with it nothing is sent for who did not agree.')]];
    }

    /**
     * @see https://business-api.tiktok.com/portal/docs?id=1771101303285761
     */
    public function take(Integration $connection, ServerEvent $event): void
    {
        ['fields' => $fields, 'visit' => $visit] = $event->payload ?? throw new ServiceRefused('Nothing to send.');

        $answer = Http::timeout(10)->withHeader('Access-Token', $connection->secrets['key'] ?? '')->post('https://business-api.tiktok.com/open_api/v1.3/event/track/', [
            'event_source' => 'web',
            'event_source_id' => $connection->settings?->pixelId,
            'data' => [[
                'event' => $this->names()[$event->name],
                'event_time' => $event->happened_at->getTimestamp(),
                'event_id' => $event->event_id,
                'user' => (object) array_filter(['ip' => $visit['ip'], 'user_agent' => $visit['agent'], 'ttp' => $visit['cookies']['_ttp'] ?? null]),
                'page' => ['url' => $visit['address']],
                ...$event->name === 'purchase' ? ['properties' => [
                    'contents' => array_map(fn (array $item): array => [
                        'content_id' => $item['sku'], 'content_type' => 'product', 'quantity' => $item['quantity'], 'price' => ServerEvent::decimal($item['value'], $fields['currency']),
                    ], $fields['items']),
                    'value' => ServerEvent::decimal($fields['value'], $fields['currency']),
                    'currency' => $fields['currency'],
                ]] : [],
            ]],
        ]);

        // It answers 200 to an error too, with a code of its own.
        if (! $answer->successful() || $answer->json('code') !== 0) {
            throw ServiceRefused::answer($this->title(), $answer, 'message');
        }
    }
}
