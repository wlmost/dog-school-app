<?php

declare(strict_types=1);

use App\Enums\ActivityAction;
use App\Enums\ActivityOutcome;
use App\Models\ActivityLog;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);
uses()->group('api', 'activity-log');

it('erzeugt einen activity-log-eintrag wenn die can-admin-middleware eine anfrage ablehnt', function () {
    $trainer = User::factory()->trainer()->create();

    $response = $this->actingAs($trainer, 'sanctum')
        ->getJson('/api/v1/admin/announcements');

    $response->assertStatus(403);

    $this->assertDatabaseCount('activity_logs', 1);
    $this->assertDatabaseHas('activity_logs', [
        'action' => ActivityAction::AuthorizationDenied->value,
        'outcome' => ActivityOutcome::Failure->value,
        'user_id' => $trainer->id,
    ]);

    $entry = ActivityLog::query()->latest('id')->first();
    expect($entry->route)->toContain('admin/announcements');
});

it('erzeugt einen activity-log-eintrag wenn ein explizites this-authorize eine anfrage ablehnt', function () {
    $customer = User::factory()->customer()->create();
    $invoice = Invoice::factory()->create(['status' => 'draft']);

    $response = $this->actingAs($customer, 'sanctum')
        ->deleteJson("/api/v1/invoices/{$invoice->id}");

    $response->assertStatus(403);

    $this->assertDatabaseCount('activity_logs', 1);
    $this->assertDatabaseHas('activity_logs', [
        'action' => ActivityAction::AuthorizationDenied->value,
        'outcome' => ActivityOutcome::Failure->value,
        'user_id' => $customer->id,
    ]);
});

it('ändert die http-403-antwort selbst nicht', function () {
    $trainer = User::factory()->trainer()->create();

    $response = $this->actingAs($trainer, 'sanctum')
        ->getJson('/api/v1/admin/announcements');

    $response->assertStatus(403)
        ->assertJsonStructure(['message']);
});
