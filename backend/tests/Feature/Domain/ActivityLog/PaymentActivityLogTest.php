<?php

declare(strict_types=1);

use App\Enums\ActivityAction;
use App\Enums\ActivityOutcome;
use App\Models\ActivityLog;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);
uses()->group('domain', 'payment');

it('erzeugt genau einen activity-log-eintrag mit action created wenn ein payment angelegt wird', function () {
    $payment = Payment::factory()->create();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => Payment::class,
        'subject_id' => $payment->id,
        'action' => ActivityAction::Created->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', Payment::class)
        ->where('subject_id', $payment->id)
        ->get();

    expect($entries)->toHaveCount(1);
});

it('erzeugt genau einen activity-log-eintrag mit action updated und nur den geänderten spalten wenn ein payment geändert wird', function () {
    $payment = Payment::factory()->create(['status' => 'pending', 'notes' => 'Ursprüngliche Notiz']);

    $payment->update(['status' => 'completed']);

    $entries = ActivityLog::query()
        ->where('subject_type', Payment::class)
        ->where('subject_id', $payment->id)
        ->where('action', ActivityAction::Updated->value)
        ->get();

    expect($entries)->toHaveCount(1);

    $changes = $entries->first()->changes;
    expect($changes)->toHaveKey('status', 'completed');
    expect($changes)->not->toHaveKey('notes');
});

it('erzeugt genau einen activity-log-eintrag mit action deleted wenn ein payment gelöscht wird', function () {
    $payment = Payment::factory()->create();
    $paymentId = $payment->id;

    $payment->delete();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => Payment::class,
        'subject_id' => $paymentId,
        'action' => ActivityAction::Deleted->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', Payment::class)
        ->where('subject_id', $paymentId)
        ->where('action', ActivityAction::Deleted->value)
        ->get();

    expect($entries)->toHaveCount(1);
});

it('protokolliert die transaction_id eines payments unredigiert im klartext', function () {
    $payment = Payment::factory()->create(['transaction_id' => 'ch_ursprungliche_referenz']);

    $payment->update(['transaction_id' => 'ch_neue_gateway_referenz']);

    $entries = ActivityLog::query()
        ->where('subject_type', Payment::class)
        ->where('subject_id', $payment->id)
        ->where('action', ActivityAction::Updated->value)
        ->get();

    expect($entries)->toHaveCount(1);

    $changes = $entries->first()->changes;
    expect($changes)->toHaveKey('transaction_id', 'ch_neue_gateway_referenz');
});
