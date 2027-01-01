<?php

declare(strict_types=1);

use App\Http\Controllers\AnamnesisResponseController;
use App\Http\Controllers\AnamnesisTemplateController;
use App\Http\Controllers\Api\ActivityLogController;
use App\Http\Controllers\Api\AnnouncementController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BookingController;
use App\Http\Controllers\Api\ContactController;
use App\Http\Controllers\Api\CourseController;
use App\Http\Controllers\Api\CourseRunController;
use App\Http\Controllers\Api\CreditPackageController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\CustomerCreditController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DogAttachmentController;
use App\Http\Controllers\Api\DogController;
use App\Http\Controllers\Api\DogDeletionRequestController;
use App\Http\Controllers\Api\DogRegistrationRequestController;
use App\Http\Controllers\Api\InvoiceCleanupController;
use App\Http\Controllers\Api\InvoiceController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\PricingItemController;
use App\Http\Controllers\Api\TrainerController;
use App\Http\Controllers\Api\TrainingAttachmentController;
use App\Http\Controllers\Api\TrainingSessionController;
use App\Http\Controllers\Api\VaccinationController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\TrainingLogController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

// Public routes with rate limiting
Route::prefix('v1')->middleware('throttle:login')->group(function () {
    // Authentication routes - stricter rate limits
    Route::post('/auth/login', [AuthController::class, 'login']);
    Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword']);
    Route::post('/auth/reset-password', [AuthController::class, 'resetPassword']);
});

// Public contact form (rate limited: 3 per 5 minutes per IP)
Route::prefix('v1')->middleware('throttle:contact')->group(function () {
    Route::post('/contact', [ContactController::class, 'send']);
});

// Public pricing route (no auth required)
Route::prefix('v1')->group(function () {
    Route::get('/pricing-items', [PricingItemController::class, 'publicIndex']);
});

// Public announcements route (no auth required)
Route::prefix('v1')->group(function () {
    Route::get('/announcements', [AnnouncementController::class, 'publicIndex']);
});

// Public course detail route (no auth required, rate limited)
Route::prefix('v1')->middleware('throttle:60,1')->group(function () {
    Route::get('/public/courses/{course}', [CourseController::class, 'publicShow']);
    // Public course runs (also accessible without auth)
    Route::get('/public/courses/{course}/runs', [CourseRunController::class, 'index']);
});

// PayPal webhook - separate without rate limiting (PayPal needs reliable access)
Route::prefix('v1')->group(function () {
    Route::post('/payments/paypal/webhook', [PaymentController::class, 'handleWebhook']);
});

// Protected routes
Route::prefix('v1')->middleware('auth:sanctum')->group(function () {
    // Authentication routes
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/auth/user', [AuthController::class, 'user']);
    Route::post('/auth/resend-verification', [AuthController::class, 'resendVerification']);

    // User registration (Admins and Trainers only) - Authorization handled in RegisterRequest
    Route::post('/auth/register', [AuthController::class, 'register']);

    // Pricing Item Options (Admin + Trainer) - flat list for select boxes,
    // e.g. when creating an invoice item. Same pattern as /trainers/options.
    Route::middleware('can:trainer')->get('/pricing-items/options', [PricingItemController::class, 'options'])
        ->name('pricing-items.options');

    // Admin only routes
    Route::middleware('can:admin')->group(function () {
        // Admin specific routes can go here
        Route::prefix('admin')->group(function () {
            Route::get('/pricing-items', [PricingItemController::class, 'index']);
            Route::post('/pricing-items', [PricingItemController::class, 'store']);
            Route::put('/pricing-items/{pricingItem}', [PricingItemController::class, 'update']);
            Route::delete('/pricing-items/{pricingItem}', [PricingItemController::class, 'destroy']);
        });
    });

    // Dashboard
    Route::get('/dashboard', [DashboardController::class, 'index']);

    // Customer Management
    Route::get('/customers/profile', [CustomerController::class, 'profile']);
    Route::apiResource('customers', CustomerController::class);
    Route::get('/customers/{customer}/dogs', [CustomerController::class, 'dogs']);
    Route::get('/customers/{customer}/bookings', [CustomerController::class, 'bookings']);
    Route::get('/customers/{customer}/invoices', [CustomerController::class, 'invoices']);
    Route::get('/customers/{customer}/credits', [CustomerController::class, 'credits']);

    // Dog Management
    Route::apiResource('dogs', DogController::class);
    Route::get('/dogs/{dog}/vaccinations', [DogController::class, 'vaccinations']);
    Route::get('/dogs/{dog}/training-logs', [DogController::class, 'trainingLogs']);
    Route::get('/dogs/{dog}/bookings', [DogController::class, 'bookings']);
    // Team overview (Admin + Trainer only) - aggregated read-only view of
    // owner/dog master data, anamnesis, bookings, training logs and courses.
    // Customers get HTTP 403 here, even for their own dog (stricter than
    // DogPolicy::view()); see design.md "Entscheidung 2" for the rationale.
    Route::middleware('can:trainer')->get('/dogs/{dog}/overview', [DogController::class, 'overview'])
        ->name('dogs.overview');
    Route::post('/dogs/{dog}/request-deletion', [DogController::class, 'requestDeletion']);
    Route::post('/dogs/{dog}/upload-image', [DogController::class, 'uploadImage']);

    // Dog Attachment Management (media attached to a dog, independent of
    // any single training session) — Admin + Trainer only, same gate as
    // the team overview above.
    Route::middleware('can:trainer')->group(function () {
        Route::post('/dogs/{dog}/attachments', [DogAttachmentController::class, 'store']);
        Route::delete('/dog-attachments/{dogAttachment}', [DogAttachmentController::class, 'destroy']);
        Route::get('/dog-attachments/{dogAttachment}/download', [DogAttachmentController::class, 'download'])
            ->name('dog-attachments.download');
    });

    // Dog Registration Requests
    Route::apiResource('dog-registration-requests', DogRegistrationRequestController::class)->only(['index', 'store', 'show']);
    Route::post('/dog-registration-requests/{dogRegistrationRequest}/approve', [DogRegistrationRequestController::class, 'approve']);
    Route::post('/dog-registration-requests/{dogRegistrationRequest}/reject', [DogRegistrationRequestController::class, 'reject']);

    // Dog Deletion Requests (admin only actions)
    Route::post('/dog-deletion-requests/{dogDeletionRequest}/approve', [DogDeletionRequestController::class, 'approve']);
    Route::post('/dog-deletion-requests/{dogDeletionRequest}/reject', [DogDeletionRequestController::class, 'reject']);

    // Training Session Management
    Route::get('/training-sessions', [TrainingSessionController::class, 'index']);
    Route::get('/training-sessions/{trainingSession}', [TrainingSessionController::class, 'show']);
    Route::get('/training-sessions/{trainingSession}/bookings', [TrainingSessionController::class, 'bookings']);
    Route::get('/training-sessions/{trainingSession}/availability', [TrainingSessionController::class, 'availability']);

    // Booking Management
    Route::apiResource('bookings', BookingController::class);
    Route::post('/bookings/{booking}/cancel', [BookingController::class, 'cancel']);
    Route::post('/bookings/{booking}/confirm', [BookingController::class, 'confirm']);
    Route::post('/bookings/{booking}/approve-cancellation', [BookingController::class, 'approveCancellation']);

    // Course Management
    Route::apiResource('courses', CourseController::class);
    Route::get('/courses/{course}/sessions', [CourseController::class, 'sessions']);
    Route::post('/courses/{course}/sessions', [CourseController::class, 'storeSession']);
    Route::put('/courses/{course}/sessions/{session}', [CourseController::class, 'updateSession']);
    Route::delete('/courses/{course}/sessions/{session}', [CourseController::class, 'destroySession']);
    Route::get('/courses/{course}/participants', [CourseController::class, 'participants']);

    // Course Run Management
    Route::get('/courses/{course}/runs', [CourseRunController::class, 'index']);
    Route::post('/courses/{course}/runs', [CourseRunController::class, 'store']);
    Route::post('/course-runs/{courseRun}/book', [CourseRunController::class, 'book']);

    // Anamnesis Template Management
    Route::apiResource('anamnesis-templates', AnamnesisTemplateController::class);
    Route::post('/anamnesis-templates/import', [AnamnesisTemplateController::class, 'import']);
    Route::get('/anamnesis-templates/{anamnesisTemplate}/questions', [AnamnesisTemplateController::class, 'questions']);
    Route::put('/anamnesis-templates/{anamnesisTemplate}/shares', [AnamnesisTemplateController::class, 'syncShares']);

    // Anamnesis Response Management
    Route::apiResource('anamnesis-responses', AnamnesisResponseController::class);
    Route::get('/anamnesis-responses/{anamnesisResponse}/pdf', [AnamnesisResponseController::class, 'downloadPdf']);
    Route::post('/anamnesis-responses/{anamnesisResponse}/complete', [AnamnesisResponseController::class, 'complete']);

    // Training Log Management
    Route::apiResource('training-logs', TrainingLogController::class);

    // Training Attachment Management
    Route::apiResource('training-attachments', TrainingAttachmentController::class)->except(['update']);
    Route::get('/training-attachments/{trainingAttachment}/download', [TrainingAttachmentController::class, 'download'])->name('training-attachments.download');

    // Vaccination Management
    Route::apiResource('vaccinations', VaccinationController::class);
    Route::get('/vaccinations/upcoming/list', [VaccinationController::class, 'upcoming']);
    Route::get('/vaccinations/overdue/list', [VaccinationController::class, 'overdue']);

    // Credit Package Management
    Route::apiResource('credit-packages', CreditPackageController::class);
    Route::get('/credit-packages/available/list', [CreditPackageController::class, 'available']);

    // Customer Credit Management
    Route::apiResource('customer-credits', CustomerCreditController::class);
    Route::post('/customer-credits/{customerCredit}/use', [CustomerCreditController::class, 'useCredit']);
    Route::get('/customer-credits/active/list', [CustomerCreditController::class, 'active']);

    // Invoice Management
    Route::apiResource('invoices', InvoiceController::class);
    Route::get('/invoices/{invoice}/pdf', [InvoiceController::class, 'downloadPdf']);
    Route::post('/invoices/{invoice}/finalize', [InvoiceController::class, 'finalize']);
    Route::post('/invoices/{invoice}/cancel', [InvoiceController::class, 'cancel']);
    Route::post('/invoices/{invoice}/send-email', [InvoiceController::class, 'sendEmail']);
    Route::post('/invoices/{invoice}/remind', [InvoiceController::class, 'remind']);
    Route::get('/invoices/overdue/list', [InvoiceController::class, 'overdue']);

    // PayPal Integration
    Route::post('/payments/paypal/create-order', [PaymentController::class, 'createPayPalOrder']);
    Route::post('/payments/paypal/capture-order', [PaymentController::class, 'capturePayPalOrder']);
    // Payment Management
    Route::apiResource('payments', PaymentController::class);
    Route::post('/payments/{payment}/mark-completed', [PaymentController::class, 'markAsCompleted']);

    // Trainer Options (Admin + Trainer) - reduced fields for select boxes.
    // Must be registered before the apiResource below, otherwise Laravel
    // would match "options" as the {trainer} wildcard of the show route
    // (same pattern as /customers/profile vs. apiResource('customers', ...)).
    Route::middleware('can:trainer')->get('/trainers/options', [TrainerController::class, 'options'])
        ->name('trainers.options');

    // Trainer Management (Admin only)
    Route::middleware('can:admin')->group(function () {
        Route::apiResource('trainers', TrainerController::class);
    });

    // Invoice-relevant Settings (Admin + Trainer) - reduced fields needed to
    // render a correct invoice preview (small business flag, bank details,
    // payment term). Must be registered before the admin-only /settings
    // block below for routing clarity (same registration-order convention
    // as /trainers/options above).
    Route::middleware('can:trainer')->get('/settings/invoice-relevant', [SettingsController::class, 'invoiceRelevant'])
        ->name('settings.invoice-relevant');

    // Settings Management (Admin only)
    Route::middleware('can:admin')->group(function () {
        Route::get('/settings', [SettingsController::class, 'index']);
        Route::put('/settings', [SettingsController::class, 'update']);
    });

    // Announcement Management (Admin only)
    Route::middleware('can:admin')->group(function () {
        Route::get('/admin/announcements', [AnnouncementController::class, 'index']);
        Route::post('/admin/announcements', [AnnouncementController::class, 'store']);
        Route::put('/admin/announcements/{announcement}', [AnnouncementController::class, 'update']);
        Route::delete('/admin/announcements/{announcement}', [AnnouncementController::class, 'destroy']);
    });

    // Invoice Cleanup (Admin only) - permanent hard-delete of non-draft
    // test invoices with mandatory, audited justification. Always
    // active, no config flag (see design.md Entscheidung 4).
    Route::middleware('can:admin')->group(function () {
        Route::get('/admin/invoices/cleanup-candidates', [InvoiceCleanupController::class, 'index']);
        Route::delete('/admin/invoices/{invoice}/cleanup', [InvoiceCleanupController::class, 'destroy']);
    });

    // Activity Log (Admin only) - read-only access to the audit trail
    // recorded by ActivityLogRecorder/ActivityLogObserver.
    Route::middleware('can:admin')->group(function () {
        Route::get('/admin/activity-logs', [ActivityLogController::class, 'index']);
        Route::get('/admin/activity-logs/filter-options', [ActivityLogController::class, 'filterOptions']);
    });
});
