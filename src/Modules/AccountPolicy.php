<?php

namespace Narvi\Core\Modules;

/**
 * Who may have an account, and whether it waits to be let into the admin panel.
 *
 * It never lets anyone in: only an administrator approves an account for the panel.
 */
interface AccountPolicy
{
    /**
     * Whether a visitor may create an account now, with the registration form.
     */
    public function allowsRegistration(): bool;

    /**
     * Whether an account being created waits for an administrator to approve it for the panel.
     *
     * With false it is a complete account that has nothing to do with the panel, such as a customer of a shop.
     */
    public function needsApproval(): bool;
}
