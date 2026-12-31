<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Enums\ActivityAction;
use App\Enums\ActivityOutcome;
use App\Models\User;
use App\Services\ActivityLogRecorder;
use Illuminate\Auth\Events\Login;

/**
 * LogSuccessfulLogin
 *
 * Records a successful login as an `ActivityLog` entry. Registered
 * exclusively via Laravel's automatic event discovery (typed `handle()`
 * parameter) — **no** `Event::listen()` call is added to
 * `AppServiceProvider`, see the comment there explaining why double
 * registration previously caused duplicate emails
 * (`fix-duplicate-event-listener-registration`).
 *
 * Deliberately **not** `ShouldQueue` (see
 * `openspec/changes/add-activity-log-infrastructure/design.md`
 * Decision D4): a security-relevant log entry must be visible
 * immediately, not delayed until a queue worker happens to run.
 */
class LogSuccessfulLogin
{
    public function __construct(private readonly ActivityLogRecorder $recorder) {}

    public function handle(Login $event): void
    {
        $user = $event->user;

        $this->recorder->recordSecurityEvent(
            ActivityAction::Login,
            ActivityOutcome::Success,
            request(),
            (int) $user->getAuthIdentifier(),
            $user instanceof User ? $user->email : null,
        );
    }
}
