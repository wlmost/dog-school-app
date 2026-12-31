<?php

declare(strict_types=1);

namespace App\Providers;

use App\Observers\ActivityLogObserver;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Configure rate limiting for API routes
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        // Configure rate limiting for login attempts
        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(5)->by($request->ip());
        });

        // Configure rate limiting for public contact form (3 submissions per 5 minutes per IP)
        RateLimiter::for('contact', function (Request $request) {
            return Limit::perMinutes(5, 3)->by($request->ip());
        });

        // Set password validation rules
        Password::defaults(function () {
            return Password::min(8)
                ->letters()
                ->mixedCase()
                ->numbers()
                ->symbols();
        });

        // Define gates for role-based access control
        Gate::define('admin', function ($user) {
            return $user->isAdmin();
        });

        Gate::define('trainer', function ($user) {
            return $user->isTrainer() || $user->isAdmin();
        });

        Gate::define('customer', function ($user) {
            return $user->isCustomer() || $user->isTrainer() || $user->isAdmin();
        });

        // Register ActivityLogObserver for every model listed in
        // config('activitylog.observed_models') (see
        // openspec/changes/add-activity-log-infrastructure/design.md
        // Decision D1). The list is intentionally empty for now —
        // instrumenting actual domain models is a later change.
        foreach (config('activitylog.observed_models', []) as $modelClass) {
            $modelClass::observe(ActivityLogObserver::class);
        }

        // Event listeners are intentionally NOT registered here via
        // Event::listen(): Laravel's automatic event discovery already
        // registers any Listener::handle() method typed against an Event
        // class (see `php artisan event:list`). Registering them here too
        // caused every event (InvoiceWasSent, BookingCreated,
        // UserRegistered) to be handled twice, sending duplicate emails —
        // see the archived `add-invoice-send-flow` and
        // `fix-duplicate-event-listener-registration` changes.
    }
}
