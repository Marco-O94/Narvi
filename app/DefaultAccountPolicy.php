<?php

namespace App;

use App\Models\Setting;
use Narvi\Core\Modules\AccountPolicy;

/**
 * Accounts are for the panel: an administrator opens registration and approves each one.
 */
class DefaultAccountPolicy implements AccountPolicy
{
    public function allowsRegistration(): bool
    {
        return Setting::registrationIsOpen();
    }

    public function needsApproval(): bool
    {
        return true;
    }
}
