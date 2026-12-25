<?php

namespace Narvi\Booking\Offers;

use App\Models\Media;
use App\RevisionConflict;
use App\Rules\LibraryImage;
use App\Site;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Narvi\Booking\Availability\Quote;
use Narvi\Booking\Bookings;
use Narvi\Booking\Reservations\Booking;
use Narvi\Booking\Reservations\BookingStatus;

/**
 * What a visitor books, such as a double room, a dinner, a tour or a consultation. Whoever changes one, or its resources, prices or hours, locks its row first: a booking
 * that is being made reads them all with the row locked for share.
 *
 * @phpstan-import-type Band from Party
 *
 * @property int $id
 * @property string $code it never changes
 * @property string $slug
 * @property list<string> $former_slugs
 * @property list<array{src: string, alt: string}> $pictures
 * @property string $unit "night" or "slot"
 * @property int|null $unit_minutes the length of a slot
 * @property int $min_units nights, or slots in a row
 * @property int $max_units
 * @property string|null $check_in local time, only for nights
 * @property string|null $check_out
 * @property int $buffer_before minutes in which the resource is busy and nobody is there
 * @property int $buffer_after
 * @property int $min_people of one booking
 * @property int $max_people
 * @property string $takes what one booking takes of a resource: "one", "people" for a unit each, or "all"
 * @property bool $chooses_resource whether the visitor picks the resource
 * @property int $lead_minutes how late one can book
 * @property int $horizon_days how early
 * @property string $payment "full", "deposit" or "arrival"
 * @property int|null $deposit_percent one of the two with "deposit"
 * @property int|null $deposit_amount
 * @property list<array{hours: int, percent: int}> $cancellation until so many hours before the start this part of what was paid online comes back
 * @property int|null $vat_rate in hundredths of a percent
 * @property bool $by_request a person answers each visitor who asks, before anything is paid or certain
 * @property int $answer_hours how long the place waits for that answer
 * @property list<Band> $bands the children that are counted apart from the adults
 * @property bool $withdrawal whether the law lets who booked withdraw from the contract
 * @property Carbon|null $published_at
 * @property int $revision
 * @property int $position
 * @property Carbon|null $updated_at
 * @property-read Collection<int, BookingResource> $resources
 * @property-read Collection<int, Price> $prices
 */
#[Table('booking_offers')]
#[Unguarded]
class Offer extends Model
{
    use SoftDeletes, Texts;

    public const array PER = ['booking', 'unit', 'person', 'person_unit'];

    /** The most resources that can serve one offer: every list of free times reads them all. */
    public const int RESOURCES = 50;

    /** The most kinds of children that are counted apart. */
    private const int BANDS = 10;

    /** What write() stores as it is. */
    private const array FIELDS = ['pictures', 'unit', 'unit_minutes', 'min_units', 'max_units', 'check_in', 'check_out', 'buffer_before', 'buffer_after', 'min_people', 'max_people', 'takes', 'chooses_resource', 'lead_minutes', 'horizon_days'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'former_slugs' => '[]', 'texts' => '{}', 'pictures' => '[]', 'unit' => 'slot', 'unit_minutes' => 60, 'min_units' => 1, 'max_units' => 1, 'check_in' => null, 'check_out' => null, 'buffer_before' => 0,
        'buffer_after' => 0, 'min_people' => 1, 'max_people' => 1, 'takes' => 'one', 'chooses_resource' => false, 'lead_minutes' => 0, 'horizon_days' => 365, 'payment' => 'arrival', 'deposit_percent' => null,
        'deposit_amount' => null, 'cancellation' => '[]', 'vat_rate' => null, 'withdrawal' => true, 'published_at' => null, 'revision' => 1, 'position' => 0, 'by_request' => false, 'answer_hours' => 48, 'bands' => '[]',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['former_slugs' => 'array', 'texts' => 'array', 'pictures' => 'array', 'chooses_resource' => 'boolean', 'cancellation' => 'array', 'withdrawal' => 'boolean', 'by_request' => 'boolean', 'bands' => 'array', 'published_at' => 'datetime'];
    }

    /**
     * Any of them can serve it.
     *
     * @return BelongsToMany<BookingResource, $this>
     */
    public function resources(): BelongsToMany
    {
        return $this->belongsToMany(BookingResource::class, 'booking_offer_resource', 'offer_id', 'resource_id')->withPivot('position')->orderByPivot('position')->orderBy('booking_resources.id');
    }

    /**
     * The first one that matches counts.
     *
     * @return HasMany<Price, $this>
     */
    public function prices(): HasMany
    {
        return $this->hasMany(Price::class)->orderBy('position')->orderBy('id');
    }

    /**
     * Its own rows, without the closing days.
     *
     * @return HasMany<ScheduleRow, $this>
     */
    public function hours(): HasMany
    {
        return $this->hasMany(ScheduleRow::class)->where('kind', '!=', 'closed')->orderBy('id');
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function public(Builder $query): void
    {
        $query->where('published_at', '<=', now());
    }

    public function isPublic(): bool
    {
        return ! $this->trashed() && $this->published_at !== null && $this->published_at <= now();
    }

    /**
     * The one that visitors find under a name in the address, also under a former one.
     */
    public static function at(string $slug): ?self
    {
        // PostgreSQL refuses some of what an address can hold.
        return preg_match('/^[a-z0-9-]+$/D', $slug) !== 1 ? null : self::query()->public()->where(fn (Builder $query) => $query->where('slug', $slug)->orWhereJsonContains('former_slugs', $slug))->first();
    }

    /**
     * The address of its public page.
     *
     * @param  array<string, scalar|array<int, int>|null>  $question  what the visitor chose there
     */
    public function path(string $language, array $question = []): string
    {
        $query = http_build_query($question);

        return Bookings::start($language)."/book/$this->slug".($query === '' ? '' : "?$query");
    }

    public function isByNight(): bool
    {
        return $this->unit === 'night';
    }

    /**
     * For whom free times are shown before a visitor says how many come.
     */
    public function usualPeople(): int
    {
        return min($this->max_people, max($this->min_people, 2));
    }

    /**
     * That of its resources, which all have the same.
     */
    public function zone(): string
    {
        return $this->resources->first()?->zone() ?? Bookings::settings()['timezone'];
    }

    /**
     * How many units of a resource one booking takes.
     */
    public function takesOf(BookingResource $resource, int $people): int
    {
        return match ($this->takes) {
            'people' => $people,
            'all' => $resource->capacity,
            default => 1,
        };
    }

    /**
     * What a person can write of an offer, but for what it costs, which is for termRules().
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(bool $isNew): array
    {
        // PostgreSQL refuses NUL characters and text that is not UTF-8, which does not match a pattern with /u.
        $text = ['bail', 'nullable', 'string', 'regex:/^[^\x00]*$/Du'];
        $main = Site::current()->language;
        $number = fn (int $least, int $most): array => [$isNew ? 'required' : 'filled', 'integer:strict', "between:$least,$most"];
        $boolean = ['boolean:strict'];

        return [
            'slug' => ['bail', 'nullable', 'string', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/D', 'max:100'],
            'texts' => [$isNew ? 'required' : 'filled', 'array:'.implode(',', self::languages())],
            'texts.*' => ['nullable', 'array:title,summary,description'],
            "texts.$main.title" => ['bail', 'required_with:texts', 'string', 'regex:/^\P{Cc}*$/Du', 'max:150'],
            'texts.*.title' => ['bail', 'nullable', 'string', 'regex:/^\P{Cc}*$/Du', 'max:150'],
            'texts.*.summary' => [...$text, 'max:300'],
            'texts.*.description' => [...$text, 'max:5000'],
            'pictures' => ['array', 'list', 'max:20'],
            'pictures.*' => ['array:src,alt'],
            'pictures.*.src' => ['bail', 'required', 'distinct', new LibraryImage],
            'pictures.*.alt' => [...$text, 'max:1000'],
            'unit' => [$isNew ? 'required' : 'filled', 'in:night,slot'],
            'unit_minutes' => ['nullable', 'integer:strict', 'between:5,1440'],
            'min_units' => $number(1, 365),
            'max_units' => $number(1, 365),
            'check_in' => ['nullable', 'date_format:H:i'],
            'check_out' => ['nullable', 'date_format:H:i'],
            'buffer_before' => $number(0, 1440),
            'buffer_after' => $number(0, 1440),
            'min_people' => $number(1, 1000),
            'max_people' => $number(1, 1000),
            'takes' => [$isNew ? 'required' : 'filled', 'in:one,people,all'],
            'chooses_resource' => $boolean,
            'lead_minutes' => $number(0, 525_600),
            'horizon_days' => $number(1, 1095),
            'resources' => ['array', 'list', 'max:'.self::RESOURCES],
            'resources.*' => ['bail', 'integer:strict', 'distinct', Rule::exists('booking_resources', 'id')],
            ...ScheduleRow::rules(),
            'status' => ['filled', 'in:draft,published'],
        ];
    }

    /**
     * What an offer costs and by which conditions, which only an administrator changes.
     *
     * @return array<string, list<mixed>>
     */
    public static function termRules(): array
    {
        $main = Site::current()->language;
        $name = ['string', 'regex:/^\P{Cc}*$/Du', 'max:60'];

        return [
            'payment' => ['required', 'in:full,deposit,arrival'],
            'deposit_percent' => ['nullable', 'integer:strict', 'between:1,100'],
            'deposit_amount' => ['nullable', 'integer:strict', 'between:'.Quote::LEAST.','.Quote::MOST],
            'vat_rate' => ['nullable', 'integer:strict', 'between:0,10000'],
            'withdrawal' => ['required', 'boolean:strict'],
            // These three stay when they are left out.
            'by_request' => ['boolean:strict'],
            'answer_hours' => ['integer:strict', 'between:1,720'],
            'bands' => ['array', 'list', 'max:'.self::BANDS],
            'bands.*' => ['array:id,names,counts,price,amount,percent'],
            'bands.*.id' => ['nullable', 'integer:strict', 'distinct'],
            'bands.*.names' => ['required', 'array:'.implode(',', self::languages())],
            "bands.*.names.$main" => ['bail', 'required', ...$name, 'distinct:ignore_case'],
            'bands.*.names.*' => ['bail', 'nullable', ...$name],
            'bands.*.counts' => ['required', 'boolean:strict'],
            'bands.*.price' => ['required', 'in:fixed,percent,free'],
            'bands.*.amount' => ['nullable', 'required_if:bands.*.price,fixed', 'integer:strict', 'between:1,'.Quote::MOST],
            'bands.*.percent' => ['nullable', 'required_if:bands.*.price,percent', 'integer:strict', 'between:1,100'],
            'cancellation' => ['present', 'array', 'list', 'max:5'],
            'cancellation.*' => ['array:hours,percent'],
            'cancellation.*.hours' => ['bail', 'required', 'integer:strict', 'between:0,8760', 'distinct'],
            'cancellation.*.percent' => ['required', 'integer:strict', 'between:1,100'],
            'prices' => ['present', 'array', 'list', 'max:100'],
            'prices.*' => ['array:resource_id,from_date,until_date,weekdays,from_time,until_time,min_people,max_people,min_units,amount,per'],
            'prices.*.resource_id' => ['nullable', 'integer:strict'],
            ...ScheduleRow::dateRules('prices'),
            'prices.*.from_time' => ['nullable', 'date_format:H:i'],
            'prices.*.until_time' => ['nullable', 'date_format:H:i'],
            'prices.*.min_people' => ['nullable', 'integer:strict', 'between:1,1000'],
            'prices.*.max_people' => ['nullable', 'integer:strict', 'between:1,1000'],
            'prices.*.min_units' => ['nullable', 'integer:strict', 'between:1,365'],
            'prices.*.amount' => ['required', 'integer:strict', 'between:0,'.Quote::MOST],
            'prices.*.per' => ['required', Rule::in(self::PER)],
        ];
    }

    /**
     * Store it with its resources and its hours. What is left out stays, and "texts" are by language: null takes one away. "resources" and "schedule" are whole lists. The
     * closing days are no part of it.
     *
     * @param  array<string, mixed>  $values  by the names of rules(), once checked
     * @param  int|null  $revision  the one the change is based on, null for a new offer
     *
     * @throws ValidationException
     */
    public function write(array $values, ?int $revision): self
    {
        try {
            return DB::transaction(function () use ($values, $revision): self {
                $isNew = ! $this->exists;

                if (! $isNew) {
                    $this->lockAt((int) $revision);
                }

                [$was, $slug] = [$this->only(['unit', 'takes']), $this->slug];
                $this->fill(Arr::only($values, self::FIELDS));

                if (isset($values['texts'])) {
                    $texts = array_map(fn (?array $texts): array => array_filter($texts ?? [], filled(...)), [...$this->texts ?? [], ...$values['texts']]);
                    $this->texts = array_filter($texts);
                }

                $this->slug = $values['slug'] ?? $this->slug ?? rtrim(substr(Str::slug((string) $this->text('title', Site::current()->language)), 0, 100), '-');
                $this->code ??= $this->slug;
                // What does not apply says nothing.
                $this->fill($this->isByNight() ? ['unit_minutes' => null] : ['check_in' => null, 'check_out' => null]);

                if (isset($values['status'])) {
                    $this->fill(['published_at' => $values['status'] === 'draft' ? null : $this->published_at ?? now()]);
                }

                if ($isNew) {
                    $this->position = (int) self::withTrashed()->max('position') + 1;
                } elseif ($slug !== $this->slug) {
                    $this->former_slugs = array_values(array_diff(array_unique([...$this->former_slugs, $slug]), [$this->slug]));
                }

                self::refuse([...$this->contradictions(), 'slug' => $this->slugError(), ...$isNew || $was === $this->only(['unit', 'takes']) || Booking::query()->where('offer_id', $this->id)->doesntExist() ? [] : [
                    'unit' => __('Somebody booked it, so how it is booked and what it takes stay. Make another offer.'),
                ]]);
                $this->fill(['revision' => $isNew ? 1 : $this->revision + 1])->save();

                if (isset($values['resources'])) {
                    // Nobody changes their time zone meanwhile.
                    BookingResource::query()->whereKey($values['resources'])->orderBy('id')->sharedLock()->get();
                    $this->resources()->sync(array_map(fn (int $position): array => ['position' => $position], array_flip($values['resources'])));
                    self::refuseTwoZones('resources');
                }

                if (isset($values['schedule'])) {
                    ScheduleRow::replace($this, $values['schedule']);
                }

                $this->unsetRelations();
                self::refuse($this->isPublic() ? $this->missing() : []);

                return $this;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['revision' => __('Somebody else took this name in the address just now. Nothing was saved: try again.')]);
        }
    }

    /**
     * Store what it costs and by which conditions.
     *
     * @param  array<string, mixed>  $values  those of termRules(), once checked
     *
     * @throws ValidationException
     */
    public function writeTerms(array $values, int $revision): self
    {
        return DB::transaction(function () use ($values, $revision): self {
            $this->lockAt($revision);
            $steps = $values['cancellation'];
            usort($steps, fn (array $one, array $other): int => $other['hours'] <=> $one['hours']);
            $errors = ['deposit_percent' => $values['payment'] === 'deposit' && (($values['deposit_percent'] ?? null) === null) === (($values['deposit_amount'] ?? null) === null) ? __('Write a percentage or an amount.') : null];
            $known = $this->resources->modelKeys();

            foreach ($steps as $index => $step) {
                if ($index > 0 && $step['percent'] >= $steps[$index - 1]['percent']) {
                    $errors['cancellation'] = __('Whoever cancels later must get back less than whoever cancels earlier.');
                }
            }

            foreach ($values['prices'] as $index => $price) {
                $errors["prices.$index.resource_id"] = isset($price['resource_id']) && ! in_array($price['resource_id'], $known, true) ? __('Choose a resource that serves this offer.') : null;
                $errors["prices.$index.max_people"] = isset($price['min_people'], $price['max_people']) && $price['max_people'] < $price['min_people'] ? __('It is less than the first number.') : null;
            }

            self::refuse($errors);
            $isDeposit = $values['payment'] === 'deposit';
            $this->fill([
                ...Arr::only($values, ['payment', 'vat_rate', 'withdrawal', 'by_request', 'answer_hours']), 'bands' => isset($values['bands']) ? $this->numbered($values['bands']) : $this->bands, 'cancellation' => $steps, 'deposit_percent' => $isDeposit ? $values['deposit_percent'] ?? null : null,
                'deposit_amount' => $isDeposit ? $values['deposit_amount'] ?? null : null, 'revision' => $this->revision + 1,
            ])->save();
            $this->prices()->delete();
            // Each row locks its resource, so all of them first and in the order of their id: see Reservations.
            BookingResource::query()->whereKey(array_filter(array_column($values['prices'], 'resource_id')))->orderBy('id')->sharedLock()->get();

            foreach ($values['prices'] as $position => $price) {
                $this->prices()->create([...$price, ...$this->isByNight() ? ['from_time' => null, 'until_time' => null] : [], 'weekdays' => ($price['weekdays'] ?? null) ?: null, 'position' => $position]);
            }

            $this->unsetRelations();
            self::refuse($this->isPublic() ? $this->missing() : []);

            return $this;
        });
    }

    /**
     * Take it away from the site. What was booked stays as it is, and its name in the address and its code are never used again.
     */
    public function removeAt(int $revision): void
    {
        DB::transaction(function () use ($revision): void {
            $this->lockAt($revision);
            $this->update(['published_at' => null, 'revision' => $revision + 1]);
            $this->delete();
        });
    }

    /**
     * Why nobody could book it as it is, by field.
     *
     * @return array<string, string>
     */
    public function missing(): array
    {
        $errors = array_filter([
            'resources' => $this->resources->isEmpty() ? __('A public offer needs something that it occupies, such as a room, a table or a person.') : null,
            'prices' => $this->prices->isEmpty() ? __('A public offer needs a price. An administrator sets it under Prices and conditions, and one that is free has a price of 0.') : null,
        ]);

        foreach ($this->pictures as $index => $picture) {
            if (Media::findBySrc($picture['src']) === null) {
                $errors["pictures.$index.src"] = __('This picture is no longer in the library.');
            }
        }

        return $errors;
    }

    /**
     * One list of times cannot show two clocks, and whoever booked comes by the one of then. Call it in the transaction that changes the resources of an offer, or the time zone
     * of one or of the settings.
     *
     * @throws ValidationException
     */
    public static function refuseTwoZones(string $field): void
    {
        $zone = Bookings::settings()['timezone'];

        foreach (self::query()->with('resources')->get() as $offer) {
            if ($offer->resources->unique(fn (BookingResource $resource): string => $resource->timezone ?? $zone)->count() > 1) {
                throw ValidationException::withMessages([$field => __('All that serves “:offer” must be in one time zone. Make an offer for each place.', ['offer' => $offer->text('title', Site::current()->language)])]);
            }
        }

        $hasMoved = Booking::query()->whereIn('status', BookingStatus::OPEN)->where('ends_at', '>', now())
            ->whereHas('occupancies', fn (Builder $places) => $places->whereRaw('timezone != (select coalesce(resource.timezone, ?) from booking_resources resource where resource.id = resource_id)', [$zone]))->exists();

        if ($hasMoved) {
            throw ValidationException::withMessages([$field => __('Somebody booked a time there that is still to come, so the time zone stays.')]);
        }
    }

    /**
     * @return list<string> that of the site first
     */
    public static function languages(): array
    {
        return [Site::current()->language, ...array_map(strval(...), array_keys((array) Site::current()->languages))];
    }

    /**
     * The bands as they are stored. Each keeps its number, by which an address and a form say how many come of it.
     *
     * @param  list<array<string, mixed>>  $bands
     * @return list<Band>
     */
    private function numbered(array $bands): array
    {
        $known = array_column($this->bands, 'id');
        $last = max([0, ...$known]);
        $stored = [];

        foreach ($bands as $band) {
            $stored[] = [
                'id' => in_array($band['id'] ?? null, $known, true) ? $band['id'] : ++$last,
                'names' => array_filter($band['names'], filled(...)),
                'counts' => $band['counts'],
                'price' => $band['price'],
                'amount' => $band['price'] === 'fixed' ? $band['amount'] : null,
                'percent' => $band['price'] === 'percent' ? $band['percent'] : null,
            ];
        }

        return $stored;
    }

    private function lockAt(int $revision): void
    {
        RevisionConflict::check('offer', $revision, self::query()->lockForUpdate()->find($this->id, ['id', 'revision'])?->revision, 'booking_get_offer');
        $this->refresh();
    }

    /**
     * What does not fit together, also in a draft.
     *
     * @return array<string, array<mixed>|string|null>
     */
    private function contradictions(): array
    {
        $isByNight = $this->isByNight();

        return [
            'unit_minutes' => ! $isByNight && $this->unit_minutes === null ? __('Write how many minutes it takes.') : null,
            'max_units' => $this->max_units < $this->min_units ? __('It is less than the first number.') : null,
            'max_people' => $this->max_people < $this->min_people ? __('It is less than the first number.') : null,
            'check_in' => $isByNight && $this->check_in === null ? __('Write from when guests can arrive.') : null,
            'check_out' => match (true) {
                ! $isByNight => null,
                $this->check_out === null => __('Write until when guests leave.'),
                // Else the same day could not be let again.
                $this->check_in !== null && substr($this->check_out, 0, 5) > substr($this->check_in, 0, 5) => __('Guests must leave before the next ones arrive.'),
                default => null,
            },
        ];
    }

    /**
     * @return array<mixed>|string|null
     */
    private function slugError(): array|string|null
    {
        $isTaken = fn (): bool => self::withTrashed()->whereKeyNot($this->id ?? 0)
            ->where(fn (Builder $query) => $query->where('slug', $this->slug)->orWhereJsonContains('former_slugs', $this->slug)->orWhere('code', $this->exists ? null : $this->slug))->exists();

        return match (true) {
            $this->slug === '' => __('Write the name for the address, such as "double-room".'),
            $isTaken() => __('Another offer, maybe a deleted one, has or had ":slug" in its address. Choose another one.', ['slug' => $this->slug]),
            default => null,
        };
    }

    /**
     * @param  array<string, array<mixed>|string|null>  $errors
     *
     * @throws ValidationException
     */
    private static function refuse(array $errors): void
    {
        if (($errors = array_filter($errors)) !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}
