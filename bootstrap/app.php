<?php

use App\Http\Middleware\EnsureAccountIsApproved;
use App\Http\Middleware\EnsureRegistrationIsOpen;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\PanelErrorPage;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Logs out every other session once the password hash changes.
        $middleware->authenticateSessions();

        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->alias(['approved' => EnsureAccountIsApproved::class]);

        $middleware->web(append: [
            EnsureRegistrationIsOpen::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*', 'mcp') || $request->expectsJson(),
        );

        // Not the sign-in page: it would replace the screen with what was typed. See http-errors.ts.
        $exceptions->render(fn (AuthenticationException $exception, Request $request): ?Response => $request->inertia() && ! $request->isMethod('GET') && ! $request->routeIs('logout')
            ? response('Your session has ended. Sign in again.', 401)
            : null);

        $exceptions->respond(fn (Response $response, Throwable $exception, Request $request): Response => PanelErrorPage::render($response, $request));
    })->create();
