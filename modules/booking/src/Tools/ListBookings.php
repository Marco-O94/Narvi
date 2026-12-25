<?php

namespace Narvi\Booking\Tools;

use App\Mcp\Tools\NarviTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Narvi\Booking\Panel\BookingsController;
use Narvi\Booking\Reservations\Booking;

#[Name('booking_list_bookings')]
#[Description('List the bookings: id, "code", which people know, status, what was booked, the resources, the people, the days and the times where the place is, the total in cents with VAT, "money", what became of it, and the "problem" that a person must look at. A "requested" one waits until "hold_until" for a person to accept or refuse it in the panel, and no tool does that. A "pending" one waits for a payment until "hold_until" and is not certain either. "people" are those who take a place, and "party" says how many adults and children come, when the offer counts them apart. For nights "last_date" is the day of departure. Those to come are in the order of their time, the others from the last. Nothing here says who booked: that is only in the panel. Answers with one page of the list: call again with "next_page" as "page" until it is null.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class ListBookings extends NarviTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'state' => $schema->string()->enum(BookingsController::STATES)->description('"next" for those to come and those that are going on, which is the default, "requests" for those that wait for an answer of a person, "today" for who comes, stays or leaves today, "problem", "back" for a cancelled one of which money waits to be given back, "all" without the tests, or "test".'),
            'offer' => $schema->integer()->description('Only those of this offer, by its id.'),
            'from' => $schema->string()->format('date')->description('Only those that take a place on this day or later, such as "2027-06-24".'),
            'until' => $schema->string()->format('date')->description('Only those that take a place on this day or before.'),
            ...$this->pagingSchema($schema),
        ];
    }

    public function run(Request $request): ResponseFactory
    {
        if (($violations = $this->check($request, [
            'state' => ['nullable', 'in:'.implode(',', BookingsController::STATES)],
            'offer' => ['nullable', 'integer:strict'],
            'from' => ['bail', 'nullable', 'string', 'date_format:Y-m-d'],
            'until' => ['bail', 'nullable', 'string', 'date_format:Y-m-d'],
            ...self::PAGING,
        ])) !== []) {
            return $this->refuse($violations);
        }

        $state = $request->get('state') ?? 'next';
        $bookings = BookingsController::in(Booking::query()->with('payments'), $state)->onDates($request->get('from'), $request->get('until'))
            ->when($request->get('offer'), fn (Builder $query, int $offer) => $query->where('offer_id', $offer));

        return Response::structured([
            ...$this->paginate($request, $bookings->orderBy('starts_at', in_array($state, ['next', 'requests', 'today'], true) ? 'asc' : 'desc')->orderBy('id'), 'bookings', self::row(...)),
            'personal_data' => 'left out',
        ]);
    }

    /**
     * Named one by one, so that nothing personal comes along when the list of the panel shows more.
     *
     * @return array<string, mixed>
     */
    public static function row(Booking $booking): array
    {
        return [
            ...Arr::only(BookingsController::row($booking), ['id', 'code', 'status', 'is_test', 'title', 'resources', 'people', 'party', 'unit', 'units', 'first_date', 'starts', 'last_date', 'ends', 'currency', 'total', 'money', 'problem', 'no_show', 'hold_until']),
            'offer' => $booking->offer_id,
            'timezone' => $booking->timezone,
        ];
    }
}
