<?php

namespace Narvi\Booking\Site;

use App\Http\Controllers\Site\PageController;
use Closure;
use Illuminate\Http\Request;
use Narvi\Booking\Bookings;
use Narvi\Booking\Offers\Offer;
use Narvi\Booking\Reservations\Booking;
use Symfony\Component\HttpFoundation\Response;

/**
 * Leaves the addresses under /book and /booking to the pages of the site while there is nothing of the module. What belongs to a booking answers as long as there are any.
 */
final class OnlyWhenOpen
{
    /**
     * @param  Closure(Request): Response  $next
     * @param  string  $part  "offers", "checkout", or "bookings" for what stays when nobody can book any more
     */
    public function handle(Request $request, Closure $next, string $part): Response
    {
        $isHere = Bookings::languageOf($request->route('language')) !== null && match ($part) {
            'offers' => Offer::query()->public()->exists(),
            'checkout' => Bookings::opensFor($request),
            default => Booking::query()->exists() || Bookings::opensFor($request),
        };

        return $isHere ? $next($request) : app(PageController::class)($request);
    }

    /**
     * Whether visitors find something of the module at a path, for Modules::sharedRoutes().
     */
    public static function isTaken(string $path): bool
    {
        if (preg_match('~^(?:/([a-z]{2,3}(?:-[a-z0-9]+)*))?/(?:book(?:/([a-z0-9-]+))?|booking/(checkout|reservations|thanks|find)(?:/.*)?)$~D', $path, $match, PREG_UNMATCHED_AS_NULL) !== 1 || Bookings::languageOf($match[1]) === null) {
            return false;
        }

        return match (true) {
            $match[3] !== null => ($match[3] !== 'checkout' && Booking::query()->exists()) || Bookings::missing() === [],
            $match[2] !== null => Offer::at($match[2]) !== null,
            default => Offer::query()->public()->exists(),
        };
    }
}
