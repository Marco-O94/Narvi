<?php

namespace Narvi\Booking\Site;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Site\PageController;
use App\Models\Page;
use App\PublicPage;
use App\Site;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Narvi\Booking\Availability\Availability;
use Narvi\Booking\Availability\Clock;
use Narvi\Booking\Availability\Quote;
use Narvi\Booking\Availability\Start;
use Narvi\Booking\Bookings;
use Narvi\Booking\Offers\BookingResource;
use Narvi\Booking\Offers\Offer;
use Narvi\Booking\Offers\Party;
use Narvi\Booking\Refused;
use Narvi\Booking\Reservations\Booking;
use Narvi\Booking\Words;
use Narvi\Payments\Money;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * What can be booked, and the free times of each. All that a visitor chooses is in the address, so the pages work without JavaScript, and nothing is held yet.
 */
class BookController extends Controller
{
    /** The characters of a description that a search engine shows. */
    private const int DESCRIPTION = 160;

    /** The longest stay, or period, for which the list says what is free. */
    private const int DAYS = 31;

    /** What of an address no tool that measures may learn: who sees whom, when, and with how many. Some of them read the address by themselves. */
    private const array PRIVATE = ['from', 'until', 'date', 'month', 'people', 'children', 'units', 'resource'];

    public function offers(Request $request, PublicPage $public): Response
    {
        $language = (string) Bookings::languageOf($request->route('language'));
        $words = Words::words('offers', $language);
        $offers = Offer::query()->public()->with(['resources', 'prices'])->orderBy('position')->orderBy('id')->get();
        $currency = Bookings::settings()['currency'];
        [$from, $until] = [self::date($request->query('from')), self::date($request->query('until'))];
        $people = self::whole($request->query('people'), 1, (int) $offers->max('max_people')) ?? min(2, (int) $offers->max('max_people'));
        $isWrong = $until !== null && ($from === null || $until < $from || $until > Clock::addDays($from, self::DAYS));
        $isSearch = $from !== null && ! $isWrong;
        $former = CheckoutController::former($request);
        $shown = [];

        foreach ($offers as $offer) {
            $lowest = $isSearch ? self::lowest($offer, $from, $until, $people, $currency, $former) : null;

            if ($isSearch && $lowest === null) {
                continue;
            }

            [$start, $quote] = $lowest ?? [null, null];
            $shown[] = [
                'title' => $offer->text('title', $language),
                'summary' => $offer->text('summary', $language),
                'image' => $offer->pictures[0]['src'] ?? null,
                'price' => $quote === null ? Shown::price($offer, $currency, $language)['text'] ?? null : self::total($quote, $language),
                'href' => $offer->path($language, $start === null ? [] : ['people' => $people, ...$offer->isByNight() ? ['units' => $start->units] : [], 'date' => $start->firstDate]).($start === null ? '' : '#times'),
            ];
        }

        return $public->show($request, new Page(['path' => Bookings::start($language).'/book', 'title' => $words['title'], 'language' => $language]), 'modules/booking/site/offers', [
            'offers' => $shown,
            'question' => ['from' => $from, 'until' => $until, 'people' => $people],
            'earliest' => Clock::date(CarbonImmutable::now(), Bookings::settings()['timezone']),
            'mostPeople' => (int) $offers->max('max_people'),
            'isSearch' => $isSearch,
            'problem' => $isWrong ? $words['wrong'] : null,
            'address' => Bookings::start($language).'/book',
            'words' => $words,
        ], measured: ! $request->hasAny(self::PRIVATE));
    }

    public function offer(Request $request, PublicPage $public): Response
    {
        $language = (string) Bookings::languageOf($request->route('language'));
        $slug = (string) $request->route('slug');
        $offer = Offer::at($slug);

        if ($offer === null) {
            // A page of the site may be there, or a redirect.
            return app(PageController::class)($request);
        }

        if ($offer->slug !== $slug) {
            $query = $request->server->getString('QUERY_STRING');

            // The browser asks each time, because the offer may take its old address again.
            return (new RedirectResponse($offer->path($language).($query === '' ? '' : "?$query"), 301))->setCache(['private' => true, 'no_cache' => true]);
        }

        $currency = Bookings::settings()['currency'];
        $words = [...Words::words('offer', $language), 'cancel' => Words::word('cancel.title', $language), ...$offer->by_request ? ['book' => Words::word('request.ask', $language)] : []];
        $price = Shown::price($offer, $currency, $language);
        $summary = $offer->text('summary', $language);
        $isOpen = Bookings::opensFor($request);
        $question = self::asked($request, $offer);
        $minutes = (int) $offer->unit_minutes;
        $party = $question['party'];
        $takesParty = $party->people >= $offer->min_people && $party->people <= $offer->max_people;

        return $public->show($request, new Page([
            'path' => $offer->path($language),
            'title' => $offer->text('title', $language),
            'description' => Str::limit(Str::squish((string) ($summary ?? $offer->text('description', $language))), self::DESCRIPTION),
            'share_image' => $offer->pictures[0]['src'] ?? null,
            'language' => $language,
        ]), 'modules/booking/site/offer', [
            'offer' => [
                'title' => $offer->text('title', $language),
                'summary' => $summary,
                'description' => $offer->text('description', $language),
                'pictures' => $offer->pictures,
                'price' => $price['text'] ?? null,
                'length' => Shown::lengthOf($offer, $language),
                'answer' => Shown::answer($offer, $language),
                'children' => Shown::children($offer, $currency, $language),
                'rules' => [...Shown::rules($offer, $language), Words::word($offer->withdrawal ? 'withdrawal.yes' : 'withdrawal.no', $language)],
            ],
            'isByNight' => $offer->isByNight(),
            'question' => [...Arr::only($question, ['units', 'date']), 'people' => $party->adults, 'resource' => $question['resource']?->id],
            // With children counted apart these are the adults. A child who counts can come in the stead of the second one.
            'limits' => [...$offer->only(['min_people', 'max_people', 'min_units', 'max_units']), ...$offer->bands === [] ? [] : ['min_people' => 1]],
            'bands' => array_map(fn (array $band): array => ['id' => $band['id'], 'name' => Party::nameOf($band['names'], $language), 'count' => $question['children'][$band['id']] ?? 0], $offer->bands),
            // Why nothing is free, when that is the party.
            'problem' => $takesParty ? null : ($offer->min_people === $offer->max_people
                ? Words::word('children.limits_one', $language, ['people' => Words::count('people', $offer->max_people, $language)])
                : Words::word('children.limits', $language, ['from' => $offer->min_people, 'until' => $offer->max_people])),
            // Null when there is nothing to choose, or a number says it.
            'lengths' => $offer->isByNight() || $offer->min_units === $offer->max_units ? null : array_map(fn (int $units): array => ['value' => $units, 'text' => Shown::length($minutes * $units, $language)], range($offer->min_units, $offer->max_units)),
            'resources' => $offer->chooses_resource ? $offer->resources->where('is_active', true)->values()->map(fn (BookingResource $resource): array => ['id' => $resource->id, 'name' => $resource->shownAs($language)])->all() : [],
            // Null while nobody can book.
            'free' => $isOpen ? $this->free($offer, $question, $currency, $language, CheckoutController::former($request)) : null,
            'zone' => Shown::zone($offer->zone(), $language),
            'address' => $offer->path($language),
            'all' => Bookings::start($language).'/book',
            // "product_view" for the tools that measure. Nothing that is free of charge is a sale.
            'event' => $price === null ? null : ['sku' => $offer->code, 'value' => $price['amount'], 'currency' => $currency],
            'words' => $words,
        ], lead: $offer->pictures[0]['src'] ?? null, measured: ! $request->hasAny(self::PRIVATE));
    }

    /**
     * What the address asks of an offer, within its limits.
     *
     * @return array{party: Party, children: array<int, int>, units: int, resource: BookingResource|null, date: string|null, month: string}
     */
    private static function asked(Request $request, Offer $offer): array
    {
        $today = Clock::date(CarbonImmutable::now(), $offer->zone());
        $date = self::date($request->query('date'));
        $month = $request->query('month');
        $month = is_string($month) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $month) === 1 ? $month : substr($date ?? $today, 0, 7);
        $resource = self::whole($request->query('resource'), 1, PHP_INT_MAX);
        $children = array_filter(array_intersect_key(Party::counts($request->query('children')), array_column($offer->bands, null, 'id')), fn (int $count): bool => $count > 0 && $count <= $offer->max_people);

        return [
            'party' => Party::of($offer, self::whole($request->query('people'), $offer->bands === [] ? $offer->min_people : 1, $offer->max_people) ?? $offer->usualPeople(), $children),
            'children' => $children,
            'units' => self::whole($request->query('units'), $offer->min_units, $offer->max_units) ?? $offer->min_units,
            'resource' => $offer->chooses_resource ? $offer->resources->where('is_active', true)->firstWhere('id', $resource) : null,
            'date' => $date,
            // Never before now, nor after the last day that can be booked.
            'month' => min(max($month, substr($today, 0, 7)), substr(Clock::addDays($today, $offer->horizon_days), 0, 7)),
        ];
    }

    /**
     * The month that is asked for, and the starts of the chosen day.
     *
     * @param  array{party: Party, children: array<int, int>, units: int, resource: BookingResource|null, date: string|null, month: string}  $question
     * @return array<string, mixed>
     */
    private function free(Offer $offer, array $question, string $currency, string $language, ?Booking $former): array
    {
        ['party' => $party, 'children' => $children, 'units' => $units, 'resource' => $resource, 'date' => $date, 'month' => $month] = $question;
        $zone = $offer->zone();
        $today = Clock::date(CarbonImmutable::now(), $zone);
        $first = "$month-01";
        $next = substr(Clock::addDays($first, 31), 0, 7);
        $chosen = ['people' => $party->adults, ...$children === [] ? [] : ['children' => $children], 'units' => $units, ...$resource === null ? [] : ['resource' => $resource->id]];
        $at = fn (string $month): string => $offer->path($language, [...$chosen, 'month' => $month]).'#days';
        $byDay = [];

        foreach (Availability::starts($offer, Clock::opening($first, '00:00', $zone), Clock::opening("$next-01", '00:00', $zone), $party->people, $units, $resource, $former) as $start) {
            // One with a price is enough for a day, but for the one that is shown whole.
            if ($start->isFree() && (! isset($byDay[$start->firstDate]) || $start->firstDate === $date) && ($quote = self::quote($offer, $start, $party, $currency)) !== null) {
                $byDay[$start->firstDate][] = [$start, $quote];
            }
        }

        return [
            'title' => Shown::formatted($first, 'MMMM YYYY', $language),
            'previous' => $month > substr($today, 0, 7) ? $at(substr(Clock::addDays($first, -1), 0, 7)) : null,
            'next' => $next <= substr(Clock::addDays($today, $offer->horizon_days), 0, 7) ? $at($next) : null,
            // From Monday. The first of January 2024 was one.
            'weekdays' => array_map(fn (string $day): array => ['short' => Shown::formatted($day, 'dd', $language), 'long' => Shown::formatted($day, 'dddd', $language)], Clock::dates('2024-01-01', '2024-01-07')),
            'before' => CarbonImmutable::parse($first)->dayOfWeekIso - 1,
            'days' => array_map(fn (string $day): array => [
                'number' => (int) substr($day, 8),
                'name' => Shown::day($day, $language),
                'href' => isset($byDay[$day]) ? $offer->path($language, [...$chosen, 'date' => $day]).'#times' : null,
                'isChosen' => $day === $date,
            ], Clock::dates($first, Clock::addDays("$next-01", -1))),
            // Null until somebody chose a day of this month.
            'chosen' => $date === null || substr($date, 0, 7) !== $month ? null : [
                'day' => Shown::day($date, $language),
                'starts' => array_map(fn (array $one): array => self::start($offer, $one[0], $one[1], $chosen, $language), $byDay[$date] ?? []),
            ],
        ];
    }

    /**
     * @param  array<string, int|array<int, int>>  $chosen
     * @return array{key: string, time: string, until: string, when: list<string>, price: string|null, left: string|null, href: string}
     */
    private static function start(Offer $offer, Start $start, Quote $quote, array $chosen, string $language): array
    {
        // Places next to each other, in what holds more than one party. What else is full nobody needs to know.
        $counts = $offer->takes === 'people' && $start->resources[0]->capacity > 1;

        return [
            'key' => $start->key($offer),
            'time' => Clock::label($start->startsAt, $start->timezone),
            'until' => Clock::label($start->endsAt, $start->timezone),
            'when' => $offer->isByNight() ? Shown::when($start, true, $language) : [],
            'price' => self::total($quote, $language),
            'left' => $counts ? Words::count('left', $start->left, $language) : null,
            'href' => Bookings::path($language, 'checkout').'?'.http_build_query(['offer' => $offer->slug, 'when' => $start->key($offer), ...$chosen]),
        ];
    }

    /**
     * The lowest price of what is free on some days. Null when nothing is.
     *
     * @param  string|null  $until  the day of departure for nights, the last day for the rest
     * @return array{Start, Quote}|null
     */
    private static function lowest(Offer $offer, string $from, ?string $until, int $people, string $currency, ?Booking $former): ?array
    {
        $zone = $offer->zone();
        $nights = $until === null ? 0 : (int) CarbonImmutable::parse($from)->diffInDays($until);
        $isStay = $offer->isByNight();
        // Without a departure the shortest stay from that day.
        $starts = Availability::starts($offer, Clock::opening($from, '00:00', $zone), Clock::opening(Clock::addDays($isStay ? $from : $until ?? $from, 1), '00:00', $zone), $people, $isStay && $nights > 0 ? $nights : $offer->min_units, without: $former);
        $lowest = null;

        foreach ($starts as $start) {
            $quote = $start->isFree() ? self::quote($offer, $start, $people, $currency) : null;

            if ($quote !== null && ($lowest === null || $quote->total < $lowest[1]->total)) {
                $lowest = [$start, $quote];
            }
        }

        return $lowest;
    }

    /**
     * What a start costs, or null when the price list has no row for it, so that nobody can book it.
     */
    public static function quote(Offer $offer, Start $start, int|Party $people, string $currency): ?Quote
    {
        try {
            return Availability::choose($offer, $start, $people, $currency)[1];
        } catch (Refused) {
            return null;
        }
    }

    /**
     * Nothing for a price of 0: a table costs nothing, and the dinner does.
     */
    private static function total(Quote $quote, string $language): ?string
    {
        return $quote->total === 0 ? null : Money::shown($quote->total, $quote->currency, $language);
    }

    /**
     * Where visitors find a page of the module in another language: only the start changes. Null for the page of a reservation, which belongs to one of them.
     */
    public static function pathIn(Page $page, string $language): ?string
    {
        return preg_match('~^(?:/([a-z]{2,3}(?:-[a-z0-9]+)*))?(/book(?:/[a-z0-9-]+)?|/booking/[a-z]+)$~D', $page->path, $match, PREG_UNMATCHED_AS_NULL) === 1 && Bookings::languageOf($match[1]) !== null
            ? Bookings::start($language).$match[2]
            : null;
    }

    /**
     * For the sitemap. They have no Markdown, so no title.
     *
     * @return Generator<int, array{path: string, changed_at?: Carbon|null}>
     */
    public static function addresses(): Generator
    {
        $offers = Offer::query()->public()->orderBy('position')->orderBy('id')->get();

        foreach ($offers->isEmpty() ? [] : Site::current()->allLanguages() as $language) {
            yield ['path' => Bookings::start($language).'/book'];

            foreach ($offers as $offer) {
                yield ['path' => $offer->path($language), 'changed_at' => $offer->updated_at];
            }
        }
    }

    private static function date(mixed $date): ?string
    {
        return is_string($date) && preg_match('/^2\d{3}-\d\d-\d\d$/D', $date) === 1 && checkdate((int) substr($date, 5, 2), (int) substr($date, 8), (int) substr($date, 0, 4)) ? $date : null;
    }

    public static function whole(mixed $value, int $least, int $most): ?int
    {
        return is_string($value) && preg_match('/^\d{1,9}$/D', $value) === 1 && (int) $value >= $least && (int) $value <= $most ? (int) $value : null;
    }
}
