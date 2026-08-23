<?php

use App\Http\Middleware\CheckRole;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\InvalidSignatureException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => CheckRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // An expired or tampered invite link must never show a raw
        // Laravel signature error — the lecturer clicking it has no way
        // to make sense of that. Scoped to invite.accept so it doesn't
        // change behaviour for any other signed route this app might add.
        $exceptions->render(function (InvalidSignatureException $e, Request $request) {
            if ($request->routeIs('invite.accept')) {
                return response()->view('auth.invite-unavailable', [], 403);
            }
        });
    })->create();
