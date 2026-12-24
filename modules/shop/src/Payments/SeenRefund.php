<?php

namespace Narvi\Shop\Payments;

/**
 * What the provider itself says of a refund.
 */
final readonly class SeenRefund
{
    /**
     * @param  string|null  $error  in plain words, for the panel
     * @param  string|null  $ours  the id of our refund, as the provider repeats it. Another text, or null, when somebody made it on the site of the provider
     */
    public function __construct(public string $reference, public RefundStatus $status, public int $amount, public ?string $error = null, public ?string $ours = null) {}
}
