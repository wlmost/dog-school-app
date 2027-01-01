<?php

use App\Models\AnamnesisAnswer;
use App\Models\AnamnesisQuestion;
use App\Models\AnamnesisResponse;
use App\Models\AnamnesisTemplate;
use App\Models\Announcement;
use App\Models\Booking;
use App\Models\Course;
use App\Models\CourseRun;
use App\Models\CreditPackage;
use App\Models\Customer;
use App\Models\CustomerCredit;
use App\Models\Dog;
use App\Models\DogAttachment;
use App\Models\DogDeletionRequest;
use App\Models\DogRegistrationRequest;
use App\Models\Invoice;
use App\Models\InvoiceDunning;
use App\Models\InvoiceItem;
use App\Models\Payment;
use App\Models\PricingItem;
use App\Models\TrainingAttachment;
use App\Models\TrainingLog;
use App\Models\TrainingSession;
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
    | Decision D1). All 25 candidate domain models are observed as of
    | `instrument-remaining-activity-log` (11 from
    | `instrument-core-activity-log`, followed by the remaining 14
    | appended alphabetically below). `App\Models\Setting` is
    | deliberately excluded — see
    | `openspec/changes/instrument-remaining-activity-log/design.md`,
    | "Bewusst ausgeschlossen: `Setting`".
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
        AnamnesisAnswer::class,
        AnamnesisQuestion::class,
        AnamnesisResponse::class,
        AnamnesisTemplate::class,
        Announcement::class,
        CreditPackage::class,
        CustomerCredit::class,
        DogAttachment::class,
        DogDeletionRequest::class,
        DogRegistrationRequest::class,
        PricingItem::class,
        TrainingAttachment::class,
        TrainingLog::class,
        TrainingSession::class,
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
