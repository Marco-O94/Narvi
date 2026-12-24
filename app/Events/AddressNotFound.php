<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A visitor asked for an address of the public site where nothing is: neither a page, nor a redirect, nor one that is gone for good.
 *
 * Sent before the answer, so a listener that writes does it with defer().
 */
final readonly class AddressNotFound
{
    use Dispatchable;

    /**
     * @param  string  $path  as App\Models\Redirect::form() gives it, without the query. Whoever asked chose it, up to thousands of characters
     */
    public function __construct(public string $path) {}
}
