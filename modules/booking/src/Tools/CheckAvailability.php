<?php

namespace Narvi\Booking\Tools;

use App\Mcp\Tools\NarviTool;
use App\Site;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Narvi\Booking\Availability\Clock;
use Narvi\Booking\Bookings;
use Narvi\Booking\Offers\Offer;
use Narvi\Booking\Offers\Party;
use Narvi\Booking\Panel\Trial;
use Narvi\Booking\Refused;
use Narvi\Booking\Reservations\Occupancy;
use Narvi\Core\Blocks\Violation;

#[Name('booking_check_availability')]
#[Description('What is free of one offer on a day for a party, and what it costs, by the same rules as the page where visitors book. "starts" are the times of that day, or the one stay for an offer by the night: "refusal" is null when it can be booked, and else "says" tells why not. "price" has the total in cents with VAT, "due", what is paid online at once, and the lines that make it up. "near" are free times around one that is not free, when you asked for a time or for nights. "says" at the top is why nothing begins on that day at all. It holds nothing: a moment later somebody else can have it. "can_book" says whether visitors can book at all. "by_request" true means that a visitor only asks: a person accepts or refuses it, and nothing is paid before that. "party" says who was counted, and in the lines "band" is the kind of children that one is for. No tool books: give the user, or their visitor, the "path". "elsewhere" are the times around the ones that you asked for at which a resource of the offer is busy in the calendar of another site where it is sold too, from and until, where the place is, with the name that the user gave to that calendar: nobody can book them here. Why else a time is taken, and by whom, is not here.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class CheckAvailability extends NarviTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'offer' => $schema->integer()->required()->description('The id from booking_list_offers.'),
            'date' => $schema->string()->required()->format('date')->description('The day, or the day of arrival for nights, such as "2027-06-24", where the place is.'),
            'time' => $schema->string()->description('Only this local time, such as "20:00". Leave it out for all the times of the day.'),
            'people' => $schema->integer()->required()->min(1)->max(1000)->description('How many come. With "bands" in the offer, the adults.'),
            'children' => $schema->array()->max(10)->description('How many children come of each band of the offer: its "id" in "bands" of booking_get_offer. Only for an offer that has them.')->items($schema->object([
                'band' => $schema->integer()->required()->description('The id of the band.'),
                'count' => $schema->integer()->required()->min(1)->max(1000)->description('How many.'),
            ])->withoutAdditionalProperties()),
            'units' => $schema->integer()->min(1)->max(365)->description('How many nights, or slots in a row. Left out, the fewest that the offer allows.'),
            'resource' => $schema->integer()->description('Only this one of the "resources" of booking_get_offer, by its id.'),
        ];
    }

    public function run(Request $request): ResponseFactory
    {
        $id = $request->get('offer');

        if (($violations = $this->check($request, [
            'offer' => ['required', 'integer:strict'],
            'date' => ['bail', 'required', 'string', 'date_format:Y-m-d', 'after:2000-01-01', 'before:3000-01-01'],
            'time' => ['bail', 'nullable', 'string', 'date_format:H:i'],
            'people' => ['required', 'integer:strict', 'between:1,1000'],
            'children' => ['nullable', 'array', 'list', 'max:10'],
            'children.*' => ['array:band,count'],
            'children.*.band' => ['required', 'integer:strict', 'distinct'],
            'children.*.count' => ['required', 'integer:strict', 'between:1,1000'],
            'units' => ['nullable', 'integer:strict', 'between:1,365'],
            'resource' => ['bail', 'nullable', 'integer:strict', Rule::exists('booking_offer_resource', 'resource_id')->where('offer_id', is_int($id) ? $id : 0)],
        ])) !== []) {
            return $this->refuse($violations);
        }

        $offer = Offer::query()->firstWhere('id', $id);

        if ($offer === null) {
            return $this->refuse([GetOffer::unknown('offer', $id)]);
        }

        try {
            $party = Party::of($offer, $request->get('people'), array_column($request->get('children') ?? [], 'count', 'band'));
        } catch (Refused) {
            return $this->refuse([new Violation('arguments', '/children', 'exists', 'The offer has no such band, or takes fewer children. Call booking_get_offer to see its "bands" and "max_people".', $request->get('children'))]);
        }

        $units = $request->get('units') ?? $offer->min_units;
        $resource = $request->get('resource');
        $found = Trial::of($offer, $request->get('date'), $request->get('time'), $party, $units, $resource === null ? null : $offer->resources->firstWhere('id', $resource));

        return Response::structured([
            'offer' => Arr::only(ListOffers::row($offer), ['id', 'code', 'title', 'path', 'status', 'unit', 'unit_minutes']),
            'can_book' => $offer->isPublic() && Bookings::missing() === [],
            ...$request->only(['date', 'people']),
            'party' => $party->text('en', Site::current()->language),
            'by_request' => $offer->by_request,
            'units' => $units,
            'timezone' => $offer->zone(),
            // What a person in the panel may do beyond the rules is not for here.
            'starts' => array_map(fn (array $start): array => Arr::except($start, ['key', 'beyond', 'resource_id']), $found['starts']),
            'says' => $found['says'],
            'near' => $found['near'],
            'elsewhere' => self::elsewhere($offer, $request->get('date'), $offer->isByNight() ? $units : 1, $resource),
        ]);
    }

    /**
     * What other calendars take. Their addresses are secrets, and stay in the panel.
     *
     * @return list<array<string, mixed>>
     */
    private static function elsewhere(Offer $offer, string $date, int $days, ?int $resource): array
    {
        $zone = $offer->zone();
        $places = Occupancy::elsewhere(Clock::opening($date, '00:00', $zone), Clock::opening(Clock::addDays($date, $days + 1), '00:00', $zone), $resource === null ? array_values($offer->resources->modelKeys()) : [$resource]);

        return array_values($places->map(fn (Occupancy $place): array => ['resource' => $place->resource->name, 'calendar' => $place->calendar?->name, 'from' => Clock::moment($place->from_at, $zone), 'until' => Clock::moment($place->until_at, $zone)])->all());
    }
}
