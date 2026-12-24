<?php

namespace Narvi\Contact;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\ValidationException;
use Narvi\Core\Modules\Modules;

class ContactServiceProvider extends ServiceProvider
{
    public function boot(Modules $modules): void
    {
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        // A form can show the error of a field, and not a page with the status 429.
        RateLimiter::for('contact', fn (Request $request): Limit => Limit::perMinute(5)->by((string) $request->ip())->response(
            fn () => throw ValidationException::withMessages(['message' => 'Too many messages were sent. Wait a minute, then try again.'])->status(429),
        ));

        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule->command('model:prune', ['--model' => [Message::class]])->daily());

        $modules->blocks('contact', __DIR__.'/../blocks');
        $modules->pages('contact', __DIR__.'/../resources/js/pages');
        $modules->tool('contact', ListContactMessages::class);
        $modules->navigation('contact', 'Messages', 'contact.messages.index');
        $modules->summary('contact', 'Messages', 'contact.messages.index', fn (): array => [
            'total' => Message::query()->where('is_spam', false)->whereNull('read_at')->count(),
            'detail' => 'unread',
        ]);
    }
}
