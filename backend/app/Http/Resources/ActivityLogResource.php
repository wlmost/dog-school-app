<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\ActivityLog;
use App\Services\ActivityLogRecorder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Activity Log Resource
 *
 * Transforms an {@see ActivityLog} entry into the JSON shape consumed by
 * the admin-only activity-log page (see
 * `openspec/changes/add-admin-activity-log-page/design.md`).
 *
 * `changes` is passed through unmodified: redaction already happened at
 * write time in {@see ActivityLogRecorder::redact()}, so a
 * second redaction step here would be redundant (design.md Entscheidung 2).
 *
 * @mixin ActivityLog
 */
class ActivityLogResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'createdAt' => $this->created_at?->toIso8601String(),
            'user' => $this->whenLoaded('user', fn () => $this->user === null ? null : [
                'id' => $this->user->id,
                'fullName' => $this->user->full_name,
                'email' => $this->user->email,
            ]),
            'actorLabel' => $this->actor_label,
            'action' => $this->action->value,
            'outcome' => $this->outcome->value,
            'subjectType' => $this->subject_type,
            'subjectLabel' => $this->subject_type ? class_basename($this->subject_type) : null,
            'subjectId' => $this->subject_id,
            'changes' => $this->changes,
            'ipAddress' => $this->ip_address,
            'userAgent' => $this->user_agent,
            'route' => $this->route,
        ];
    }
}
