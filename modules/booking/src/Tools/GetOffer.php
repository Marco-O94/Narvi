<?php

namespace Narvi\Booking\Tools;

use App\Mcp\Tools\NarviTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Narvi\Booking\Bookings;
use Narvi\Booking\Offers\BookingResource;
use Narvi\Booking\Offers\Offer;
use Narvi\Booking\Offers\Price;
use Narvi\Booking\Offers\ScheduleRow;
use Narvi\Core\Blocks\Violation;

#[Name('booking_get_offer')]
#[Description('Read one offer with everything it holds, by its id or its code. "texts" are by language. Times are local to "timezone". "resources" are what a booking occupies, each with its "capacity". "schedule" are the hours of the offer, and none means those of its resources. "weekdays" go from 1, Monday, to 7, Sunday, and null means every day. In "prices" the first row that matches counts, and "resource_id" null is for all resources. "cancellation" says which "percent" of what was paid online comes back until so many "hours" before the start. Amounts are whole cents with VAT, and "vat_rate" is in hundredths of a percent: 1000 is 10%. "by_request" true means that a person answers each visitor first, within "answer_hours". "bands" are the children that are counted apart from the adults, each with its "id", its "names" by language, whether it "counts" as one of the people and takes a place, and its "price": "fixed" is "amount" for each child, as often as the row of the price list counts, "percent" is a part of the price of an adult, and "free". "missing" says by field what stops a draft from being published. Only the texts and the pictures can be changed by a tool, with booking_save_offer: a person sets the rest in the admin panel, under Offers.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class GetOffer extends NarviTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('The id from booking_list_offers. Send this or "code".'),
            'code' => $schema->string()->max(100)->description('Its code.'),
        ];
    }

    public function run(Request $request): ResponseFactory
    {
        if (($violations = $this->check($request, [
            'id' => ['nullable', 'integer:strict', 'required_without:code', 'prohibits:code'],
            'code' => ['nullable', 'string', 'max:100', self::NO_NUL],
        ])) !== []) {
            return $this->refuse($violations);
        }

        [$id, $code] = [$request->get('id'), $request->get('code')];
        $offer = Offer::query()->when($id !== null, fn (Builder $query) => $query->where('id', $id), fn (Builder $query) => $query->where('code', $code))->first();

        return $offer === null ? $this->refuse([self::unknown($id === null ? 'code' : 'id', $id ?? $code)]) : Response::structured(['offer' => self::shown($offer)]);
    }

    public static function unknown(string $argument, mixed $value): Violation
    {
        return new Violation('arguments', "/$argument", 'exists', 'No offer has this '.($argument === 'code' ? 'code' : 'id').'. Call booking_list_offers to see them.', $value);
    }

    /**
     * @return array<string, mixed>
     */
    public static function shown(Offer $offer): array
    {
        $time = fn (?string $time): ?string => $time === null ? null : substr($time, 0, 5);

        return [
            ...ListOffers::row($offer),
            'texts' => (object) ($offer->texts ?? []),
            ...$offer->only(['pictures', 'min_units', 'max_units', 'buffer_before', 'buffer_after', 'takes', 'chooses_resource', 'lead_minutes', 'horizon_days', 'deposit_percent', 'deposit_amount', 'cancellation', 'vat_rate', 'withdrawal', 'by_request', 'answer_hours', 'bands']),
            'check_in' => $time($offer->check_in),
            'check_out' => $time($offer->check_out),
            'timezone' => $offer->zone(),
            'resources' => $offer->resources->map(fn (BookingResource $resource): array => $resource->only(['id', 'name', 'capacity', 'min_people', 'max_people', 'is_active']))->all(),
            'schedule' => $offer->hours->map(fn (ScheduleRow $row): array => $row->shown())->all(),
            'prices' => $offer->prices->map(fn (Price $price): array => $price->shown())->all(),
            'currency' => Bookings::settings()['currency'],
            'missing' => (object) $offer->missing(),
        ];
    }
}
