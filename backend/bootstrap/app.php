<?php

use App\Enums\ActivityAction;
use App\Enums\ActivityOutcome;
use App\Http\Middleware\SecurityHeaders;
use App\Services\ActivityLogRecorder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->api(prepend: [
            EnsureFrontendRequestsAreStateful::class,
        ]);

        // Add security headers to all responses
        $middleware->append(SecurityHeaders::class);

        // Rate limiting for API routes
        $middleware->throttleApi();

        $middleware->alias([
            'verified' => EnsureEmailIsVerified::class,
        ]);

        // Exclude API routes from CSRF verification
        $middleware->validateCsrfTokens(except: [
            'api/*',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Records every HTTP 403 caused by a denied authorization
        // check — both the `$this->authorize(...)` controller path
        // and the `can:admin`/`can:trainer` route middleware throw
        // this exact exception class (see
        // openspec/changes/add-activity-log-infrastructure/design.md
        // Decision D3). `report()` is a pure side-effect hook: it
        // does not change the resulting HTTP response, which stays
        // the usual 403 Laravel already produces for this exception.
        //
        // AuthorizationException is in Laravel's internal "don't
        // report" list by default (Handler::$internalDontReport) —
        // without stopIgnoring(), our report() callback below would
        // never run at all. `->stop()` then prevents the exception
        // from *also* falling through to the default log channel
        // after our callback ran, preserving today's "no log noise
        // for every regular 403" behaviour outside of `activity_logs`.
        $exceptions->stopIgnoring(AuthorizationException::class);

        $exceptions->report(function (AuthorizationException $e) {
            app(ActivityLogRecorder::class)->recordSecurityEvent(
                ActivityAction::AuthorizationDenied,
                ActivityOutcome::Failure,
                request(),
            );
        })->stop();
    })->create();
