<?php

use App\Models\Booking;
use App\Models\Course;
use App\Models\CourseRun;
use App\Models\Customer;
use App\Models\Dog;
use App\Models\Invoice;
use App\Models\InvoiceDunning;
use App\Models\InvoiceItem;
use App\Models\Payment;
use App\Models\User;
use App\Models\Vaccination;

return [

    /*
    |--------------------------------------------------------------------------
    | Observed Models
    |--------------------------------------------------------------------------
    |
    | Eloquent model class names observed by `App\Observers\ActivityLogObserver`
    | (registered in a loop in `AppServiceProvider::boot()`, see
    | `openspec/changes/add-activity-log-infrastructure/design.md`
    | Decision D1). 11 of the 25 candidate domain models are observed as
    | of `instrument-core-activity-log`; the remaining models follow in
    | `instrument-remaining-activity-log` and only need to add a class
    | name here, no further code change.
    |
    */

    'observed_models' => [
        Booking::class,
        Course::class,
        CourseRun::class,
        Customer::class,
        Dog::class,
        Invoice::class,
        InvoiceDunning::class,
        InvoiceItem::class,
        Payment::class,
        User::class,
        Vaccination::class,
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

    'redacted_attributes' => ['password', 'remember_token', 'bank_iban', 'bank_bic'],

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
