<?php

namespace Narvi\Payments;

use App\Models\Integration;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use LogicException;
use Narvi\Core\Modules\ChecksSecrets;

/**
 * Stripe Checkout: a page of Stripe on which a visitor pays with a card, or with what the shop chose there.
 *
 * @see https://docs.stripe.com/api/checkout/sessions
 * @see https://docs.stripe.com/webhooks#verify-manually
 */
final class Stripe extends HostedProvider implements ChecksSecrets
{
    public const string NAME = 'stripe';

    /** The answers have the form of this version, also when the account has another. */
    public const string VERSION = '2026-12-16.endive';

    /** How old a signed message may be, in seconds, so that nobody sends an old one again. */
    private const int TOLERANCE = 300;

    /** The languages of its page that a site may have. For another one Stripe asks the browser. */
    private const array LANGUAGES = [
        'ar', 'bg', 'cs', 'da', 'de', 'el', 'en', 'en-GB', 'es', 'es-419', 'et', 'fi', 'fil', 'fr', 'fr-CA', 'he', 'hr', 'hu', 'id', 'it', 'ja', 'ko', 'lt', 'lv', 'ms',
        'mt', 'nb', 'nl', 'pl', 'pt', 'pt-BR', 'ro', 'ru', 'sk', 'sl', 'sv', 'th', 'tr', 'vi', 'zh', 'zh-HK', 'zh-TW',
    ];

    /**
     * The means of payment whose money takes days: bank debits, bank transfers and vouchers.
     *
     * @see https://docs.stripe.com/payments/payment-methods/overview
     */
    private const array SLOW = [
        'acss_debit', 'au_becs_debit', 'bacs_debit', 'nz_bank_account', 'sepa_debit', 'us_bank_account', 'customer_balance', 'boleto', 'konbini', 'multibanco', 'oxxo',
    ];

    public function title(): string
    {
        return 'Stripe';
    }

    public function description(): string
    {
        return __('Visitors pay by card, or with what you turn on at Stripe, on a page of Stripe. A test key lets only administrators try it.');
    }

    public function visitorData(): string
    {
        return __('The email, the amount, the language and the address of the page of their order or booking go to Stripe for each visitor who pays there. Stripe asks for the card on its own page. Who chooses Klarna gives Klarna what it asks for on a page of Klarna.');
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'required' => ['klarna'], 'properties' => [
            'klarna' => ['type' => 'string', 'enum' => ['no', 'yes'], 'default' => 'no', 'title' => 'Klarna', 'description' => __('“Yes” puts Klarna beside the card. First see under Payment methods in your Dashboard if you may. Hotels, tours, events, medical services and down payments need approval: ask Stripe Support in writing. Not for companies, vouchers or gift cards. It costs more than a card (stripe.com/en-it/pricing/local-payment-methods), which you may not add to the price. Refunds: 180 days. No bank account on invoices. Never buy from yourself with it, even to test. In US dollars, who may not use it sees no Link.')],
        ]];
    }

    public function secrets(): array
    {
        return [
            'key' => ['label' => __('Secret key or restricted key'), 'hint' => __('Better a restricted key, with the permission to write Checkout Sessions and Refunds, and to read PaymentIntents. A real key has another signing secret than a test key.')],
            'webhookSecret' => ['label' => __('Signing secret'), 'hint' => __('Stripe shows it after you added the address above. It starts with whsec_.')],
        ];
    }

    public function secretErrors(array $secrets, array $saved): array
    {
        $errors = [];

        if (isset($secrets['key']) && preg_match('/^[sr]k_(test|live)_/', $secrets['key']) !== 1) {
            $errors['key'] = str_starts_with($secrets['key'], 'pk_')
                ? __('This is the publishable key. Copy the secret key, or make a restricted one.')
                : __('A key starts with sk_test_, sk_live_, rk_test_ or rk_live_.');
        }

        if (! isset($secrets['webhookSecret']) && isset($secrets['key'], $saved['key']) && self::isLive($secrets['key']) !== self::isLive($saved['key'])) {
            $errors['webhookSecret'] = __('Test keys and real keys have different webhooks. Paste the signing secret of the webhook that goes with this key.');
        }

        if (isset($secrets['webhookSecret']) && ! str_starts_with($secrets['webhookSecret'], 'whsec_')) {
            $errors['webhookSecret'] = __('A signing secret starts with whsec_.');
        }

        return $errors;
    }

    public function messagesHint(): string
    {
        return __('In the Dashboard of Stripe add this address as a webhook endpoint, and choose these events: checkout.session.completed, checkout.session.async_payment_succeeded, checkout.session.async_payment_failed, checkout.session.expired, refund.created, refund.updated, refund.failed, charge.dispute.created. Then copy its signing secret here.');
    }

    public function label(string $language): string
    {
        return self::word('stripe', $language);
    }

    public function capabilities(): Capabilities
    {
        return new Capabilities(hostedPage: true, takesByItself: true, holdsForLater: false, closesPage: true, refunds: true, refundsInPart: true, canBeSlow: true, canRefuseSlow: true);
    }

    public function isTest(Integration $connection): bool
    {
        return ! self::isLive($connection->savedSecrets()['key'] ?? '');
    }

    private static function isLive(string $key): bool
    {
        return preg_match('/^[sr]k_live_/', $key) === 1;
    }

    public function start(Payment $payment, string $return, string $cancel, Integration $connection): Handover
    {
        $asked = $payment->asked();
        $language = $asked->language;
        $isKlarna = $payment->method === Klarna::NAME;

        // Whoever offered the choice looked before. This looks at what was written since.
        if ($isKlarna && $asked->klarna !== true) {
            throw new ProviderRefused('Klarna cannot pay this.');
        }

        // Klarna is a choice of its own beside this page. Without an answer the Dashboard decides, as it did before there was a setting.
        $without = [...$asked->klarna === null ? [] : [Klarna::NAME], ...$asked->atOnce ? self::SLOW : []];
        $answer = $this->call($connection, 'post', 'checkout/sessions', [
            'mode' => 'payment',
            // One line for all of it: its sum is then always ours, and Stripe learns no more than it needs.
            'line_items' => [['quantity' => 1, 'price_data' => ['currency' => strtolower($payment->currency), 'unit_amount' => $payment->amount, 'product_data' => ['name' => $asked->description]]]],
            'client_reference_id' => $payment->id,
            'metadata' => ['payment' => $payment->id],
            'payment_intent_data' => ['metadata' => ['payment' => $payment->id]],
            'customer_email' => $asked->email,
            'expires_at' => $payment->closes_at->getTimestamp(),
            'success_url' => $return,
            'cancel_url' => $cancel,
            'locale' => array_find([$language, explode('-', $language)[0]], fn (string $one): bool => in_array($one, self::LANGUAGES, true)) ?? 'auto',
            // Otherwise Stripe may ask for another currency.
            'adaptive_pricing' => ['enabled' => 'false'],
            // Link offers Klarna too, but only to buyers in the United States (https://docs.stripe.com/payments/link/klarna), and there Klarna takes only US dollars
            // (https://docs.stripe.com/payments/klarna, "Cross-border payments"). So it stays for every other currency, and for who may use Klarna anyway.
            ...$asked->klarna !== false || $payment->currency !== 'USD' ? [] : ['wallet_options' => ['link' => ['display' => 'never']]],
            // What is left is what the owner turned on at Stripe.
            ...match (true) {
                $isKlarna => ['allowed_payment_method_types' => [Klarna::NAME]],
                $without === [] => [],
                default => ['excluded_payment_method_types' => $without],
            },
        ], $payment->id);
        $reference = self::text($answer->json('id'));
        $url = self::text($answer->json('url'));

        if (! $answer->successful() || $reference === null || $url === null || ! str_starts_with($url, 'https://')) {
            throw new ProviderRefused($this->said($answer));
        }

        // Stripe filters what it finds eligible, so its page can be left with nothing to pay with. Nobody was sent there yet.
        if ($isKlarna && is_array($left = $answer->json('payment_method_types')) && ! in_array(Klarna::NAME, $left, true)) {
            rescue(fn () => $this->call($connection, 'post', 'checkout/sessions/'.rawurlencode($reference).'/expire'), report: false);

            throw new ProviderRefused('Klarna cannot pay this.');
        }

        return new Handover($reference, $url);
    }

    public function look(Payment $payment, Integration $connection): Seen
    {
        $answer = $this->call($connection, 'get', "checkout/sessions/$payment->reference", ['expand' => ['payment_intent']]);

        if (! $answer->successful()) {
            throw new ProviderUnreachable($this->said($answer));
        }

        $intent = $answer->json('payment_intent.status');
        $status = match (true) {
            // Whatever became of the page: somebody can still be on that of Klarna when ours ends.
            $intent === 'succeeded' => SeenStatus::Paid,
            $answer->json('status') === 'open' => SeenStatus::Open,
            $answer->json('status') === 'expired' => SeenStatus::Expired,
            $answer->json('status') !== 'complete' => throw new ProviderUnreachable('Stripe answered with a state that is not known.'),
            $answer->json('payment_status') !== 'unpaid' => SeenStatus::Paid,
            in_array($intent, ['canceled', 'requires_payment_method'], true) => SeenStatus::Failed,
            default => SeenStatus::Processing,
        };

        return new Seen(
            $status,
            is_int($amount = $answer->json('amount_total')) ? $amount : null,
            strtoupper((string) self::text($answer->json('currency'))) ?: null,
            $answer->json('livemode') !== true,
            self::text($answer->json('metadata.payment')),
            self::text($answer->json('payment_intent.id')),
            $status === SeenStatus::Failed ? 'The payment did not go through.' : null,
            mayStillPay: in_array($status, [SeenStatus::Open, SeenStatus::Expired], true) && $intent !== null && ! in_array($intent, ['canceled', 'requires_payment_method'], true),
            method: $status === SeenStatus::Paid ? $this->methodOf(self::text($answer->json('payment_intent.latest_charge')), $connection) : null,
        );
    }

    /**
     * With what it was paid. A question of its own that may fail: the money is there also when the key may not read this.
     *
     * @see https://docs.stripe.com/api/charges/object
     */
    private function methodOf(?string $charge, Integration $connection): ?string
    {
        if ($charge === null) {
            return null;
        }

        try {
            $method = self::text(Http::connectTimeout(3)->timeout(3)->withoutRedirecting()->acceptJson()->withToken($connection->savedSecrets()['key'] ?? '')
                ->withHeaders(['Stripe-Version' => self::VERSION])->get('https://api.stripe.com/v1/charges/'.rawurlencode($charge))->json('payment_method_details.type'));
        } catch (ConnectionException) {
            return null;
        }

        return $method !== null && preg_match('/^[a-z0-9_]{1,50}$/D', $method) === 1 ? $method : null;
    }

    public function capture(Payment $payment, Integration $connection): Seen
    {
        throw new LogicException('Stripe takes the money by itself.');
    }

    public function close(Payment $payment, Integration $connection): bool
    {
        $answer = $this->call($connection, 'post', "checkout/sessions/$payment->reference/expire");

        return match (true) {
            $answer->successful() => true,
            // Only an open page can be closed.
            $answer->status() === 400 => false,
            default => throw new ProviderUnreachable($this->said($answer)),
        };
    }

    public function refund(Refund $refund, Integration $connection): SeenRefund
    {
        $answer = $this->call($connection, 'post', 'refunds', ['payment_intent' => $refund->payment?->charge, 'amount' => $refund->amount, 'metadata' => ['refund' => $refund->id]], $refund->id);

        return $answer->successful() ? $this->seen((array) $answer->json()) : throw new ProviderRefused($this->said($answer));
    }

    public function lookRefund(Refund $refund, Integration $connection): ?SeenRefund
    {
        $charge = $refund->payment?->charge;
        $answer = $refund->reference === null
            ? $this->call($connection, 'get', 'refunds', ['payment_intent' => $charge, 'limit' => 100])
            : $this->call($connection, 'get', "refunds/$refund->reference");

        if ($answer->status() === 404) {
            return null;
        }

        if (! $answer->successful()) {
            throw new ProviderUnreachable($this->said($answer));
        }

        $found = $refund->reference === null
            ? array_find((array) $answer->json('data'), fn (mixed $one): bool => is_array($one) && ($one['metadata']['refund'] ?? null) === $refund->id)
            : (array) $answer->json();

        return is_array($found) && ($found['payment_intent'] ?? null) === $charge ? $this->seen($found) : null;
    }

    public function hear(Request $request, Integration $connection): Heard
    {
        $body = $request->getContent();
        $time = null;
        $signatures = [];

        foreach (explode(',', (string) $request->header('Stripe-Signature')) as $part) {
            [$name, $value] = [...explode('=', trim($part), 2), ''];

            if ($name === 't') {
                $time = $value;
            } elseif ($name === 'v1') {
                // More than one while a secret is replaced. Any other name proves nothing.
                $signatures[] = $value;
            }
        }

        $secret = $connection->savedSecrets()['webhookSecret'] ?? '';
        $expected = hash_hmac('sha256', "$time.$body", $secret);

        if ($secret === '' || ! ctype_digit((string) $time) || abs(now()->getTimestamp() - (int) $time) > self::TOLERANCE || ! array_any($signatures, fn (string $one): bool => hash_equals($expected, $one))) {
            throw new BadSignature;
        }

        $message = json_decode($body, true);
        $object = is_array($message['data']['object'] ?? null) ? $message['data']['object'] : [];
        $type = (string) self::text($message['type'] ?? null);
        $isCheckout = str_starts_with($type, 'checkout.session.');
        $isDispute = $type === 'charge.dispute.created';
        $isRefund = str_starts_with($type, 'refund.');
        $charge = self::text($object['payment_intent'] ?? null);

        return new Heard(
            self::text($message['id'] ?? null) ?? throw new BadSignature,
            $type,
            ours: match (true) {
                $isCheckout => self::text($object['metadata']['payment'] ?? null),
                $isDispute || $isRefund => $this->paymentOf($charge, $connection),
                default => null,
            },
            reference: $isCheckout ? self::text($object['id'] ?? null) : null,
            charge: $charge,
            isDispute: $isDispute,
            refund: $isRefund ? self::text($object['id'] ?? null) : null,
        );
    }

    /**
     * Our name for the payment that a refund or a dispute is about, when its own message did not come yet. Null for one of another site.
     */
    private function paymentOf(?string $charge, Integration $connection): ?string
    {
        if ($charge === null || app(Providers::class)->find(self::NAME, ['charge' => $charge]) !== null) {
            return null;
        }

        $answer = $this->call($connection, 'get', 'payment_intents/'.rawurlencode($charge));

        return match (true) {
            $answer->successful() => self::text($answer->json('metadata.payment')),
            $answer->status() === 404 => null,
            default => throw new ProviderUnreachable($this->said($answer)),
        };
    }

    public function sendTest(Integration $connection): array
    {
        $sent = 'A question about the last payment page, the last payment and the last refund. Nothing is charged';
        $missing = [];

        foreach (['checkout/sessions' => 'Checkout Sessions', 'payment_intents' => 'PaymentIntents', 'refunds' => 'Refunds'] as $path => $name) {
            $answer = $this->call($connection, 'get', $path, ['limit' => 1]);

            if ($answer->status() === 403) {
                $missing[] = $name;
            } elseif (! $answer->successful()) {
                return ['ok' => false, 'sent' => $sent, 'received' => $this->said($answer)];
            }
        }

        if ($missing !== []) {
            return ['ok' => false, 'sent' => $sent, 'received' => 'Stripe knows the key, but it lacks the permission for: '.implode(', ', $missing).'.'];
        }

        return ['ok' => true, 'sent' => $sent, 'received' => ($this->isTest($connection) ? 'Stripe knows the key. It is a test key, so only administrators can try to buy. ' : 'Stripe knows the key. It is a real key. ')
            .'That a restricted key may also write Checkout Sessions and Refunds shows only with a payment and a refund. '.$this->aboutKlarna($connection).$this->lastMessage($connection)];
    }

    private function aboutKlarna(Integration $connection): string
    {
        return ($connection->settings->klarna ?? null) === 'no' ? '' : match (Klarna::look($connection)) {
            'on' => 'Klarna is on in the Dashboard. ',
            'off' => 'Klarna is off in the Dashboard. ',
            'unavailable' => 'Klarna is on in the Dashboard, but it is not available for this account. ',
            'unknown' => 'Whether Klarna is on is not known: this key may not read it, or Stripe did not answer. Look in the Dashboard. ',
        };
    }

    /**
     * @param  'get'|'post'  $method
     * @param  array<string, mixed>  $values
     * @param  string|null  $key  by which Stripe does the same thing only once
     */
    private function call(Integration $connection, string $method, string $path, array $values = [], ?string $key = null): Response
    {
        return $this->marked($connection, $this->ask(fn (PendingRequest $request): Response => $request->asForm()->withToken($connection->savedSecrets()['key'] ?? '')
            ->withHeaders(['Stripe-Version' => self::VERSION, ...$key === null ? [] : ['Idempotency-Key' => $key]])
            ->{$method}("https://api.stripe.com/v1/$path", $values)));
    }

    /**
     * @param  array<string, mixed>  $refund
     */
    private function seen(array $refund): SeenRefund
    {
        $status = match ($refund['status'] ?? null) {
            'succeeded' => RefundStatus::Done,
            'pending', 'requires_action' => RefundStatus::Pending,
            'failed', 'canceled' => RefundStatus::Failed,
            default => throw new ProviderUnreachable('Stripe answered with a state that is not known.'),
        };

        return new SeenRefund(
            (string) ($refund['id'] ?? ''),
            $status,
            (int) ($refund['amount'] ?? 0),
            $status === RefundStatus::Failed ? 'Stripe could not give the money back'.(($reason = self::text($refund['failure_reason'] ?? null)) === null ? '.' : ": $reason.") : null,
            self::text($refund['metadata']['refund'] ?? null),
        );
    }

    /**
     * Its codes and not its message, which can repeat an email.
     */
    private function said(Response $answer): string
    {
        $codes = array_filter([self::text($answer->json('error.type')), self::text($answer->json('error.code')), self::text($answer->json('error.param'))]);

        return "Stripe refused it, with the status {$answer->status()}".($codes === [] ? '.' : ': '.implode(', ', $codes).'.');
    }
}
