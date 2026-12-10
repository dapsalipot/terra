<?php

use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsureUserIsHost;
use App\Http\Middleware\TrackVisit;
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
        // Behind a load balancer or reverse proxy that ends TLS: trust its client address, scheme and port, so uploads work over https and
        // per-address limits count visitors, not the proxy. X-Forwarded-Host is deliberately not trusted (see docs/DEPLOY.md). '*' is for
        // when only the proxy can reach the app; list its addresses instead if they are fixed.
        $middleware->trustProxies(at: '*', headers: Request::HEADER_X_FORWARDED_AWS_ELB);

        $middleware->web(append: [TrackVisit::class]);

        $middleware->alias([
            'host' => EnsureUserIsHost::class,
            'admin' => EnsureAdmin::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
