<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\ClaimVerificationController;
use App\Http\Middleware\CheckRole;
use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Illuminate\Support\Facades\Cookie;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Ends the session of a deactivated user on their next request.
        $middleware->web(append: [EnsureUserIsActive::class]);

        $middleware->alias([
            'role' => CheckRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // A request that arrives after the session expired goes to the login
        // page with a plain explanation, not a bare redirect. The marker
        // cookie is set at sign-in and cleared at sign-out, so a visitor who
        // simply was never signed in sees nothing extra.
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->expectsJson() || ! $request->hasCookie(AuthenticatedSessionController::SIGNED_IN_MARKER)) {
                return null;
            }

            return redirect()->guest(route('login'))
                ->with('status', 'You were signed out due to inactivity. Please sign in again.')
                ->withCookie(Cookie::forget(AuthenticatedSessionController::SIGNED_IN_MARKER));
        });

        // An expired or tampered invite link must never show a raw
        // Laravel signature error — the lecturer clicking it has no way
        // to make sense of that. Scoped to invite.accept so it doesn't
        // change behaviour for any other signed route this app might add.
        $exceptions->render(function (InvalidSignatureException $e, Request $request) {
            if ($request->routeIs('invite.accept')) {
                return response()->view('auth.invite-unavailable', [], 403);
            }

            // The same neutral page as an unknown or draft claim.
            if ($request->routeIs('claims.verify')) {
                return ClaimVerificationController::neutral();
            }
        });
    })->create();
