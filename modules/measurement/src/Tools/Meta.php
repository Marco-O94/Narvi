<?php

namespace Narvi\Measurement\Tools;

use App\Models\Integration;
use Illuminate\Support\Facades\Http;
use Narvi\Core\Modules\IntegrationGroup;
use Narvi\Measurement\ServerEvent;
use Narvi\Measurement\ServiceRefused;
use stdClass;

class Meta extends Tool implements TakesServerEvents
{
    public static function name(): string
    {
        return 'meta';
    }

    public function title(): string
    {
        return 'Meta';
    }

    public function group(): IntegrationGroup
    {
        return IntegrationGroup::Advertising;
    }

    public function description(): string
    {
        return __('Which of your ads on Facebook and Instagram lead to a message, a call or an order.');
    }

    public function visitorData(): ?string
    {
        return __('The whole address of each page that a visitor opens, which ad they came from, their messages and orders without their content, their IP address and a code that recognizes their browser go to Meta, which can use them for its own advertising. Keep "Automatic advanced matching" off in Meta, or it also reads what visitors type. With a key for the events from the server, the server also says each form and order, with the same data.');
    }

    protected function properties(): array
    {
        return ['pixelId' => ['type' => 'string', 'title' => __('Pixel ID'), 'pattern' => '^[0-9]{6,20}$', 'description' => __('The number of the pixel, also called dataset, in the Events Manager of Meta.')]];
    }

    protected function script(stdClass $settings): string
    {
        return "https://connect.facebook.net/signals/config/{$settings->pixelId}";
    }

    public function hosts(): array
    {
        return ['https://connect.facebook.net', 'https://www.facebook.com'];
    }

    public function leaves(): array
    {
        return ['_fbp', '_fbc', '_fbleid'];
    }

    public function secrets(): array
    {
        return ['key' => ['label' => __('Key for the events from the server'), 'required' => false, 'hint' => __('The access token of the Conversions API, from the settings of the dataset in the Events Manager. Without it only the browser says what happened, and some browsers block that. Also with it nothing is sent for who did not agree.')]];
    }

    /**
     * @see https://developers.facebook.com/docs/marketing-api/conversions-api/using-the-api
     */
    public function take(Integration $connection, ServerEvent $event): void
    {
        ['fields' => $fields, 'visit' => $visit] = $event->payload ?? throw new ServiceRefused('Nothing to send.');

        $answer = Http::timeout(10)->post("https://graph.facebook.com/v27.0/{$connection->settings?->pixelId}/events", [
            'access_token' => $connection->secrets['key'] ?? '',
            'data' => [[
                'event_name' => $this->names()[$event->name],
                'event_time' => $event->happened_at->getTimestamp(),
                'event_id' => $event->event_id,
                'action_source' => 'website',
                'event_source_url' => $visit['address'],
                'user_data' => array_filter([
                    'client_ip_address' => $visit['ip'],
                    'client_user_agent' => $visit['agent'],
                    'fbp' => $visit['cookies']['_fbp'] ?? null,
                    'fbc' => $visit['cookies']['_fbc'] ?? null,
                ]),
                ...$event->name === 'purchase' ? ['custom_data' => [
                    'content_type' => 'product',
                    'contents' => array_map(fn (array $item): array => ['id' => $item['sku'], 'quantity' => $item['quantity']], $fields['items']),
                    'value' => ServerEvent::decimal($fields['value'], $fields['currency']),
                    'currency' => $fields['currency'],
                ]] : [],
            ]],
        ]);

        if (! $answer->successful()) {
            throw ServiceRefused::answer($this->title(), $answer, 'error.message');
        }
    }
}
