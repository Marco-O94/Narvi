<?php

namespace Narvi\Core\Mails;

use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail as Mailer;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Throwable;

/**
 * A mail of a module that waits, was sent or failed. What makes it necessary writes it in its own transaction, so none is lost, and the schedule sends it: nobody waits
 * for a mail server, and nothing fails because of one. A module extends it with a table of its own, which has the columns below and a unique (kind, key).
 *
 * @property int $id
 * @property string $kind
 * @property string $key why, so that the same news makes one mail
 * @property string $to
 * @property string $language
 * @property array<string, mixed>|null $data what is stored nowhere else
 * @property string $status "waiting", "sent" or "failed"
 * @property int $tries
 * @property Carbon|null $try_at
 * @property string|null $error in plain words, without the address
 * @property Carbon|null $sent_at
 * @property Carbon $created_at
 */
#[Unguarded]
abstract class WaitingMail extends Model
{
    /** The minutes before each new try. */
    private const array AGAIN = [1, 5, 25, 125, 625];

    /** How many go in one run of the schedule, which comes each minute. */
    private const int EACH = 50;

    /** The row of counters() with the moment of the last run. */
    public const string LAST_RUN = 'mails';

    public $timestamps = false;

    abstract protected function letter(): Mailable;

    /**
     * Whether what it says is still true. It is written when it goes, which can be hours after what made it necessary, and one that is not true any more does not go.
     */
    public function isCurrent(): bool
    {
        return true;
    }

    /**
     * The table of the module with a "name", which is unique, and a "value".
     */
    abstract protected static function counters(): string;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['to' => 'encrypted', 'data' => 'encrypted:array', 'try_at' => 'datetime', 'sent_at' => 'datetime', 'created_at' => 'datetime'];
    }

    /**
     * For the schedule. It also writes that it ran: without it nobody gets a mail, which isRunning() tells a module that needs them.
     */
    public static function sendAll(): void
    {
        DB::table(static::counters())->upsert(['name' => self::LAST_RUN, 'value' => now()->getTimestamp()], 'name');

        foreach (static::query()->where('status', 'waiting')->where('try_at', '<=', now())->orderBy('id')->limit(self::EACH)->get() as $mail) {
            $mail->send();
        }
    }

    /**
     * Whether the schedule ran in the last hour.
     */
    public static function isRunning(): bool
    {
        return (int) DB::table(static::counters())->where('name', self::LAST_RUN)->value('value') > now()->subHour()->getTimestamp();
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
        $isMine = static::query()->whereKey($this->id)->where('status', 'waiting')->where('tries', $this->tries)->update(['tries' => $this->tries + 1, 'try_at' => now()->addMinutes(10)]) === 1;

        if (! $isMine) {
            return;
        }

        $this->refresh();

        try {
            if (! $this->isCurrent()) {
                // One that went before keeps its row: only the second time is left out.
                $this->sent_at === null ? $this->delete() : $this->update(['status' => 'sent', 'try_at' => null, 'error' => null]);

                return;
            }

            Mailer::to($this->to)->send($this->letter());
            $this->update(['status' => 'sent', 'sent_at' => now(), 'try_at' => null, 'error' => null]);
        } catch (Throwable $exception) {
            $minutes = self::AGAIN[$this->tries - 1] ?? null;
            $this->update(['status' => $minutes === null ? 'failed' : 'waiting', 'try_at' => $minutes === null ? null : now()->addMinutes($minutes), 'error' => self::reason($exception)]);
            // Never the message: mail servers repeat the address in it.
            Log::error("The mail $this->id of {$this->getTable()} could not be sent.", ['kind' => $this->kind, 'exception' => $exception::class, 'code' => $exception->getCode(), 'at' => $exception->getFile().':'.$exception->getLine()]);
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
