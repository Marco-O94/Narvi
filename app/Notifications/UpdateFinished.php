<?php

namespace App\Notifications;

use App\Models\User;
use App\Site;
use App\Updates\Index;
use App\Updates\Updater;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Tells the administrators what the scheduler did with an update while nobody watched, or what waits for them.
 *
 * @phpstan-import-type Release from Index
 * @phpstan-import-type Result from Updater
 */
class UpdateFinished extends Notification
{
    use Queueable;

    /**
     * @param  'done'|'failed'|'broken'|'refused'|'available'  $state  as in Result, and "available" for a security release that this site does not install by itself
     * @param  list<string>  $lines  what happened, and what to do
     * @param  list<Release>  $releases  those between the two versions, to say what is new
     * @param  bool  $isRepeated  whether the site tries the version that failed again by itself
     */
    public function __construct(
        private readonly string $state,
        private readonly string $from,
        private readonly string $to,
        private readonly array $lines = [],
        private readonly array $releases = [],
        private readonly bool $isRepeated = false,
    ) {
        // Its text is in English for everybody, so what Laravel writes around it is too.
        $this->locale('en');
    }

    /**
     * @param  Result  $result
     */
    public static function of(array $result, Index $index, bool $isRepeated): self
    {
        return new self(
            $result['state'],
            $result['from'],
            $result['to'],
            [...$result['state'] === 'done' ? [] : [$result['message']], ...$result['warnings']],
            array_values(array_filter($index->newerThan($result['from']), fn (array $release): bool => version_compare($release['version'], $result['to'], '<='))),
            $isRepeated,
        );
    }

    /**
     * Send it to every administrator with a verified address. A mail that cannot leave is no reason for an update to fail.
     */
    public function toAdministrators(): void
    {
        try {
            $administrators = User::query()->where('is_admin', true)->whereNotNull('email_verified_at')->get();
        } catch (Throwable $exception) {
            Log::error('The administrators could not be told about an update of Narvi.', ['exception' => $exception]);

            return;
        }

        foreach ($administrators as $administrator) {
            try {
                $administrator->notify($this);
            } catch (Throwable $exception) {
                Log::error("The mail about an update of Narvi could not be sent to the user $administrator->id.", ['exception' => $exception]);
            }
        }
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $to = "Narvi $this->to";

        $subject = match ($this->state) {
            'done' => "$to is installed",
            'failed' => "The update to $to failed",
            'broken' => "The update to $to stopped, and the site is in maintenance mode",
            'refused' => "$to was not installed",
            'available' => "$to fixes a security problem",
        };

        $mail = (new MailMessage)
            ->subject(Site::current()->name.": $subject")
            ->greeting("$subject.")
            ->line(match ($this->state) {
                'done' => 'The site was updated from Narvi '.$this->from.'.',
                'failed' => "The site is back on Narvi $this->from, as it was before. ".($this->isRepeated
                    ? 'It tries this version again the next night. You can try sooner, in the panel.'
                    : 'It will not try this version again by itself. You can, in the panel.'),
                'broken' => 'Somebody has to finish it on the server.',
                'refused' => "The site stays on Narvi $this->from, and nothing was changed.",
                'available' => "This site runs Narvi $this->from and does not install this version by itself. Update it soon.",
            });

        foreach ($this->lines as $line) {
            $mail->line($line);
        }

        foreach ($this->releases as $release) {
            $mail->line("What is new in {$release['version']}:");

            foreach ($release['notes'] as $section => $notes) {
                foreach ($notes as $note) {
                    $mail->line("$section: $note");
                }
            }
        }

        // The panel does not answer while the site is down.
        return $this->state === 'broken' ? $mail->error() : $mail->action('Open Updates', route('admin.updates.index'));
    }
}
