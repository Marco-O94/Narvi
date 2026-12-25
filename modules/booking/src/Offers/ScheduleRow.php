<?php

namespace Narvi\Booking\Offers;

use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * One rule about when something can be booked, of an offer, of a BookingResource, or of the whole site when it is of neither. Availability\Hours reads them.
 *
 * @property int $id
 * @property int|null $offer_id
 * @property int|null $resource_id
 * @property string $kind "hours" (open from, to), "start" (a session of the offer begins at "opens") or "closed"
 * @property bool $is_exception on a date that one matches, the regular rows of the same owner do not count
 * @property string|null $opens local time. Without it a "closed" row closes the whole date
 * @property string|null $closes one that is not after "opens" is on the next day
 * @property int|null $every_minutes with "hours": a start each so many minutes, or each slot without it
 * @property string|null $note
 */
#[Table('booking_schedule')]
#[Unguarded]
class ScheduleRow extends Model
{
    use OnDates;

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_exception' => 'boolean', 'weekdays' => 'array'];
    }

    /**
     * For the hours of an offer or of a BookingResource, as a form sends them in "schedule".
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        return [
            'schedule' => ['array', 'list', 'max:100'],
            'schedule.*' => ['array:kind,is_exception,from_date,until_date,weekdays,opens,closes,every_minutes,note'],
            'schedule.*.kind' => ['required', 'in:hours,start'],
            'schedule.*.is_exception' => ['boolean:strict'],
            ...self::dateRules('schedule'),
            'schedule.*.opens' => ['nullable', 'date_format:H:i'],
            'schedule.*.closes' => ['nullable', 'date_format:H:i'],
            'schedule.*.every_minutes' => ['nullable', 'integer:strict', 'between:5,1440'],
            'schedule.*.note' => ['bail', 'nullable', 'string', 'regex:/^\P{Cc}*$/Du', 'max:200'],
        ];
    }

    /**
     * For the columns of OnDates in each row of a list.
     *
     * @return array<string, list<mixed>>
     */
    public static function dateRules(string $list): array
    {
        return [
            "$list.*.from_date" => ['nullable', 'date_format:Y-m-d'],
            "$list.*.until_date" => ['bail', 'nullable', 'date_format:Y-m-d', "after_or_equal:$list.*.from_date"],
            "$list.*.weekdays" => ['nullable', 'array', 'list', 'max:7'],
            "$list.*.weekdays.*" => ['integer:strict', 'between:1,7', 'distinct'],
        ];
    }

    /**
     * Write the hours of an owner in the stead of those that it had. Its closing days stay. Call it with the row of the owner locked.
     *
     * @param  list<array<string, mixed>>  $rows  once checked by rules()
     *
     * @throws ValidationException when one has no time, or a session is not of an offer
     */
    public static function replace(Offer|BookingResource $owner, array $rows): void
    {
        $isByNight = $owner instanceof Offer && $owner->isByNight();
        $errors = [];

        foreach ($rows as $index => $row) {
            $isStart = $row['kind'] === 'start';

            if ($isStart && ($isByNight || ! $owner instanceof Offer)) {
                $errors["schedule.$index.kind"] = __('Only an offer by the hour has fixed starts.');
            } elseif (! $isByNight && ($row['opens'] ?? null) === null) {
                $errors["schedule.$index.opens"] = __('Write the time.');
            } elseif (! $isByNight && ! $isStart && ($row['closes'] ?? null) === null) {
                $errors["schedule.$index.closes"] = __('Write the time.');
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $key = $owner instanceof Offer ? 'offer_id' : 'resource_id';
        self::query()->where($key, $owner->id)->where('kind', '!=', 'closed')->delete();

        foreach ($rows as $row) {
            self::query()->create([
                ...$row, $key => $owner->id, 'weekdays' => ($row['weekdays'] ?? null) ?: null,
                // A night is open or not, and a session ends by itself.
                ...$isByNight ? ['opens' => null] : [], ...$isByNight || $row['kind'] === 'start' ? ['closes' => null, 'every_minutes' => null] : [],
            ]);
        }
    }

    /**
     * As a form shows it.
     *
     * @return array<string, mixed>
     */
    public function shown(): array
    {
        return [...$this->only(['kind', 'is_exception', 'from_date', 'until_date', 'weekdays', 'every_minutes', 'note']), 'opens' => $this->opens === null ? null : substr($this->opens, 0, 5), 'closes' => $this->closes === null ? null : substr($this->closes, 0, 5)];
    }
}
