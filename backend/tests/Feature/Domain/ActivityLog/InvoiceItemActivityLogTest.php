<?php

declare(strict_types=1);

use App\Enums\ActivityAction;
use App\Enums\ActivityOutcome;
use App\Models\ActivityLog;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);
uses()->group('domain', 'invoice');

it('erzeugt genau einen activity-log-eintrag mit action created wenn ein invoice-item angelegt wird', function () {
    $invoiceItem = InvoiceItem::factory()->create();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => InvoiceItem::class,
        'subject_id' => $invoiceItem->id,
        'action' => ActivityAction::Created->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', InvoiceItem::class)
        ->where('subject_id', $invoiceItem->id)
        ->get();

    expect($entries)->toHaveCount(1);
});

it('erzeugt genau einen activity-log-eintrag mit action updated und nur den geänderten spalten wenn ein invoice-item geändert wird', function () {
    $invoiceItem = InvoiceItem::factory()->create(['description' => 'Ursprüngliche Position', 'quantity' => 2]);

    $invoiceItem->update(['quantity' => 5]);

    $entries = ActivityLog::query()
        ->where('subject_type', InvoiceItem::class)
        ->where('subject_id', $invoiceItem->id)
        ->where('action', ActivityAction::Updated->value)
        ->get();

    expect($entries)->toHaveCount(1);

    $changes = $entries->first()->changes;
    expect($changes)->toHaveKey('quantity', 5);
    expect($changes)->not->toHaveKey('description');
});

it('erzeugt genau einen activity-log-eintrag mit action deleted wenn ein invoice-item gelöscht wird', function () {
    $invoiceItem = InvoiceItem::factory()->create();
    $invoiceItemId = $invoiceItem->id;

    $invoiceItem->delete();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => InvoiceItem::class,
        'subject_id' => $invoiceItemId,
        'action' => ActivityAction::Deleted->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', InvoiceItem::class)
        ->where('subject_id', $invoiceItemId)
        ->where('action', ActivityAction::Deleted->value)
        ->get();

    expect($entries)->toHaveCount(1);
});

it('erzeugt einen eigenen activity-log-eintrag für das invoice-item wenn dessen unit_price isoliert vom invoice-header geändert wird', function () {
    $invoice = Invoice::factory()->create();
    $invoiceItem = InvoiceItem::factory()->create([
        'invoice_id' => $invoice->id,
        'unit_price' => 10.00,
    ]);

    $invoiceUpdatedAtBefore = $invoice->updated_at;

    $invoiceItem->update(['unit_price' => 25.00]);

    $itemEntries = ActivityLog::query()
        ->where('subject_type', InvoiceItem::class)
        ->where('subject_id', $invoiceItem->id)
        ->where('action', ActivityAction::Updated->value)
        ->get();

    expect($itemEntries)->toHaveCount(1);

    $changes = $itemEntries->first()->changes;
    expect($changes)->toHaveKey('unit_price', 25.0);

    $invoiceEntries = ActivityLog::query()
        ->where('subject_type', Invoice::class)
        ->where('subject_id', $invoice->id)
        ->where('action', ActivityAction::Updated->value)
        ->get();

    expect($invoiceEntries)->toHaveCount(0);
    expect($invoice->refresh()->updated_at)->toEqual($invoiceUpdatedAtBefore);
});
