<?php

namespace Narvi\Payments;

use App\Models\Integration;
use App\Site;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;

/**
 * PayPal Checkout: the visitor agrees on a page of PayPal, and then this server takes the money.
 *
 * @see https://developer.paypal.com/docs/api/orders/v2/
 * @see https://developer.paypal.com/docs/api/webhooks/v1/#verify-webhook-signature_post
 */
final class PayPal extends HostedProvider
{
    public const string NAME = 'paypal';

    private const array MESSAGES = [
        'CHECKOUT.ORDER.APPROVED', 'PAYMENT.CAPTURE.COMPLETED', 'PAYMENT.CAPTURE.PENDING', 'PAYMENT.CAPTURE.DECLINED', 'PAYMENT.CAPTURE.DENIED', 'PAYMENT.CAPTURE.REFUNDED',
        'PAYMENT.CAPTURE.REVERSED', 'PAYMENT.REFUND.PENDING', 'PAYMENT.REFUND.FAILED', 'CUSTOMER.DISPUTE.CREATED',
    ];

    /** Of the languages with one country, because PayPal wants both. For another one it asks the browser. */
    private const array LOCALES = ['en' => 'en-GB', 'it' => 'it-IT', 'de' => 'de-DE', 'fr' => 'fr-FR', 'es' => 'es-ES'];

    /** The headers of a message, by the names under which PayPal checks them. */
    private const array SIGNATURE = [
        'auth_algo' => 'PayPal-Auth-Algo', 'cert_url' => 'PayPal-Cert-Url', 'transmission_id' => 'PayPal-Transmission-Id', 'transmission_sig' => 'PayPal-Transmission-Sig',
        'transmission_time' => 'PayPal-Transmission-Time',
    ];

    /** How many messages of one address PayPal may refuse in a minute, before this server asks PayPal about no more of them. */
    private const int WRONG = 20;

    public function title(): string
    {
        return 'PayPal';
    }

    public function description(): string
    {
        return __('Visitors pay with their PayPal account, or with what PayPal offers them, on a page of PayPal. The sandbox lets only administrators try it.');
    }

    public function visitorData(): string
    {
        return __('The name and the address of the delivery, the amount, the language and the address of the page of their order or booking go to PayPal for each visitor who pays there.');
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'required' => ['environment', 'clientId', 'webhookId'], 'properties' => [
            'environment' => ['type' => 'string', 'enum' => ['sandbox', 'live'], 'default' => 'sandbox', 'description' => __('“sandbox” to try it without money, “live” to sell. Each has its own client ID, secret and webhook.')],
            'clientId' => ['type' => 'string', 'title' => 'Client ID', 'pattern' => '^[A-Za-z0-9_-]{10,200}$', 'description' => __('Of the app that you made at developer.paypal.com. It is not a secret.')],
            'webhookId' => ['type' => 'string', 'title' => 'Webhook ID', 'pattern' => '^[A-Za-z0-9]{1,50}$', 'description' => __('PayPal shows it next to the webhook, after you added the address above.')],
        ]];
    }

    public function secrets(): array
    {
        return ['clientSecret' => ['label' => 'Client secret', 'for' => 'environment']];
    }

    public function messagesHint(): string
    {
        return __('In your app at developer.paypal.com add this address as a webhook, and choose these events: :events. The invented messages of the simulator of PayPal are refused here, because PayPal does not sign them.', ['events' => implode(', ', self::MESSAGES)]);
    }

    public function label(string $language): string
    {
        return 'PayPal';
    }

    public function capabilities(): Capabilities
    {
        return new Capabilities(hostedPage: true, takesByItself: false, holdsForLater: false, closesPage: false, refunds: true, refundsInPart: true, canBeSlow: false, canRefuseSlow: false);
    }

    public function isTest(Integration $connection): bool
    {
        return ($connection->settings->environment ?? null) !== 'live';
    }

    public function start(Payment $payment, string $return, string $cancel, Integration $connection): Handover
    {
        $asked = $payment->asked();
        $address = $asked->address;
        $answer = $this->call($connection, 'post', '/v2/checkout/orders', [
            'intent' => 'CAPTURE',
            'purchase_units' => [[
                'custom_id' => $payment->id,
                'description' => mb_substr($asked->description, 0, 127),
                'amount' => ['currency_code' => $payment->currency, 'value' => Money::decimal($payment->amount, $payment->currency)],
                ...$address === null ? [] : ['shipping' => [
                    'name' => ['full_name' => $address['name']],
                    'address' => array_filter([
                        'address_line_1' => $address['line1'], 'address_line_2' => $address['line2'], 'admin_area_2' => $address['city'], 'admin_area_1' => $address['region'],
                        'postal_code' => $address['postcode'], 'country_code' => $address['country'],
                    ], filled(...)),
                ]],
            ]],
            'payment_source' => ['paypal' => ['experience_context' => array_filter([
                'brand_name' => mb_substr(Site::current()->name, 0, 127),
                'locale' => self::LOCALES[explode('-', $asked->language)[0]] ?? null,
                'shipping_preference' => $address === null ? 'NO_SHIPPING' : 'SET_PROVIDED_ADDRESS',
                'user_action' => 'PAY_NOW',
                // Otherwise some pay with money that takes days.
                'payment_method_preference' => 'IMMEDIATE_PAYMENT_REQUIRED',
                'return_url' => $return,
                'cancel_url' => $cancel,
            ], filled(...))]],
        ], $payment->id);
        $reference = self::text($answer->json('id'));
        $links = array_column((array) $answer->json('links'), 'href', 'rel');
        $url = self::text($links['payer-action'] ?? $links['approve'] ?? null);

        if (! $answer->successful() || $reference === null) {
            throw new ProviderRefused($this->said($answer));
        }

        if ($url === null || ! self::isOfPayPal($url)) {
            throw new ProviderRefused('PayPal gave no page on which to pay.');
        }

        return new Handover($reference, $url);
    }

    public function look(Payment $payment, Integration $connection): Seen
    {
        $answer = $this->call($connection, 'get', "/v2/checkout/orders/$payment->reference");

        if (! $answer->successful()) {
            throw new ProviderUnreachable($this->said($answer));
        }

        $unit = (array) $answer->json('purchase_units.0');
        $state = $answer->json('status');

        if ($state !== 'COMPLETED') {
            $status = match ($state) {
                'APPROVED' => SeenStatus::Approved,
                'VOIDED' => SeenStatus::Expired,
                // PayPal keeps its page open longer than anybody waits.
                'CREATED', 'SAVED', 'PAYER_ACTION_REQUIRED' => $payment->closes_at <= now() ? SeenStatus::Expired : SeenStatus::Open,
                default => throw new ProviderUnreachable('PayPal answered with a state that is not known.'),
            };

            return $this->seen($status, $unit, $unit, $connection);
        }

        // An order that is completed says nothing about the money: its capture does.
        $captures = array_filter((array) ($unit['payments']['captures'] ?? []), is_array(...));
        $isLost = fn (array $capture): bool => in_array($capture['status'] ?? null, ['DECLINED', 'FAILED'], true);
        $capture = array_find($captures, fn (array $one): bool => ! $isLost($one)) ?? array_last($captures) ?? throw new ProviderUnreachable('PayPal did not say what became of the money.');
        $status = match ($capture['status'] ?? null) {
            'COMPLETED', 'REFUNDED', 'PARTIALLY_REFUNDED' => SeenStatus::Paid,
            'PENDING' => SeenStatus::Processing,
            'DECLINED', 'FAILED' => SeenStatus::Failed,
            default => throw new ProviderUnreachable('PayPal answered with a state that is not known.'),
        };

        return $this->seen($status, $capture, $unit, $connection, self::text($capture['id'] ?? null));
    }

    public function capture(Payment $payment, Integration $connection): Seen
    {
        $answer = $this->call($connection, 'post', "/v2/checkout/orders/$payment->reference/capture", [], Uuid::uuid5($payment->id, 'capture')->toString());

        if ($answer->status() === 422 && $this->issue($answer) !== 'ORDER_ALREADY_CAPTURED') {
            return new Seen(SeenStatus::Failed, isTest: $this->isTest($connection), ours: $payment->id, error: $this->said($answer));
        }

        if (! $answer->successful() && $answer->status() !== 422) {
            throw new ProviderUnreachable($this->said($answer));
        }

        // The answer of a capture is short, and this one is the whole.
        return $this->look($payment, $connection);
    }

    public function close(Payment $payment, Integration $connection): bool
    {
        // Nothing to call: no money moves before capture(), which only the newest payment gets, and only while it is waited for.
        return true;
    }

    public function refund(Refund $refund, Integration $connection): SeenRefund
    {
        $payment = $refund->payment;
        $currency = (string) ($payment->received_currency ?? $payment?->currency);
        $answer = $this->call($connection, 'post', "/v2/payments/captures/{$payment?->charge}/refund", [
            'amount' => ['value' => Money::decimal($refund->amount, $currency), 'currency_code' => $currency], 'custom_id' => $refund->id,
        ], $refund->id);

        return $answer->successful() ? $this->seenRefund((array) $answer->json(), $refund->amount) : throw new ProviderRefused($this->said($answer));
    }

    public function lookRefund(Refund $refund, Integration $connection): ?SeenRefund
    {
        if ($refund->reference === null) {
            return $this->findRefund($refund, $connection);
        }

        $answer = $this->call($connection, 'get', "/v2/payments/refunds/$refund->reference");

        if ($answer->status() === 404) {
            return null;
        }

        if (! $answer->successful()) {
            throw new ProviderUnreachable($this->said($answer));
        }

        return self::captureOf((array) $answer->json()) === $refund->payment?->charge ? $this->seenRefund((array) $answer->json(), $refund->amount) : null;
    }

    public function hear(Request $request, Integration $connection): Heard
    {
        $body = $request->getContent();
        $signature = array_map(fn (string $header): ?string => self::text($request->header($header)), self::SIGNATURE);
        $message = json_decode($body, true);
        $id = self::text($message['id'] ?? null);
        $type = self::text($message['event_type'] ?? null);

        // What cannot be of PayPal is refused here: each question to it costs time, and anybody can send something.
        if (in_array(null, [...$signature, $id, $type], true) || ! self::isOfPayPal($signature['cert_url']) || preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(\.\d+)?(Z|[+-]\d\d:?\d\d)$/D', $signature['transmission_time']) !== 1) {
            throw new BadSignature;
        }

        $sender = 'shop-paypal-wrong|'.hash('sha256', (string) $request->ip());

        if (RateLimiter::tooManyAttempts($sender, self::WRONG)) {
            // Not "wrong": a true one comes again later.
            throw new ProviderUnreachable('Too many messages that are not of PayPal came from this address.');
        }

        // Put together as text, with the message as it came: encoded again it would be another one, and PayPal would refuse it.
        $asked = substr(json_encode([...$signature, 'webhook_id' => $connection->settings->webhookId ?? ''], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE), 0, -1).',"webhook_event":'.$body.'}';
        $answer = $this->call($connection, 'post', '/v1/notifications/verify-webhook-signature', $asked);

        if (in_array($answer->status(), [401, 403], true)) {
            throw new ProviderUnreachable($this->said($answer));
        }

        if ($answer->json('verification_status') !== 'SUCCESS') {
            RateLimiter::hit($sender);

            throw new BadSignature;
        }

        $resource = is_array($message['resource'] ?? null) ? $message['resource'] : [];
        $about = self::text($resource['id'] ?? null);
        $isRefund = $type === 'PAYMENT.CAPTURE.REFUNDED' || str_starts_with($type, 'PAYMENT.REFUND.');

        return new Heard(
            $id,
            $type,
            ours: self::text($resource['custom_id'] ?? $resource['purchase_units'][0]['custom_id'] ?? null),
            reference: $type === 'CHECKOUT.ORDER.APPROVED' ? $about : self::text($resource['supplementary_data']['related_ids']['order_id'] ?? null),
            charge: match (true) {
                $type === 'CUSTOMER.DISPUTE.CREATED' => self::text($resource['disputed_transactions'][0]['seller_transaction_id'] ?? null),
                default => self::captureOf($resource) ?? (str_starts_with($type, 'PAYMENT.CAPTURE.') && ! $isRefund ? $about : null),
            },
            isDispute: in_array($type, ['CUSTOMER.DISPUTE.CREATED', 'PAYMENT.CAPTURE.REVERSED'], true),
            refund: $isRefund ? $about : null,
        );
    }

    public function sendTest(Integration $connection): array
    {
        $sent = 'A question about the webhook. Nothing is charged';
        $answer = $this->call($connection, 'get', "/v1/notifications/webhooks/{$connection->settings?->webhookId}");

        if (! $answer->successful()) {
            return ['ok' => false, 'sent' => $sent, 'received' => $answer->status() === 404 ? 'PayPal knows the keys, and not this webhook ID.' : $this->said($answer)];
        }

        $missing = array_diff(self::MESSAGES, array_column((array) $answer->json('event_types'), 'name'));
        $problems = [
            ...$answer->json('url') === $this->messagesAt() ? [] : ['the webhook has another address than '.$this->messagesAt()],
            // One that takes all of them has the name "*".
            ...$missing === [] || $answer->json('event_types.0.name') === '*' ? [] : ['the webhook lacks '.implode(', ', $missing)],
        ];
        $kind = $this->isTest($connection) ? 'This is the sandbox, so only administrators can try to buy. ' : 'This is the real PayPal. ';

        return ['ok' => $problems === [], 'sent' => $sent, 'received' => $problems === [] ? "PayPal knows the keys and the webhook. $kind{$this->lastMessage($connection)}" : 'PayPal knows the keys, but '.implode(', and ', $problems).'.'];
    }

    /**
     * @param  array<string, mixed>|string  $values  or the whole body as text
     * @param  string|null  $key  by which PayPal does the same thing only once
     */
    private function call(Integration $connection, string $method, string $path, array|string $values = [], ?string $key = null): Response
    {
        $send = fn (string $token): Response => $this->ask(function (PendingRequest $request) use ($connection, $method, $path, $values, $key, $token): Response {
            $request = $request->withToken($token)->withHeaders(['Prefer' => 'return=representation', ...$key === null ? [] : ['PayPal-Request-Id' => $key]]);

            return $method === 'get'
                ? $request->get($this->host($connection).$path)
                : $request->withBody(is_string($values) ? $values : json_encode((object) $values, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE), 'application/json')->post($this->host($connection).$path);
        });
        $answer = $send($this->token($connection));

        // A token can end before its time.
        return $this->marked($connection, $answer->status() === 401 ? $send($this->token($connection, isNew: true)) : $answer);
    }

    /**
     * Kept, because PayPal gives one for hours and asks not to make one for each request.
     */
    private function token(Integration $connection, bool $isNew = false): string
    {
        $id = (string) ($connection->settings->clientId ?? '');
        $secret = $connection->savedSecrets()['clientSecret'] ?? '';
        $name = 'shop-paypal-'.hash('sha256', "{$this->host($connection)} $id $secret");
        $kept = $isNew ? null : rescue(fn (): string => Crypt::decryptString((string) Cache::get($name)), null, report: false);

        if (is_string($kept)) {
            return $kept;
        }

        $answer = $this->marked($connection, $this->ask(fn (PendingRequest $request): Response => $request->asForm()->withBasicAuth($id, $secret)->post($this->host($connection).'/v1/oauth2/token', ['grant_type' => 'client_credentials'])));
        $token = self::text($answer->json('access_token')) ?? throw new ProviderUnreachable('PayPal refused the client ID or its secret.');
        Cache::put($name, Crypt::encryptString($token), max(1, (int) $answer->json('expires_in') - 300));

        return $token;
    }

    private static function isOfPayPal(string $url): bool
    {
        return parse_url($url, PHP_URL_SCHEME) === 'https' && str_ends_with('.'.parse_url($url, PHP_URL_HOST), '.paypal.com');
    }

    private function host(Integration $connection): string
    {
        return $this->isTest($connection) ? 'https://api-m.sandbox.paypal.com' : 'https://api-m.paypal.com';
    }

    /**
     * @param  array<string, mixed>  $from  what has the amount
     * @param  array<string, mixed>  $unit
     */
    private function seen(SeenStatus $status, array $from, array $unit, Integration $connection, ?string $charge = null): Seen
    {
        $currency = self::text($from['amount']['currency_code'] ?? null);

        return new Seen(
            $status,
            $currency === null ? null : Money::cents((string) ($from['amount']['value'] ?? ''), $currency),
            $currency,
            $this->isTest($connection),
            self::text($unit['custom_id'] ?? $from['custom_id'] ?? null),
            $charge,
            $status === SeenStatus::Failed ? 'The payment did not go through.' : null,
        );
    }

    /**
     * @param  array<string, mixed>  $refund
     */
    private function seenRefund(array $refund, ?int $asked): SeenRefund
    {
        $status = match ($refund['status'] ?? null) {
            'COMPLETED' => RefundStatus::Done,
            'PENDING' => RefundStatus::Pending,
            'FAILED', 'CANCELLED' => RefundStatus::Failed,
            default => throw new ProviderUnreachable('PayPal answered with a state that is not known.'),
        };

        return new SeenRefund(
            (string) ($refund['id'] ?? ''),
            $status,
            Money::cents((string) ($refund['amount']['value'] ?? ''), (string) ($refund['amount']['currency_code'] ?? 'EUR')) ?? $asked ?? throw new ProviderUnreachable('PayPal did not say how much went back.'),
            $status === RefundStatus::Failed ? 'PayPal could not give the money back.' : null,
            self::text($refund['custom_id'] ?? null),
        );
    }

    /**
     * PayPal has no list of the refunds of a capture. The order holds them.
     */
    private function findRefund(Refund $refund, Integration $connection): ?SeenRefund
    {
        $answer = $this->call($connection, 'get', "/v2/checkout/orders/{$refund->payment?->reference}");

        if (! $answer->successful()) {
            throw new ProviderUnreachable($this->said($answer));
        }

        $found = array_find((array) $answer->json('purchase_units.0.payments.refunds'), fn (mixed $one): bool => is_array($one) && ($one['custom_id'] ?? null) === $refund->id);

        return $found === null ? null : $this->seenRefund($found, $refund->amount);
    }

    /**
     * The capture that a refund names in its links.
     *
     * @param  array<string, mixed>  $resource
     */
    private static function captureOf(array $resource): ?string
    {
        $up = (string) self::text(array_column((array) ($resource['links'] ?? []), 'href', 'rel')['up'] ?? null);

        return str_contains($up, '/payments/captures/') ? Str::afterLast($up, '/') : null;
    }

    private function issue(Response $answer): ?string
    {
        return self::text($answer->json('details.0.issue'));
    }

    /**
     * Its codes and not its message, which can repeat an address.
     */
    private function said(Response $answer): string
    {
        $codes = array_filter([self::text($answer->json('name')) ?? self::text($answer->json('error')), $this->issue($answer)]);

        return "PayPal refused it, with the status {$answer->status()}".($codes === [] ? '.' : ': '.implode(', ', $codes).'.');
    }
}
