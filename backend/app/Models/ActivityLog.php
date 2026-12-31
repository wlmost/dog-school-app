<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ActivityAction;
use App\Enums\ActivityOutcome;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * ActivityLog Model
 *
 * Generic audit-trail entry for a write operation or a security-relevant
 * event (login, logout, authorization denial). See
 * `openspec/changes/add-activity-log-infrastructure/design.md` Decision
 * D5 for the full schema rationale. `App\Services\ActivityLogRecorder`
 * is the only intended write path into this table — model instances
 * are otherwise read-only audit data.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string|null $actor_label
 * @property ActivityAction $action
 * @property ActivityOutcome $outcome
 * @property string|null $subject_type
 * @property int|null $subject_id
 * @property array<string, mixed>|null $changes
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property string|null $route
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $user
 * @property-read Model|null $subject
 */
class ActivityLog extends Model
{
    use HasFactory;
    use Prunable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'actor_label',
        'action',
        'outcome',
        'subject_type',
        'subject_id',
        'changes',
        'ip_address',
        'user_agent',
        'route',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'changes' => 'array',
            'action' => ActivityAction::class,
            'outcome' => ActivityOutcome::class,
        ];
    }

    /**
     * The user who performed the action, if an authenticated user was
     * involved (nullable: unknown login attempts have none, and the
     * referenced user may later be deleted — see `nullOnDelete()` on
     * the migration).
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The model instance the action was performed against, if any
     * (absent for security events like login/logout/403).
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Pruning query for Laravel's `model:prune` command (see
     * `design.md` Decision D6). Retention window is configurable via
     * `activitylog.retention_days` (`ACTIVITY_LOG_RETENTION_DAYS` env).
     */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<=', now()->subDays((int) config('activitylog.retention_days')));
    }
}
