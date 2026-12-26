<?php

use App\Http\Middleware\EnsureAccountIsApproved;
use App\Http\Middleware\EnsureRegistrationIsOpen;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\LeaveSessionUnchanged;
use App\Http\Middleware\SetPanelLanguage;
use App\Http\PanelErrorPage;
use App\Measurement;
use App\Narvi;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Logs out every other session once the password hash changes.
        $middleware->authenticateSessions();

        $middleware->encryptCookies(except: ['appearance', 'sidebar_state', Measurement::CHOICE]);

        $middleware->alias(['approved' => EnsureAccountIsApproved::class]);

        $middleware->web(append: [
            SetPanelLanguage::class,
            LeaveSessionUnchanged::class.':prefetch',
            EnsureRegistrationIsOpen::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            // A proxy such as nginx answers 502 to headers over 4 KB, and each file of a screen adds about 100 bytes.
            AddLinkHeadersForPreloadedAssets::using(10),
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // A refused form is kept in the session, where a secret would be readable.
        $exceptions->dontFlash(['client_secret', 'secrets']);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*', 'mcp') || $request->expectsJson(),
        );

        // Not the sign-in page: it would replace the screen with what was typed. See http-errors.ts.
        $exceptions->render(fn (AuthenticationException $exception, Request $request): ?Response => $request->inertia() && ! $request->isMethod('GET') && ! $request->routeIs('logout')
            ? response('Your session has ended. Sign in again.', 401)
            : null);

        $exceptions->respond(fn (Response $response, Throwable $exception, Request $request): Response => PanelErrorPage::render($response, $request));
    })->create();

// The releases of a site installed from an archive share these. From the path alone, so that a release that is not the
// current one yet finds them too.
if (Narvi::fromArchive()) {
    $app->useEnvironmentPath(Narvi::root());
    $app->useStoragePath(Narvi::root().'/storage');
    $app->usePublicPath(Narvi::root().'/public');
}

return $app;
