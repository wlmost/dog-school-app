<?php

declare(strict_types=1);

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoiceDeletionLog;
use App\Models\InvoiceItem;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);
uses()->group('api', 'invoice');

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->trainer = User::factory()->trainer()->create();
    $this->customerUser = User::factory()->customer()->create();
    $this->customer = Customer::factory()->create(['user_id' => $this->customerUser->id]);
});

it('listet nur nicht-draft-rechnungen inklusive zahlungs- und storno-warnhinweisen auf', function () {
    $draft = Invoice::factory()->create([
        'customer_id' => $this->customer->id,
        'status' => 'draft',
    ]);

    $sent = Invoice::factory()->create([
        'customer_id' => $this->customer->id,
        'status' => 'sent',
        'total_amount' => 100.00,
    ]);
    Payment::factory()->create(['invoice_id' => $sent->id, 'amount' => 40.00]);
    Payment::factory()->create(['invoice_id' => $sent->id, 'amount' => 60.00]);

    $cancelled = Invoice::factory()->create([
        'customer_id' => $this->customer->id,
        'status' => 'cancelled',
        'total_amount' => 50.00,
    ]);
    $cancellation = Invoice::factory()->create([
        'customer_id' => $this->customer->id,
        'status' => 'sent',
        'document_type' => 'cancellation',
        'original_invoice_id' => $cancelled->id,
        'total_amount' => -50.00,
    ]);

    $response = $this->actingAs($this->admin)
        ->getJson('/api/v1/admin/invoices/cleanup-candidates')
        ->assertOk();

    $candidates = collect($response->json('data'))->keyBy('id');

    expect($candidates->keys())->not->toContain($draft->id)
        ->toContain($sent->id)
        ->toContain($cancelled->id)
        ->toContain($cancellation->id);

    expect($candidates[$sent->id]['paymentsCount'])->toBe(2)
        ->and($candidates[$sent->id]['paymentsTotal'])->toEqual(100.0)
        ->and($candidates[$cancelled->id]['hasCancellationInvoice'])->toBeTrue();
});

it('verbietet trainer und kunde den zugriff auf die bereinigungsliste', function () {
    $this->actingAs($this->trainer)
        ->getJson('/api/v1/admin/invoices/cleanup-candidates')
        ->assertForbidden();

    $this->actingAs($this->customerUser)
        ->getJson('/api/v1/admin/invoices/cleanup-candidates')
        ->assertForbidden();
});

it('löscht eine sent-rechnung samt zahlungen und positionen endgültig und protokolliert die kernmetadaten', function () {
    $invoice = Invoice::factory()->create([
        'customer_id' => $this->customer->id,
        'status' => 'sent',
        'total_amount' => 150.00,
    ]);
    InvoiceItem::factory()->create(['invoice_id' => $invoice->id]);
    Payment::factory()->create(['invoice_id' => $invoice->id, 'amount' => 150.00]);

    $this->actingAs($this->admin)
        ->deleteJson("/api/v1/admin/invoices/{$invoice->id}/cleanup", [
            'reason' => 'Testrechnung aus der QA-Umgebung, versehentlich finalisiert.',
        ])
        ->assertNoContent();

    $this->assertDatabaseMissing('invoices', ['id' => $invoice->id]);
    $this->assertDatabaseMissing('payments', ['invoice_id' => $invoice->id]);
    $this->assertDatabaseMissing('invoice_items', ['invoice_id' => $invoice->id]);

    $this->assertDatabaseHas('invoice_deletion_logs', [
        'invoice_id' => $invoice->id,
        'invoice_number' => $invoice->invoice_number,
        'status' => 'sent',
        'total_amount' => 150.00,
        'payments_count' => 1,
        'payments_total' => 150.00,
        'deleted_by_user_id' => $this->admin->id,
    ]);

    $log = InvoiceDeletionLog::where('invoice_id', $invoice->id)->firstOrFail();
    expect($log->reason)->toBe('Testrechnung aus der QA-Umgebung, versehentlich finalisiert.')
        ->and($log->customer_email)->toBe($this->customerUser->email);
});

it('verbietet trainer und kunde das endgültige löschen über die bereinigungsseite', function () {
    $invoice = Invoice::factory()->create([
        'customer_id' => $this->customer->id,
        'status' => 'sent',
    ]);

    $this->actingAs($this->trainer)
        ->deleteJson("/api/v1/admin/invoices/{$invoice->id}/cleanup", [
            'reason' => 'Begründung mit ausreichend Zeichen.',
        ])
        ->assertForbidden();

    $this->actingAs($this->customerUser)
        ->deleteJson("/api/v1/admin/invoices/{$invoice->id}/cleanup", [
            'reason' => 'Begründung mit ausreichend Zeichen.',
        ])
        ->assertForbidden();

    $this->assertDatabaseHas('invoices', ['id' => $invoice->id]);
});

it('lehnt das löschen einer draft-rechnung über die bereinigungsseite mit 422 ab', function () {
    $invoice = Invoice::factory()->create([
        'customer_id' => $this->customer->id,
        'status' => 'draft',
    ]);

    $this->actingAs($this->admin)
        ->deleteJson("/api/v1/admin/invoices/{$invoice->id}/cleanup", [
            'reason' => 'Begründung mit ausreichend Zeichen.',
        ])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Entwürfe werden über die reguläre Rechnungsübersicht gelöscht.');

    $this->assertDatabaseHas('invoices', ['id' => $invoice->id]);
});

it('lehnt das löschen ohne begründung mit 422 ab', function () {
    $invoice = Invoice::factory()->create([
        'customer_id' => $this->customer->id,
        'status' => 'sent',
    ]);

    $this->actingAs($this->admin)
        ->deleteJson("/api/v1/admin/invoices/{$invoice->id}/cleanup")
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['reason']);

    $this->assertDatabaseHas('invoices', ['id' => $invoice->id]);
});

it('lehnt das löschen mit einer zu kurzen begründung mit 422 ab', function () {
    $invoice = Invoice::factory()->create([
        'customer_id' => $this->customer->id,
        'status' => 'sent',
    ]);

    $this->actingAs($this->admin)
        ->deleteJson("/api/v1/admin/invoices/{$invoice->id}/cleanup", [
            'reason' => 'zu kurz',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['reason']);

    $this->assertDatabaseHas('invoices', ['id' => $invoice->id]);
});

it('protokolliert die verknüpfte stornorechnung und entfernt nur deren rückverknüpfung', function () {
    $invoice = Invoice::factory()->create([
        'customer_id' => $this->customer->id,
        'status' => 'cancelled',
    ]);
    $cancellationInvoice = Invoice::factory()->create([
        'customer_id' => $this->customer->id,
        'status' => 'sent',
        'document_type' => 'cancellation',
        'original_invoice_id' => $invoice->id,
    ]);

    $this->actingAs($this->admin)
        ->deleteJson("/api/v1/admin/invoices/{$invoice->id}/cleanup", [
            'reason' => 'Testrechnung inklusive zugehörigem Storno bereinigen.',
        ])
        ->assertNoContent();

    $this->assertDatabaseMissing('invoices', ['id' => $invoice->id]);

    $log = InvoiceDeletionLog::where('invoice_id', $invoice->id)->firstOrFail();
    expect($log->linked_cancellation_invoice_id)->toBe($cancellationInvoice->id);

    $this->assertDatabaseHas('invoices', [
        'id' => $cancellationInvoice->id,
        'original_invoice_id' => null,
    ]);
});

it('protokolliert stornorechnung und mahngebühren-dokument gemeinsam und lässt beide verwaist aber bestehen', function () {
    $invoice = Invoice::factory()->create([
        'customer_id' => $this->customer->id,
        'status' => 'cancelled',
    ]);
    $cancellationInvoice = Invoice::factory()->create([
        'customer_id' => $this->customer->id,
        'status' => 'sent',
        'document_type' => 'cancellation',
        'original_invoice_id' => $invoice->id,
    ]);
    $dunningFeeInvoice = Invoice::factory()->create([
        'customer_id' => $this->customer->id,
        'status' => 'sent',
        'document_type' => 'dunning_fee',
        'original_invoice_id' => $invoice->id,
    ]);

    $this->actingAs($this->admin)
        ->deleteJson("/api/v1/admin/invoices/{$invoice->id}/cleanup", [
            'reason' => 'Testrechnung inklusive storno und mahngebühr gemeinsam bereinigen.',
        ])
        ->assertNoContent();

    $this->assertDatabaseMissing('invoices', ['id' => $invoice->id]);

    $log = InvoiceDeletionLog::where('invoice_id', $invoice->id)->firstOrFail();
    expect($log->linked_cancellation_invoice_id)->toBe($cancellationInvoice->id)
        ->and($log->linked_dunning_fee_invoice_ids)->toBe([$dunningFeeInvoice->id]);

    $this->assertDatabaseHas('invoices', [
        'id' => $cancellationInvoice->id,
        'original_invoice_id' => null,
    ]);
    $this->assertDatabaseHas('invoices', [
        'id' => $dunningFeeInvoice->id,
        'original_invoice_id' => null,
    ]);
});

it('rollt sowohl den audit-log-eintrag als auch das löschen zurück, wenn zwischen protokollierung und löschung ein fehler auftritt', function () {
    $invoice = Invoice::factory()->create([
        'customer_id' => $this->customer->id,
        'status' => 'sent',
        'total_amount' => 150.00,
    ]);

    // Simuliert einen DB-Fehler genau zwischen Log-Erstellung und
    // Rechnungs-Löschung (das `deleting`-Event feuert innerhalb von
    // `$invoice->delete()`, also nachdem der `InvoiceDeletionLog`-Eintrag
    // in der Transaktion bereits erzeugt wurde, siehe
    // `InvoiceCleanupController::destroy()`).
    Invoice::deleting(function (Invoice $deleting) use ($invoice) {
        if ($deleting->is($invoice)) {
            throw new RuntimeException('Simulierter DB-Fehler beim Löschen.');
        }
    });

    $this->withoutExceptionHandling();

    expect(fn () => $this->actingAs($this->admin)
        ->deleteJson("/api/v1/admin/invoices/{$invoice->id}/cleanup", [
            'reason' => 'Simulierter Fehlerpfad für den Atomaritäts-Test.',
        ]))->toThrow(RuntimeException::class);

    $this->assertDatabaseHas('invoices', ['id' => $invoice->id]);
    $this->assertDatabaseMissing('invoice_deletion_logs', ['invoice_id' => $invoice->id]);
});
