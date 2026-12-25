<?php

namespace Narvi\Booking\Reservations;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One line of the history of a booking. It holds amounts, times and codes, and never a name or an address.
 *
 * @property int $id
 * @property int $booking_id
 * @property Carbon $at
 * @property string $what
 * @property int|null $user_id who did it in the panel
 * @property array<string, mixed> $data
 * @property-read Booking $booking
 */
#[Table('booking_history')]
#[Fillable(['at', 'what', 'user_id', 'data'])]
class Entry extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['at' => 'datetime', 'data' => 'array'];
    }

    /**
     * @return BelongsTo<Booking, $this>
     */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
