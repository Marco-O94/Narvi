<?php

namespace App\Console\Commands;

use App\Actions\Fortify\CreateNewUser;
use App\Concerns\ProfileValidationRules;
use App\Installation\Check;
use App\Installation\Checks;
use App\Models\Page;
use App\Models\Setting;
use App\Site;
use App\StarterSite;
use Closure;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Narvi\Core\Blocks\Violation;
use RuntimeException;
use Symfony\Component\Console\Input\StreamableInputInterface;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

#[Signature('narvi:install
    {--email= : Email address of the first administrator}
    {--name= : Name of the first administrator}
    {--password-stdin : Read the password of the first administrator from the standard input. Prefer it to --password}
    {--password= : Password of the first administrator. It stays in the history of the shell and in the list of processes}
    {--site-name= : Set the name of the site}
    {--close-registration : Stop new people from creating an account}
    {--starter : Create a header, a footer and three draft pages, when the site has no pages}
    {--json : Print the report as JSON, and never ask anything}')]
#[Description('Take a checkout to a working site. Safe to run again')]
class Install extends Command
{
    use ProfileValidationRules, ReportsChecks;

    public function handle(Checks $checks): int
    {
        $results = $checks->run([
            'app_key' => $this->generateKey(...),
            'migrations' => $this->migrate(...),
            'storage_link' => $this->linkStorage(...),
            ...($this->canAsk() || $this->hasAdministratorOptions() ? ['administrator' => $this->createAdministrator(...)] : []),
        ]);

        $migrated = array_any($results, fn (Check $check): bool => $check->name === 'migrations' && $check->status === 'ok');

        return $this->report([
            ...$results,
            $this->setting('site_name', $this->option('site-name') !== null, $migrated, $this->saveSiteName(...)),
            $this->setting('registration', $this->option('close-registration'), $migrated, $this->closeRegistration(...)),
            $this->setting('starter', $this->wantsStarter($migrated), $migrated, $this->createStarter(...)),
        ]);
    }

    private function canAsk(): bool
    {
        return $this->input->isInteractive()
            && ! $this->option('json')
            && ! $this->option('password-stdin')
            && (stream_isatty(STDIN) || app()->runningUnitTests());
    }

    private function hasAdministratorOptions(): bool
    {
        return $this->option('password-stdin')
            || array_any(['email', 'name', 'password'], fn (string $option): bool => $this->option($option) !== null);
    }

    private function generateKey(): string
    {
        // A key that does not work is never replaced: data may be encrypted with the one it was meant to be.
        if (filled(config('app.key'))) {
            throw new RuntimeException('APP_KEY is set, but it is not valid.');
        }

        if (! is_file(app()->environmentFilePath())) {
            throw new RuntimeException('APP_KEY is not set, and there is no .env file to write it to.');
        }

        $this->callSilently('key:generate', ['--force' => true]);

        return 'Generated APP_KEY in .env.';
    }

    private function migrate(): string
    {
        $this->callSilently('migrate', ['--force' => true]);

        return 'Ran the migrations.';
    }

    private function linkStorage(): string
    {
        // Forced to replace a link that leads elsewhere. It never removes a real directory.
        $this->callSilently('storage:link', ['--force' => true]);

        return 'Linked public/storage to the uploaded files.';
    }

    private function createAdministrator(): string
    {
        $email = $this->option('email');
        $name = $this->option('name');
        $password = $this->option('password-stdin') ? $this->readPassword() : $this->option('password');

        if ($this->canAsk()) {
            $email ??= text('Email address of the administrator', required: true, validate: ['email' => $this->emailRules()]);
            $name ??= text('Name of the administrator', required: true, validate: ['name' => $this->nameRules()]);

            if ($password === null) {
                $password = password('Password', required: true, validate: ['password' => [Password::default()]]);
                password('Password again', required: true, validate: fn (string $again): ?string => $again === $password ? null : 'The passwords are not the same.');
            }
        }

        $user = DB::transaction(function () use ($email, $name, $password) {
            $user = (new CreateNewUser)->create([
                'name' => trim((string) $name),
                // The sign-in form looks for the address in lowercase.
                'email' => Str::lower(trim((string) $email)),
                'password' => (string) $password,
                'password_confirmation' => (string) $password,
            ]);

            $user->makeAdministrator();

            return $user;
        });

        return "Created the administrator $user->email.";
    }

    private function readPassword(): string
    {
        $stream = ($this->input instanceof StreamableInputInterface ? $this->input->getStream() : null) ?? STDIN;

        // It would be shown while it is typed.
        if (stream_isatty($stream)) {
            throw new RuntimeException('--password-stdin reads a file or a pipe. In a terminal leave it out: the command asks for the password.');
        }

        // Without the end of line that echo and most editors add.
        return rtrim((string) stream_get_contents($stream), "\r\n");
    }

    /**
     * @param  Closure(): Check  $save
     */
    private function setting(string $name, bool $asked, bool $migrated, Closure $save): Check
    {
        return match (true) {
            ! $asked => new Check($name, 'skipped', 'Not asked for.'),
            ! $migrated => new Check($name, 'skipped', 'Needs "migrations", which did not pass.'),
            default => $save(),
        };
    }

    private function saveSiteName(): Check
    {
        $name = trim((string) $this->option('site-name'));
        $validator = Validator::make(['name' => $name], ['name' => Site::rules()['name']]);

        if ($validator->fails()) {
            return new Check('site_name', 'failed', implode(' ', $validator->errors()->all()), 'Run the command again with another --site-name.');
        }

        Site::current()->save(['name' => $name]);

        return new Check('site_name', 'ok', "The name of the site is \"$name\".");
    }

    private function closeRegistration(): Check
    {
        Setting::write(Setting::REGISTRATION_OPEN, false);

        return new Check('registration', 'ok', 'Registration is closed.');
    }

    private function wantsStarter(bool $migrated): bool
    {
        return $this->option('starter')
            || ($migrated && $this->canAsk() && ! Page::query()->exists() && confirm('Create a starter site: a header, a footer and three draft pages?'));
    }

    private function createStarter(): Check
    {
        // Not a failure: the same command can run again.
        if (Page::query()->exists()) {
            return new Check('starter', 'skipped', 'The site already has pages.');
        }

        ['created' => $created, 'violations' => $violations] = app(StarterSite::class)->create();

        return $violations === []
            ? new Check('starter', 'ok', 'Created '.implode(', ', $created).'. The pages are drafts: replace their text, then publish them.')
            : new Check('starter', 'failed', implode(' ', array_map(fn (Violation $violation): string => "$violation->file: $violation->message", $violations)), 'Run "php artisan narvi:starter --dry-run --json" to see each problem.');
    }
}
