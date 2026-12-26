<?php

namespace Narvi\Contact;

use App\PublicPage;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Narvi\Core\Modules\Modules;
use Narvi\Seo\Auditing;

class ContactServiceProvider extends ServiceProvider
{
    public function boot(Modules $modules): void
    {
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        $this->loadJsonTranslationsFrom(__DIR__.'/../lang');

        // A form can show the error of a field, and not a page with the status 429.
        RateLimiter::for('contact', fn (Request $request): Limit => Limit::perMinute(5)->by((string) $request->ip())->response(
            fn () => throw ValidationException::withMessages(['message' => app(PublicPage::class)->formMessages()['too_many']])->status(429),
        ));

        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule->command('model:prune', ['--model' => [Message::class]])->daily());

        // Only the module "seo" sends it, when it is on: nothing here loads the class.
        Event::listen(function (Auditing $audit): void {
            if (isset($audit->types['contact/form'])) {
                $audit->canWrite();
            }
        });

        $modules->blocks('contact', __DIR__.'/../blocks');
        $modules->pages('contact', __DIR__.'/../resources/js/pages');
        $modules->tool('contact', ListContactMessages::class);
        $modules->navigation('contact', 'Messages', 'contact.messages.index');
        $modules->summary('contact', 'Messages', 'contact.messages.index', fn (): array => [
            'total' => Message::query()->where('is_spam', false)->whereNull('read_at')->count(),
            'detail' => __('unread'),
        ]);
        $modules->dashboardList('contact', 'messages', 'Latest messages', 'The last five messages of visitors, but for suspected spam, and which of them nobody has read.', 'contact.messages.index', fn (): Collection => Message::query()->where('is_spam', false)->latest('id')->limit(5)->get()->map(fn (Message $message): array => [
            'title' => $message->name,
            'detail' => $message->read_at === null ? __('Unread: :message', ['message' => Str::limit(Str::squish($message->message), 100)]) : Str::limit(Str::squish($message->message), 100),
            'at' => $message->created_at,
        ]));
    }
}
