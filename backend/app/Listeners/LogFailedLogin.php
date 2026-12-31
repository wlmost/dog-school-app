<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Enums\ActivityAction;
use App\Enums\ActivityOutcome;
use App\Models\User;
use App\Services\ActivityLogRecorder;
use Illuminate\Auth\Events\Failed;

/**
 * LogFailedLogin
 *
 * Records a failed login attempt as an `ActivityLog` entry. `$event->user`
 * is `null` when the submitted email does not match any account — in
 * that case only the attempted email is recorded as `actor_label`.
 * `$event->credentials['password']` is **never** read or passed on
 * (see `design.md` Decision D2) — no password, hashed or plain, ever
 * reaches `activity_logs`.
 *
 * Registered exclusively via automatic event discovery, see
 * `App\Listeners\LogSuccessfulLogin` docblock for the rationale.
 * Deliberately **not** `ShouldQueue` (Decision D4).
 */
class LogFailedLogin
{
    public function __construct(private readonly ActivityLogRecorder $recorder) {}

    public function handle(Failed $event): void
    {
        $user = $event->user;
        $attemptedEmail = is_string($event->credentials['email'] ?? null) ? $event->credentials['email'] : null;

        $this->recorder->recordSecurityEvent(
            ActivityAction::Login,
            ActivityOutcome::Failure,
            request(),
            $user ? (int) $user->getAuthIdentifier() : null,
            $user instanceof User ? $user->email : $attemptedEmail,
        );
    }
}
