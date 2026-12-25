<?php

namespace Narvi\Booking\Tests;

use App\Models\Page;
use App\Models\Setting;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail as Mailer;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Narvi\Booking\Mails\Mail;
use Narvi\Booking\Offers\Offer;
use Narvi\Booking\Reservations\Booking;
use Narvi\Payments\Seller;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

require_once __DIR__.'/BookingTestCase.php';

/**
 * A site on which visitors can book, once it has an offer.
 */
abstract class SiteTestCase extends BookingTestCase
{
    protected const string CHECKOUT = '/booking/checkout';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        // The schedule runs, also when a test travels.
        DB::table('booking_counters')->insert(['name' => Mail::LAST_RUN, 'value' => now()->addYears(20)->getTimestamp()]);
        $page = fn (string $title): int => Page::factory()->create(['title' => $title, 'path' => '/'.Str::slug($title)])->id;
        self::seller(['terms_page' => $page('Conditions'), 'privacy_page' => $page('Privacy'), 'withdrawal_page' => $page('Withdrawal')]);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    protected static function seller(array $values = []): void
    {
        Setting::write(Seller::SETTING, [...Seller::stored(), 'seller' => ['name' => 'Rossi srl', 'address' => "Via Po 1\nTorino", 'email' => 'desk@example.com', 'phone' => '+39 011', 'tax_number' => 'IT123'], 'country' => 'IT', ...$values]);
    }

    /**
     * The address of the checkout for a choice.
     *
     * @param  string  $when  as for rome(), or the date for nights
     * @param  array<string, mixed>  $values
     */
    protected static function checkout(Offer $offer, string $when, int $people = 2, int $units = 1, array $values = [], string $start = ''): string
    {
        return $start.self::CHECKOUT.'?'.http_build_query(['offer' => $offer->slug, 'when' => $offer->isByNight() ? $when : self::rome($when)->format('Y-m-d\TH:i:s\Z'), 'people' => $people, 'units' => $units, ...$values]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function props(string $path): array
    {
        return $this->look($path)->assertOk()->viewData('page')['props'];
    }

    /**
     * Open a page. The link to the checkout leads to an address that does not say what was chosen.
     *
     * @return TestResponse<Response>
     */
    protected function look(string $path): TestResponse
    {
        $answer = $this->get($path);
        $address = strtok($path, '?') ?: '';

        return str_ends_with($address, self::CHECKOUT) && $answer->isRedirect(url($address)) ? $this->get($address) : $answer;
    }

    /**
     * What the form of the checkout sends, with what its page shows.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    protected function form(string $checkout, array $values = []): array
    {
        $props = $this->props($checkout);

        return [
            ...array_map(strval(...), array_filter($props['sent'], fn (mixed $value): bool => $value !== null)), 'name' => 'Anna Rossi', 'email' => 'Anna@Example.com', 'accept' => '1',
            ...$props['begin'] === null ? [] : ['begin' => '1'], ...$props['providers'] === [] ? [] : ['provider' => $props['providers'][0]['name']], ...$values,
        ];
    }

    /**
     * @param  array<string, mixed>  $form
     * @return TestResponse<Response>
     */
    protected function send(array $form, string $start = ''): TestResponse
    {
        return $this->post($start.self::CHECKOUT, $form);
    }

    /**
     * Book on the site, up to the page of the provider when something is due.
     *
     * @param  array<string, mixed>  $values
     */
    protected function book(string $checkout, array $values = []): Booking
    {
        $start = substr($checkout, 0, (int) strpos($checkout, self::CHECKOUT));
        $this->send($this->form($checkout, $values), $start)->assertSessionHasNoErrors()->assertRedirect();

        return Booking::query()->latest('id')->firstOrFail();
    }

    /** From now on another visitor asks. */
    protected function someoneElse(): void
    {
        $this->flushSession();
    }

    /**
     * @phpstan-impure
     *
     * @return list<Email> what left since the last time
     */
    protected function sent(): array
    {
        Mail::sendAll();
        $this->assertSame([], Mail::query()->whereNotNull('error')->pluck('error', 'kind')->all());
        $transport = Mailer::mailer('array')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);
        $messages = $transport->messages()->map(fn (SentMessage $message) => $message->getOriginalMessage())->all();
        $transport->flush();

        return array_values(array_filter($messages, fn (RawMessage $message): bool => $message instanceof Email));
    }
}
