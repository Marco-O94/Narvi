<?php

namespace Narvi\Booking\Tools;

use App\Mcp\Tools\NarviTool;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Narvi\Booking\Bookings;
use Narvi\Booking\Calendars\Calendar;
use Narvi\Booking\Offers\Offer;
use Narvi\Payments\Providers;
use Narvi\Payments\Seller;

#[Name('booking_get_setup')]
#[Description('Read whether visitors can book, and what still stops them. "missing" can hold "seller" (who sells is not written down), "pages" (conditions, privacy, withdrawal), "timezone" (nobody chose where the place is), "offer" (none is published), "payment" (an offer asks for money online, and no service with real keys is connected), "mail" (no mail server) and "scheduler" (cron does not run). Then the time zone, the currency, the country of the seller, whether Klarna is offered for bookings, how many offers are public or drafts, each connected payment service as "live" or "test", and "calendars": how many calendars of other sites, such as Booking.com, are connected to the resources, and how many of them need a look, because they were not read for hours or only in part. No tool changes any of it: an administrator does it in the panel, and adds those calendars there under Resources. They are read every 15 minutes, but the other sites read ours only every few hours, so a room that is also sold there can still be booked twice.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class GetSetup extends NarviTool
{
    public function run(Request $request): ResponseFactory
    {
        if (($violations = $this->check($request, [])) !== []) {
            return $this->refuse($violations);
        }

        [$live, $names] = [app(Providers::class)->live(), array_keys(app(Providers::class)->connected())];
        $missing = Bookings::missing();
        ['timezone' => $timezone, 'currency' => $currency, 'klarna' => $klarna] = Bookings::settings();

        return Response::structured([
            'can_book' => $missing === [],
            'missing' => $missing,
            'timezone' => $timezone,
            'currency' => $currency,
            'country' => Seller::current()['country'],
            'klarna' => $klarna,
            'offers' => ['published' => Offer::query()->public()->count(), 'draft' => Offer::query()->whereNull('published_at')->count()],
            'calendars' => ['connected' => Calendar::query()->count(), 'need_a_look' => Calendar::query()->needsLook()->count()],
            'payments' => (object) array_map(fn (string $name): string => isset($live[$name]) ? 'live' : 'test', array_combine($names, $names)),
        ]);
    }
}
