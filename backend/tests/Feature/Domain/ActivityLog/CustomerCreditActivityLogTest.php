<?php

declare(strict_types=1);

use App\Enums\ActivityAction;
use App\Enums\ActivityOutcome;
use App\Models\ActivityLog;
use App\Models\CustomerCredit;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);
uses()->group('domain', 'customer-credit');

it('erzeugt genau einen activity-log-eintrag mit action created wenn ein customer-credit angelegt wird', function () {
    $customerCredit = CustomerCredit::factory()->active()->create();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => CustomerCredit::class,
        'subject_id' => $customerCredit->id,
        'action' => ActivityAction::Created->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', CustomerCredit::class)
        ->where('subject_id', $customerCredit->id)
        ->get();

    expect($entries)->toHaveCount(1);
});

it('erzeugt genau einen activity-log-eintrag mit action updated und nur den geänderten spalten wenn ein customer-credit geändert wird', function () {
    $customerCredit = CustomerCredit::factory()->active()->create(['remaining_credits' => 5]);

    $customerCredit->update(['remaining_credits' => 4]);

    $entries = ActivityLog::query()
        ->where('subject_type', CustomerCredit::class)
        ->where('subject_id', $customerCredit->id)
        ->where('action', ActivityAction::Updated->value)
        ->get();

    expect($entries)->toHaveCount(1);

    $changes = $entries->first()->changes;
    expect($changes)->toHaveKey('remaining_credits', 4);
    expect($changes)->not->toHaveKey('status');
});

it('erfasst im changes-feld alle gleichzeitig geänderten spalten wenn remaining_credits und status in einem update-aufruf geändert werden', function () {
    $customerCredit = CustomerCredit::factory()->active()->create([
        'total_credits' => 10,
        'remaining_credits' => 1,
        'status' => 'active',
    ]);

    $customerCredit->update(['remaining_credits' => 0, 'status' => 'used']);

    $entries = ActivityLog::query()
        ->where('subject_type', CustomerCredit::class)
        ->where('subject_id', $customerCredit->id)
        ->where('action', ActivityAction::Updated->value)
        ->get();

    expect($entries)->toHaveCount(1);

    $changes = $entries->first()->changes;
    expect($changes)->toHaveKey('remaining_credits', 0);
    expect($changes)->toHaveKey('status', 'used');
    expect($changes)->not->toHaveKey('total_credits');
});

it('erzeugt genau einen activity-log-eintrag mit action deleted wenn ein customer-credit gelöscht wird', function () {
    $customerCredit = CustomerCredit::factory()->active()->create();
    $customerCreditId = $customerCredit->id;

    $customerCredit->delete();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => CustomerCredit::class,
        'subject_id' => $customerCreditId,
        'action' => ActivityAction::Deleted->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', CustomerCredit::class)
        ->where('subject_id', $customerCreditId)
        ->where('action', ActivityAction::Deleted->value)
        ->get();

    expect($entries)->toHaveCount(1);
});
