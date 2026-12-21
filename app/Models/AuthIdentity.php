<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The account at an external provider that signs a user in.
 *
 * The provider's own id for the account never changes, while an email address can be
 * handed to somebody else. So sign-in follows the id, not the address.
 *
 * @property int $id
 * @property int $user_id
 * @property string $driver
 * @property string $subject
 * @property-read User $user
 */
#[Fillable(['driver', 'subject'])]
class AuthIdentity extends Model
{
    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
