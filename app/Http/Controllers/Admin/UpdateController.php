<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\RequirePasswordForUpdate;
use App\Installation\Check;
use App\Models\Setting;
use App\Models\User;
use App\StoredText;
use App\Updates\Index;
use App\Updates\Installation;
use App\Updates\Preflight;
use App\Updates\Status;
use App\Updates\Updater;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * The updates of Narvi in the panel. Nothing here replaces code: the button leaves a request, which the scheduler runs.
 *
 * @phpstan-import-type Release from Index
 * @phpstan-import-type Result from Updater
 */
class UpdateController extends Controller
{
    /** The checks that a person can answer with a yes. */
    private const array CONSENTS = ['changes', 'database_copy'];

    /** How many changed files the screen names. */
    private const int FILES = 100;

    /** How long the end of an update is news. */
    private const int NEWS_MINUTES = 10;

    public function __construct(
        private readonly Installation $site,
        private readonly Index $index,
        private readonly Status $status,
    ) {}

    public function index(Preflight $preflight): Response
    {
        $mode = $this->site->mode();
        $check = $this->index->lastCheck();
        $runs = $this->status->runs();
        $choices = $mode === 'on' ? $this->choices() : [];

        return Inertia::render('admin/updates', [
            'installed' => $this->site->version,
            'fromArchive' => $this->site->fromArchive,
            'mode' => $mode,
            'root' => $this->site->root,
            'releases' => $mode === 'off' ? [] : $this->index->news($this->site->version),
            'choices' => array_column($choices, 'version'),
            'checkedAt' => $check['checked_at'],
            'checkError' => $mode === 'off' ? null : StoredText::inPanel($check['error']),
            'isStale' => $check['checked_at'] !== null && now()->subWeek()->isAfter($check['checked_at']),
            'hasScheduler' => $this->status->hasScheduler(),
            'open' => $this->status->open(),
            'steps' => Updater::STEPS,
            'outcome' => $this->outcome($runs),
            'runs' => array_map(fn (array $run): array => [
                'id' => $run['run'],
                ...array_intersect_key($run, array_flip(['state', 'from', 'to'])),
                'message' => StoredText::inPanel($run['message']),
                'finishedAt' => $run['finished_at'],
            ], $runs),
            'automatic' => Setting::automaticUpdates(),
            // Whether the last choice was lost, because the password came first.
            'wasInterrupted' => fn (Request $request): bool => (bool) $request->session()->pull(RequirePasswordForUpdate::INTERRUPTED, false),
            'sendsMail' => ! in_array(config('mail.default'), ['log', 'array'], true),
            // It reads every file of Narvi, and asks the database.
            'preflight' => Inertia::defer(fn (): array => $this->preflight($preflight, $choices)),
        ]);
    }

    /**
     * Ask the official source now, as the scheduler does once a day.
     */
    public function check(): RedirectResponse
    {
        abort_if($this->site->mode() === 'off', 404);

        try {
            $this->index->fetch();
            $newest = $this->index->newerThan($this->site->version)[0]['version'] ?? null;

            Inertia::flash('toast', ['type' => 'success', 'message' => $newest === null ? __('There is no newer release.') : __('Narvi :version is available.', ['version' => $newest])]);
        } catch (RuntimeException) {
            // The screen shows the reason, which stays until the next check.
        }

        return back();
    }

    /**
     * Leave the request that the scheduler takes within a minute.
     */
    public function store(Request $request, Preflight $preflight, Updater $updater): RedirectResponse
    {
        abort_unless($this->site->mode() === 'on', 404);

        /** @var array{version: string, changes?: string|null, without_copy?: bool} $validated */
        $validated = $request->validate([
            'version' => ['required', Rule::in(array_column($this->choices(), 'version'))],
            'changes' => ['nullable', 'string', 'size:64'],
            'without_copy' => ['boolean'],
        ], ['version.in' => __('This release cannot be installed on this site. Reload the page.')]);

        if (in_array($this->status->open()['state'] ?? null, ['waiting', 'running', 'stuck'], true)) {
            throw ValidationException::withMessages(['version' => __('Another update did not end yet. Reload the page.')]);
        }

        if (! $this->status->hasScheduler()) {
            throw ValidationException::withMessages(['version' => __('The scheduler does not run on this server, so nothing would start the update.')]);
        }

        $release = array_find($this->choices(), fn (array $release): bool => $release['version'] === $validated['version']) ?? abort(404);
        $changes = $validated['changes'] ?? null;
        $withoutCopy = (bool) ($validated['without_copy'] ?? false);
        $failed = array_filter($preflight->run($release, $changes ?? false, $withoutCopy), fn (Check $check): bool => $check->status === 'failed');

        if ($failed !== []) {
            throw ValidationException::withMessages(array_map(
                fn (Check $check): string => in_array($check->name, self::CONSENTS, true) ? __('Something changed since you opened the page. Reload it, then agree again.') : "$check->message $check->fix",
                array_column($failed, null, 'name'),
            ));
        }

        /** @var User $user */
        $user = $request->user();
        $updater->request($release['version'], $changes, $withoutCopy, $user->id);

        return redirect()->route('admin.updates.index');
    }

    public function automatic(Request $request): RedirectResponse
    {
        abort_unless($this->site->mode() === 'on', 404);

        Setting::write(Setting::AUTOMATIC_UPDATES, $request->validate(['level' => ['required', Rule::in(Setting::UPDATE_LEVELS)]])['level']);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Automatic updates saved.')]);

        return back();
    }

    /**
     * The log of an update, as plain text.
     */
    public function log(string $run): HttpResponse
    {
        $file = storage_path("updates/runs/$run/log.txt");

        abort_unless(is_file($file), 404);

        return response(File::get($file), headers: ['Content-Type' => 'text/plain; charset=utf-8', 'X-Content-Type-Options' => 'nosniff']);
    }

    /**
     * What the buttons offer: the newest release that can be installed over this version, and the newest fix of this version when
     * that is another one.
     *
     * @return list<Release>
     */
    private function choices(): array
    {
        $isReachable = fn (array $release): bool => version_compare($release['requires']['narvi'], $this->site->version, '<=');
        $newest = array_find($this->index->newerThan($this->site->version), $isReachable);
        $fix = array_find($this->index->automatic($this->site->version, 'fixes'), $isReachable);

        return array_values(array_filter([$newest, $fix === $newest ? null : $fix]));
    }

    /**
     * @param  list<Release>  $choices
     * @return array{stops: array<string, list<array{name: string, message: string, fix: string|null}>>, withoutCopy: array<string, string>, changes: array{total: int, consent: string, files: list<array{path: string, kind: string}>}|null}
     */
    private function preflight(Preflight $preflight, array $choices): array
    {
        if ($choices === []) {
            return ['stops' => [], 'withoutCopy' => [], 'changes' => null];
        }

        $lost = [];
        $stops = [];
        $withoutCopy = [];

        foreach ($choices as $release) {
            $failed = array_column(array_filter($preflight->run($release), fn (Check $check): bool => $check->status === 'failed'), null, 'name');

            if (isset($failed['changes'])) {
                $lost = $preflight->lost();
            }

            if (isset($failed['database_copy'])) {
                $withoutCopy[$release['version']] = $failed['database_copy']->message.' '.Preflight::copyFix();
            }

            $stops[$release['version']] = array_values(array_map(
                fn (Check $check): array => ['name' => $check->name, 'message' => $check->message, 'fix' => $check->fix],
                array_diff_key($failed, array_flip(self::CONSENTS)),
            ));
        }

        return [
            'stops' => $stops,
            'withoutCopy' => $withoutCopy,
            'changes' => $lost === [] ? null : [
                'total' => count($lost),
                'consent' => $preflight->fingerprint($lost),
                'files' => array_map(
                    fn (string $path): array => ['path' => $path, 'kind' => $lost[$path]],
                    array_slice(array_keys($lost), 0, self::FILES),
                ),
            ],
        ];
    }

    /**
     * The last update, while it is news or while it failed and the site is as it was before.
     *
     * @param  list<Result>  $runs
     * @return array{state: string, from: string, to: string, message: string, warnings: list<string>, id: string}|null
     */
    private function outcome(array $runs): ?array
    {
        $last = $this->status->failure()
            ?? ($runs !== [] && now()->subMinutes(self::NEWS_MINUTES)->isBefore($runs[0]['finished_at']) ? $runs[0] : null);

        // Somebody has gone back by hand since.
        $isUndone = $last !== null && $last['state'] === 'done' && $last['to'] !== $this->site->version;

        return $last === null || $isUndone ? null : [
            'id' => $last['run'],
            ...array_intersect_key($last, array_flip(['state', 'from', 'to'])),
            'message' => StoredText::inPanel($last['message']),
            'warnings' => array_map(StoredText::inPanel(...), $last['warnings']),
        ];
    }
}
