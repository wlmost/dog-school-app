<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\ActivityAction;
use App\Enums\ActivityOutcome;
use App\Http\Controllers\Controller;
use App\Http\Resources\ActivityLogResource;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * Activity Log Controller
 *
 * Admin-only read access to the activity log (see
 * `openspec/changes/add-admin-activity-log-page/design.md`). Purely a
 * read path — no interaction with the write path (see
 * `App\Services\ActivityLogRecorder` / `App\Observers\ActivityLogObserver`).
 * Access is gated exclusively by the `can:admin` route middleware
 * (`routes/api.php`), not by a policy.
 */
class ActivityLogController extends Controller
{
    /**
     * List activity log entries, paginated and optionally filtered by
     * user, action, outcome, subject type and date range (design.md
     * Entscheidung 3).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'userId' => ['sometimes', 'integer'],
            'action' => ['sometimes', Rule::enum(ActivityAction::class)],
            'outcome' => ['sometimes', Rule::enum(ActivityOutcome::class)],
            'dateFrom' => ['sometimes', 'date'],
            'dateTo' => ['sometimes', 'date'],
        ]);

        $query = ActivityLog::query()->with('user');

        if ($request->has('userId')) {
            $query->where('user_id', $request->input('userId'));
        }

        if ($request->has('action')) {
            $query->where('action', $request->input('action'));
        }

        if ($request->has('outcome')) {
            $query->where('outcome', $request->input('outcome'));
        }

        if ($request->has('subjectType')) {
            $query->where('subject_type', $request->input('subjectType'));
        }

        if ($request->has('dateFrom')) {
            $query->whereDate('created_at', '>=', $request->input('dateFrom'));
        }

        if ($request->has('dateTo')) {
            $query->whereDate('created_at', '<=', $request->input('dateTo'));
        }

        return ActivityLogResource::collection(
            $query->orderBy('created_at', 'desc')
                ->paginate($request->input('perPage', 15))
        );
    }

    /**
     * List the users and subject types that actually occur in the
     * activity log, so the frontend filter dropdowns never show options
     * without any matching entries (design.md Entscheidung 4).
     */
    public function filterOptions(): JsonResponse
    {
        $userIds = ActivityLog::query()
            ->whereNotNull('user_id')
            ->distinct()
            ->pluck('user_id');

        $users = User::query()
            ->whereIn('id', $userIds)
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get()
            ->map(fn (User $user) => [
                'id' => $user->id,
                'fullName' => $user->full_name,
                'email' => $user->email,
            ])
            ->values();

        $subjectTypes = ActivityLog::query()
            ->whereNotNull('subject_type')
            ->distinct()
            ->orderBy('subject_type')
            ->pluck('subject_type')
            ->map(fn (string $subjectType) => [
                'value' => $subjectType,
                'label' => class_basename($subjectType),
            ])
            ->values();

        return response()->json([
            'users' => $users,
            'subjectTypes' => $subjectTypes,
        ]);
    }
}
