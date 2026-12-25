<?php

namespace Narvi\Payments;

use App\Models\Integration;
use Illuminate\Http\Request;

/**
 * A service that takes the money, on a page of its own: no card data passes through the site. Its class is also the adapter of its integration
 * "shop/<name>", which keeps the keys. No method is called inside a transaction, and each gives up after some seconds.
 */
interface PaymentProvider
{
    /**
     * What it can do. Nothing else may be assumed of it.
     */
    public function capabilities(): Capabilities;

    /**
     * What the visitor reads, such as "Card".
     */
    public function label(string $language): string;

    /**
     * Whether the keys are for trying it out. With an unknown kind of key it is true, so that it never opens the shop.
     */
    public function isTest(Integration $connection): bool;

    /**
     * Make the page on which the visitor pays. Called again for the same payment it gives the same one.
     *
     * @throws ProviderRefused
     * @throws ProviderUnreachable
     */
    public function start(Payment $payment, string $return, string $cancel, Integration $connection): Handover;

    /**
     * @throws ProviderUnreachable
     */
    public function look(Payment $payment, Integration $connection): Seen;

    /**
     * Take the money of a payment that look() saw as approved. Safe to call twice. Never called when it takes the money by itself.
     *
     * @throws ProviderUnreachable
     */
    public function capture(Payment $payment, Integration $connection): Seen;

    /**
     * Make the page useless.
     *
     * @return bool false when the visitor already paid there: ask look()
     *
     * @throws ProviderUnreachable
     */
    public function close(Payment $payment, Integration $connection): bool;

    /**
     * Give money back. The id of the refund is the key by which the provider makes only one.
     *
     * @throws ProviderRefused
     * @throws ProviderUnreachable
     */
    public function refund(Refund $refund, Integration $connection): SeenRefund;

    /**
     * @return SeenRefund|null null when the provider does not know it
     *
     * @throws ProviderUnreachable
     */
    public function lookRefund(Refund $refund, Integration $connection): ?SeenRefund;

    /**
     * Check a message and read what it is about.
     *
     * @throws BadSignature
     * @throws ProviderUnreachable when it cannot be checked now
     */
    public function hear(Request $request, Integration $connection): Heard;
}
