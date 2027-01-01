<?php

declare(strict_types=1);

use App\Enums\ActivityAction;
use App\Enums\ActivityOutcome;
use App\Models\ActivityLog;
use App\Models\Invoice;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);
uses()->group('domain', 'invoice');

it('erzeugt genau einen activity-log-eintrag mit action created wenn eine invoice angelegt wird', function () {
    $invoice = Invoice::factory()->create();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => Invoice::class,
        'subject_id' => $invoice->id,
        'action' => ActivityAction::Created->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', Invoice::class)
        ->where('subject_id', $invoice->id)
        ->get();

    expect($entries)->toHaveCount(1);
});

it('erzeugt genau einen activity-log-eintrag mit action updated und nur den geänderten spalten wenn eine invoice geändert wird', function () {
    $invoice = Invoice::factory()->create(['status' => 'draft', 'notes' => 'Ursprüngliche Notiz']);

    $invoice->update(['status' => 'sent']);

    $entries = ActivityLog::query()
        ->where('subject_type', Invoice::class)
        ->where('subject_id', $invoice->id)
        ->where('action', ActivityAction::Updated->value)
        ->get();

    expect($entries)->toHaveCount(1);

    $changes = $entries->first()->changes;
    expect($changes)->toHaveKey('status', 'sent');
    expect($changes)->not->toHaveKey('notes');
});

it('erzeugt genau einen activity-log-eintrag mit action deleted wenn eine invoice gelöscht wird', function () {
    $invoice = Invoice::factory()->create();
    $invoiceId = $invoice->id;

    $invoice->delete();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => Invoice::class,
        'subject_id' => $invoiceId,
        'action' => ActivityAction::Deleted->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', Invoice::class)
        ->where('subject_id', $invoiceId)
        ->where('action', ActivityAction::Deleted->value)
        ->get();

    expect($entries)->toHaveCount(1);
});
