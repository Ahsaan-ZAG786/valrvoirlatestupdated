<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(\App\Http\Middleware\PrivateResponse::class);
        if (env("VALEVOIR_CONTAINER")) {
            $middleware->trustHosts(at: fn () => ["^".preg_quote(parse_url(config("app.url"), PHP_URL_HOST))."$"], subdomains: false);
        }
        if (env('TRUSTED_PROXIES')) {
            $middleware->trustProxies(at: explode(',', env('TRUSTED_PROXIES')), headers: Request::HEADER_X_FORWARDED_PROTO | Request::HEADER_X_FORWARDED_FOR);
        }

        $middleware->validateCsrfTokens(except: [
            'api/store/*',
            'api/webhooks/*',
        ]);

        $middleware->redirectGuestsTo(fn (Request $request) => '/login');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
