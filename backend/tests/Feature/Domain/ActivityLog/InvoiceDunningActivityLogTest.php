<?php

declare(strict_types=1);

use App\Enums\ActivityAction;
use App\Enums\ActivityOutcome;
use App\Models\ActivityLog;
use App\Models\InvoiceDunning;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);
uses()->group('domain', 'invoice-dunning');

it('erzeugt genau einen activity-log-eintrag mit action created wenn eine invoice-dunning angelegt wird', function () {
    $dunning = InvoiceDunning::factory()->create();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => InvoiceDunning::class,
        'subject_id' => $dunning->id,
        'action' => ActivityAction::Created->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', InvoiceDunning::class)
        ->where('subject_id', $dunning->id)
        ->get();

    expect($entries)->toHaveCount(1);
});

it('erzeugt genau einen activity-log-eintrag mit action updated und nur den geänderten spalten wenn eine invoice-dunning geändert wird', function () {
    $dunning = InvoiceDunning::factory()->create(['level' => 1, 'fee_amount' => 5.00]);

    $dunning->update(['level' => 2]);

    $entries = ActivityLog::query()
        ->where('subject_type', InvoiceDunning::class)
        ->where('subject_id', $dunning->id)
        ->where('action', ActivityAction::Updated->value)
        ->get();

    expect($entries)->toHaveCount(1);

    $changes = $entries->first()->changes;
    expect($changes)->toHaveKey('level', 2);
    expect($changes)->not->toHaveKey('fee_amount');
});

it('erfasst im changes-feld alle gleichzeitig geänderten spalten wenn eine invoice-dunning mehrere felder auf einmal ändert', function () {
    $dunning = InvoiceDunning::factory()->create([
        'level' => 1,
        'fee_amount' => 5.00,
        'fee_invoice_id' => null,
    ]);

    $dunning->update([
        'level' => 2,
        'fee_amount' => 12.50,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', InvoiceDunning::class)
        ->where('subject_id', $dunning->id)
        ->where('action', ActivityAction::Updated->value)
        ->get();

    expect($entries)->toHaveCount(1);

    $changes = $entries->first()->changes;
    expect($changes)->toHaveKey('level', 2);
    expect((float) $changes['fee_amount'])->toBe(12.50);
    expect($changes)->not->toHaveKey('fee_invoice_id');
});

it('erzeugt genau einen activity-log-eintrag mit action deleted wenn eine invoice-dunning gelöscht wird', function () {
    $dunning = InvoiceDunning::factory()->create();
    $dunningId = $dunning->id;

    $dunning->delete();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => InvoiceDunning::class,
        'subject_id' => $dunningId,
        'action' => ActivityAction::Deleted->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', InvoiceDunning::class)
        ->where('subject_id', $dunningId)
        ->where('action', ActivityAction::Deleted->value)
        ->get();

    expect($entries)->toHaveCount(1);
});
