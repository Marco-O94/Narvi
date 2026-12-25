<?php

namespace Narvi\Booking\Tools;

use App\Mcp\Tools\NarviTool;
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
use Narvi\Booking\Bookings;
use Narvi\Booking\Offers\Offer;
use Narvi\Booking\Panel\Trial;

#[Name('booking_check_availability')]
#[Description('What is free of one offer on a day for a party, and what it costs, by the same rules as the page where visitors book. "starts" are the times of that day, or the one stay for an offer by the night: "refusal" is null when it can be booked, and else "says" tells why not. "price" has the total in cents with VAT, "due", what is paid online at once, and the lines that make it up. "near" are free times around one that is not free, when you asked for a time or for nights. "says" at the top is why nothing begins on that day at all. It holds nothing: a moment later somebody else can have it. "can_book" says whether visitors can book at all. No tool books: give the user, or their visitor, the "path". Why a time is taken, and by whom, is not here.')]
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
            'people' => $schema->integer()->required()->min(1)->max(1000)->description('How many come.'),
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
            'units' => ['nullable', 'integer:strict', 'between:1,365'],
            'resource' => ['bail', 'nullable', 'integer:strict', Rule::exists('booking_offer_resource', 'resource_id')->where('offer_id', is_int($id) ? $id : 0)],
        ])) !== []) {
            return $this->refuse($violations);
        }

        $offer = Offer::query()->firstWhere('id', $id);

        if ($offer === null) {
            return $this->refuse([GetOffer::unknown('offer', $id)]);
        }

        $units = $request->get('units') ?? $offer->min_units;
        $resource = $request->get('resource');
        $found = Trial::of($offer, $request->get('date'), $request->get('time'), $request->get('people'), $units, $resource === null ? null : $offer->resources->firstWhere('id', $resource));

        return Response::structured([
            'offer' => Arr::only(ListOffers::row($offer), ['id', 'code', 'title', 'path', 'status', 'unit', 'unit_minutes']),
            'can_book' => $offer->isPublic() && Bookings::missing() === [],
            ...$request->only(['date', 'people']),
            'units' => $units,
            'timezone' => $offer->zone(),
            // What a person in the panel may do beyond the rules is not for here.
            'starts' => array_map(fn (array $start): array => Arr::except($start, ['key', 'beyond', 'resource_id']), $found['starts']),
            'says' => $found['says'],
            'near' => $found['near'],
        ]);
    }
}
