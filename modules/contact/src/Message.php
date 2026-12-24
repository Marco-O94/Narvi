<?php

namespace Narvi\Contact;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What a visitor sent with the contact form.
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string $message
 * @property bool $is_spam whether it filled in the field that people cannot see
 * @property Carbon|null $read_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Table('contact_messages')]
#[Fillable(['name', 'email', 'message'])]
class Message extends Model
{
    use MassPrunable;

    /** How long suspected spam is kept, so that a real message among it can be found. */
    public const int SPAM_DAYS = 30;

    /**
     * What model:prune deletes.
     *
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return self::query()->where('is_spam', true)->where('created_at', '<=', now()->subDays(self::SPAM_DAYS));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_spam' => 'boolean', 'read_at' => 'datetime'];
    }
}
