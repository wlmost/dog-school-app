<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Observed Models
    |--------------------------------------------------------------------------
    |
    | Eloquent model class names observed by `App\Observers\ActivityLogObserver`
    | (registered in a loop in `AppServiceProvider::boot()`, see
    | `openspec/changes/add-activity-log-infrastructure/design.md`
    | Decision D1). Intentionally empty in this change — instrumenting
    | actual domain models (Customer, Dog, Course, Invoice, ...) is
    | Change 2 (`instrument-domain-activity-log`), which only needs to
    | add a class name here, no further code change.
    |
    */

    'observed_models' => [
        // Absichtlich leer in add-activity-log-infrastructure.
    ],

    /*
    |--------------------------------------------------------------------------
    | Redacted Attributes
    |--------------------------------------------------------------------------
    |
    | Attribute keys whose values are replaced with the placeholder
    | '[REDACTED]' before being written to `activity_logs.changes` (see
    | `App\Services\ActivityLogRecorder::redact()`). The key itself
    | stays visible — it is traceable *that* e.g. a password changed,
    | not *how*.
    |
    */

    'redacted_attributes' => ['password', 'remember_token'],

    /*
    |--------------------------------------------------------------------------
    | Retention
    |--------------------------------------------------------------------------
    |
    | Number of days an `activity_logs` entry is kept before
    | `App\Models\ActivityLog::prunable()` marks it for deletion via the
    | `model:prune` scheduler entry in `routes/console.php`.
    |
    */

    'retention_days' => (int) env('ACTIVITY_LOG_RETENTION_DAYS', 730),
];
