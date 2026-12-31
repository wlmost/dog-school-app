<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ActivityAction;
use App\Enums\ActivityOutcome;
use App\Models\ActivityLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * ActivityLogRecorder
 *
 * Single point of entry for writing into the `activity_logs` table
 * (see `openspec/changes/add-activity-log-infrastructure/design.md`
 * Decision D1). Two public entry points:
 *
 * - {@see self::recordModelChange()} for a successful Eloquent model
 *   event (create/update/delete/restore/forceDelete), called from
 *   `App\Observers\ActivityLogObserver`.
 * - {@see self::recordSecurityEvent()} for a security-relevant event
 *   without an underlying model — login, failed login, logout,
 *   authorization denial.
 *
 * Both methods run **synchronously** and swallow their own write
 * failures (see `design.md` Decision D4): a broken activity-log write
 * must never fail the actual application operation it is attached to.
 * A write failure is reported via the normal `Log` facade instead of
 * being rethrown.
 */
class ActivityLogRecorder
{
    /**
     * Records a successful create/update/delete/restore/forceDelete
     * on an Eloquent model. `$changes` is redacted (see
     * {@see self::redact()}) before being persisted.
     *
     * @param  array<string, mixed>  $changes
     */
    public function recordModelChange(Model $model, ActivityAction $action, array $changes = []): void
    {
        $user = Auth::user();
        $request = $this->currentRequest();

        $this->write([
            'user_id' => $user ? (int) $user->getAuthIdentifier() : null,
            'actor_label' => $user?->email,
            'action' => $action,
            'outcome' => ActivityOutcome::Success,
            'subject_type' => $model->getMorphClass(),
            'subject_id' => $model->getKey(),
            'changes' => $this->redact($changes),
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
            'route' => $request?->path(),
        ]);
    }

    /**
     * Records a security-relevant event that has no underlying
     * Eloquent model: login, failed login, logout, authorization
     * denial. `$userIdOverride`/`$actorLabelOverride` cover the failed
     * login case, where no authenticated user exists yet but an
     * attempted identity (e.g. the submitted email) is known.
     */
    public function recordSecurityEvent(
        ActivityAction $action,
        ActivityOutcome $outcome,
        ?Request $request = null,
        ?int $userIdOverride = null,
        ?string $actorLabelOverride = null,
    ): void {
        $user = Auth::user();

        $this->write([
            'user_id' => $userIdOverride ?? ($user ? (int) $user->getAuthIdentifier() : null),
            'actor_label' => $actorLabelOverride ?? $user?->email,
            'action' => $action,
            'outcome' => $outcome,
            'subject_type' => null,
            'subject_id' => null,
            'changes' => null,
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
            'route' => $request?->path(),
        ]);
    }

    /**
     * Replaces the value of every attribute key configured in
     * `activitylog.redacted_attributes` with the fixed placeholder
     * `'[REDACTED]'`. The key itself stays visible — it is traceable
     * *that* e.g. a password changed, not *how*.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function redact(array $attributes): array
    {
        foreach (config('activitylog.redacted_attributes', []) as $redactedKey) {
            if (array_key_exists($redactedKey, $attributes)) {
                $attributes[$redactedKey] = '[REDACTED]';
            }
        }

        return $attributes;
    }

    /**
     * Persists the given attributes as a new `ActivityLog` entry.
     * Never throws — a failure is logged via `Log::error()` and
     * otherwise swallowed (see `design.md` Decision D4).
     *
     * @param  array<string, mixed>  $attributes
     */
    private function write(array $attributes): void
    {
        try {
            ActivityLog::create($attributes);
        } catch (Throwable $e) {
            Log::error('Activity-Log-Eintrag konnte nicht geschrieben werden', [
                'exception' => $e->getMessage(),
                'action' => $attributes['action'] ?? null,
            ]);
        }
    }

    /**
     * Resolves the current HTTP request, if one exists in the current
     * context. Returns `null` outside of an HTTP request/response
     * cycle (e.g. Tinker, seeders, queued jobs without a bound
     * request).
     */
    private function currentRequest(): ?Request
    {
        return app()->bound('request') ? app('request') : null;
    }
}
