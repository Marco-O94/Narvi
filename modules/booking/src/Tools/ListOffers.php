<?php

namespace Narvi\Booking\Tools;

use App\Listing;
use App\Mcp\Tools\NarviTool;
use App\Site;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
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

#[Name('booking_list_offers')]
#[Description('List what can be booked on the site, such as rooms, tables, tours or appointments, drafts included, in the order of the panel: id, code, title, path, status, "unit" ("night", or "slot" of "unit_minutes"), the people of one booking, "payment" ("full", "deposit" or "arrival"), "by_request", whether a person answers each visitor first, "from", the lowest amount of its price list, the resources that serve it, and revision. Amounts are whole numbers of the smallest unit of "currency", such as cents, with VAT: 12000 is 120.00 EUR. What an offer costs on a day comes from booking_check_availability, and never from "from". The texts, the hours and the rules are in booking_get_offer. Answers with one page of the list: call again with "next_page" as "page" until it is null.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class ListOffers extends NarviTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'status' => $schema->string()->enum(['draft', 'published'])->description('Only these.'),
            ...$this->searchSchema($schema, 'code or the texts'),
            ...$this->pagingSchema($schema),
        ];
    }

    public function run(Request $request): ResponseFactory
    {
        if (($violations = $this->check($request, ['status' => ['nullable', 'in:draft,published'], ...self::SEARCH, ...self::PAGING])) !== []) {
            return $this->refuse($violations);
        }

        $status = $request->get('status');

        return Response::structured([
            ...$this->paginate(
                $request,
                Listing::search(Offer::query(), $request->get('search') ?? '', ['code', DB::raw('texts::text')])
                    ->when($status !== null, fn (Builder $query) => $status === 'draft' ? $query->whereNull('published_at') : $query->whereNotNull('published_at'))
                    ->with(['resources', 'prices'])->orderBy('position')->orderBy('id'),
                'offers',
                self::row(...),
            ),
            'currency' => Bookings::settings()['currency'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function row(Offer $offer): array
    {
        $language = Site::current()->language;

        return [
            'id' => $offer->id,
            'code' => $offer->code,
            'title' => $offer->text('title', $language),
            'path' => $offer->path($language),
            'status' => $offer->isPublic() ? 'published' : 'draft',
            ...$offer->only(['unit', 'unit_minutes', 'min_people', 'max_people', 'payment', 'by_request']),
            'from' => $offer->prices->min('amount'),
            'resources' => $offer->resources->map(fn (BookingResource $resource): string => $resource->name)->all(),
            'revision' => $offer->revision,
        ];
    }
}
