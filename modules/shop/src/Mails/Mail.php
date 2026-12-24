<?php

namespace Narvi\Shop\Mails;

use App\Site;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail as Mailer;
use Illuminate\Support\Str;
use Narvi\Shop\Orders\Order;
use Narvi\Shop\Orders\OrderChanged;
use Narvi\Shop\Selling;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Throwable;

/**
 * A mail that waits, was sent or failed. What makes it necessary writes it in its own transaction, so none is lost, and the schedule sends it: nobody waits for
 * a mail server, and an order never fails because of one.
 *
 * @property int $id
 * @property int|null $order_id
 * @property string $kind one of KINDS
 * @property string $key why, so that the same news makes one mail
 * @property string $to
 * @property string $language
 * @property array<string, mixed>|null $data what is not in the order
 * @property string $status "waiting", "sent" or "failed"
 * @property int $tries
 * @property Carbon|null $try_at
 * @property string|null $error in plain words, without the address
 * @property Carbon|null $sent_at
 * @property Carbon $created_at
 * @property-read Order|null $order
 */
#[Table('shop_mails')]
#[Unguarded]
class Mail extends Model
{
    /** Those that begin with "shop_" are for the shop, and the others for who bought. */
    public const array KINDS = ['processing', 'payment_failed', 'confirmation', 'shipped', 'cancelled', 'refunded', 'withdrawal', 'orders', 'sign_in', 'shop_order', 'shop_problem', 'shop_withdrawal'];

    /** The minutes before each new try. */
    private const array AGAIN = [1, 5, 25, 125, 625];

    /** How many go in one run of the schedule, which comes each minute. */
    private const int EACH = 50;

    /** The row of shop_counters with the moment of the last run. */
    public const string LAST_RUN = 'mails';

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['to' => 'encrypted', 'data' => 'encrypted:array', 'try_at' => 'datetime', 'sent_at' => 'datetime', 'created_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * Write one. Without an address, as in an order that forgot its buyer, there is none.
     *
     * @param  value-of<self::KINDS>  $kind
     * @param  array<string, mixed>|null  $data
     */
    public static function add(string $kind, string $key, ?string $to, string $language, ?Order $order = null, ?array $data = null): void
    {
        if ($to !== null) {
            self::query()->createOrFirst(['kind' => $kind, 'key' => $key], ['order_id' => $order?->id, 'to' => $to, 'language' => $language, 'data' => $data, 'status' => 'waiting', 'try_at' => now(), 'created_at' => now()]);
        }
    }

    /**
     * One for whoever keeps the shop.
     *
     * @param  value-of<self::KINDS>  $kind
     * @param  array<string, mixed>|null  $data
     */
    public static function tellShop(string $kind, string $key, ?Order $order = null, ?array $data = null): void
    {
        ['orders_email' => $email, 'seller' => $seller] = Selling::current();
        self::add($kind, $key, $email ?? $seller['email'], Site::current()->language, $order, $data);
    }

    /**
     * The listener of OrderChanged.
     */
    public static function about(OrderChanged $changed): void
    {
        $order = $changed->order;

        if ($changed->what === 'paid' && ($changed->data['undone'] ?? false) === true) {
            // It was not sent after all: a mail that says so must not leave any more.
            self::query()->where('order_id', $order->id)->where('kind', 'shipped')->where('status', 'waiting')->delete();

            return;
        }

        [$kind, $key, $data] = match ($changed->what) {
            'processing' => ['processing', "$order->id", null],
            'payment_failed' => ['payment_failed', (string) $changed->data['payment'], null],
            'paid' => ['confirmation', "$order->id", null],
            // One for each time, because the first may have been a mistake.
            'shipped' => ['shipped', (string) Str::uuid(), null],
            // Whoever never paid gave it up, and knows.
            'cancelled' => [$order->paid_at === null ? null : 'cancelled', "$order->id", null],
            'refunded' => ['refunded', (string) $changed->data['refund'], ['refund' => $changed->data['refund'], 'amount' => $changed->data['amount'], 'currency' => $changed->data['currency']]],
            default => [null, '', null],
        };

        if ($kind !== null) {
            self::add($kind, $key, $order->email, $order->language, $order, $data);
        }

        if ($changed->what === 'paid') {
            self::tellShop('shop_order', "$order->id", $order);
        } elseif ($changed->what === 'problem') {
            self::tellShop('shop_problem', (string) Str::uuid(), $order, ['problem' => $changed->data['problem']]);
        }
    }

    /**
     * For the schedule. It also writes that it ran: without it nobody gets a mail, and Shop::missing() closes the shop.
     */
    public static function sendAll(): void
    {
        DB::table('shop_counters')->upsert(['name' => self::LAST_RUN, 'value' => now()->getTimestamp()], 'name');

        foreach (self::query()->where('status', 'waiting')->where('try_at', '<=', now())->orderBy('id')->limit(self::EACH)->get() as $mail) {
            $mail->send();
        }
    }

    /**
     * Whether the schedule ran in the last hour.
     */
    public static function isRunning(): bool
    {
        return (int) DB::table('shop_counters')->where('name', self::LAST_RUN)->value('value') > now()->subHour()->getTimestamp();
    }

    public function sendAgain(): void
    {
        $this->update(['status' => 'waiting', 'tries' => 0, 'try_at' => now(), 'error' => null]);
    }

    private function send(): void
    {
        if ($this->tries > count(self::AGAIN)) {
            // Its process died each time.
            $this->update(['status' => 'failed', 'try_at' => null]);

            return;
        }

        // Taken for ten minutes: when this process dies, the mail goes again. Twice is better than never.
        $isMine = self::query()->whereKey($this->id)->where('status', 'waiting')->where('tries', $this->tries)->update(['tries' => $this->tries + 1, 'try_at' => now()->addMinutes(10)]) === 1;

        if (! $isMine) {
            return;
        }

        $this->refresh();

        try {
            Mailer::to($this->to)->send(new Letter($this));
            $this->update(['status' => 'sent', 'sent_at' => now(), 'try_at' => null, 'error' => null]);
        } catch (Throwable $exception) {
            $minutes = self::AGAIN[$this->tries - 1] ?? null;
            $this->update(['status' => $minutes === null ? 'failed' : 'waiting', 'try_at' => $minutes === null ? null : now()->addMinutes($minutes), 'error' => self::reason($exception)]);
            // Never the message: mail servers repeat the address in it.
            Log::error("The mail $this->id of the shop could not be sent.", ['kind' => $this->kind, 'exception' => $exception::class, 'code' => $exception->getCode(), 'at' => $exception->getFile().':'.$exception->getLine()]);
        }
    }

    private static function reason(Throwable $exception): string
    {
        return match (true) {
            ! $exception instanceof TransportExceptionInterface => 'The mail could not be written. The log of the application says where.',
            $exception->getCode() >= 400 => "The mail server refused it, with the code {$exception->getCode()}.",
            default => 'The mail server could not be reached, or refused the connection. Check the settings MAIL_ of the site.',
        };
    }
}
