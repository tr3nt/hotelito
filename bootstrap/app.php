<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ResolveHotelFromPublicApiKey;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            HandleInertiaRequests::class,
        ]);

        // Public webhooks of external services: they are protected by their own signature, not by a CSRF token.
        $middleware->validateCsrfTokens(except: ['webhooks/*']);

        // The public API limits requests per hotel, so the hotel must be known before the throttle runs.
        $middleware->prependToPriorityList(before: ThrottleRequests::class, prepend: ResolveHotelFromPublicApiKey::class);
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn (Request $request) => route($request->user()?->homeRoute() ?? 'app.dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Errors people can run into are shown with the Hotelito look (the `Error` page) instead of the framework's plain screen.
        // JSON requests (the floating assistant, APIs) keep their JSON errors. While developing, a 500 keeps the debug page.
        $exceptions->respond(function (Response $response, Throwable $exception, Request $request): Response {
            $status = $response->getStatusCode();
            $isDevelopmentError = $status === 500 && config('app.debug') && ! app()->environment('production');

            if (! in_array($status, [403, 404, 419, 500, 503], true) || $request->expectsJson() || $isDevelopmentError) {
                return $response;
            }

            return Inertia::render('Error', ['status' => $status])
                ->toResponse($request)
                ->setStatusCode($status);
        });
    })->create();
