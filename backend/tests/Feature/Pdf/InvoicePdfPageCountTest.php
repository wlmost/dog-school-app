<?php

declare(strict_types=1);

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\User;
use App\Services\InvoicePdfRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);
uses()->group('pdf', 'invoice');

/**
 * Regression test for the "einen Seitenumbruch bei nur einer Position"
 * bug (siehe `openspec/changes/fix-invoice-pdf-single-item-pagebreak/`).
 *
 * Verwendet bewusst DETERMINISTISCHE Testdaten (keine `fake()->sentence()`
 * für Artikelbeschreibungen, keine Faker-Adresszusatzzeilen, keine
 * zufälligen Notizen) statt der Faker-Fixtures aus
 * `tests/Feature/InvoicePdfTest.php`: laut `task-T01.notes.md` kann eine
 * ungewöhnlich lange Faker-generierte Artikelbeschreibung oder eine
 * zusätzliche Adress-/Notizzeile den 1-Positions-Fall weiterhin auf 2
 * Seiten treiben — das ist erwartetes, content-abhängiges Verhalten und
 * kein Fehler dieser Task, aber es würde diesen Test flaky machen, wenn
 * er Faker-Zufallsdaten verwenden würde.
 *
 * Die Seitenzahl wird über DomPDFs eigene Canvas-API ermittelt
 * (`getDomPDF()->getCanvas()->get_page_count()`), **nachdem** `output()`
 * aufgerufen wurde — DomPDF rendert lazy, ein Aufruf vor `output()`
 * liefert fälschlich immer `1`.
 */
beforeEach(function () {
    $user = User::factory()->customer()->create([
        'first_name' => 'Erika',
        'last_name' => 'Musterfrau',
    ]);

    $this->customer = Customer::factory()->create([
        'user_id' => $user->id,
        'address_line1' => 'Musterweg 1',
        'address_line2' => null,
        'postal_code' => '12345',
        'city' => 'Musterstadt',
        'country' => 'Deutschland',
    ]);
});

it('rendert eine rechnung mit genau einer position vollständig auf einer a4-seite', function () {
    $invoice = Invoice::factory()->create([
        'customer_id' => $this->customer->id,
        'status' => 'sent',
        'notes' => null,
    ]);

    InvoiceItem::factory()->create([
        'invoice_id' => $invoice->id,
        'description' => 'Hundetraining Einzelstunde',
        'quantity' => 1,
        'unit_price' => 50.00,
        'tax_rate' => 19.00,
        'amount' => 50.00,
    ]);

    $invoice->load(['customer.user', 'items', 'payments']);

    $pdfDocument = app(InvoicePdfRenderer::class)->render($invoice);
    $pdfDocument->output();

    expect($pdfDocument->getDomPDF()->getCanvas()->get_page_count())->toBe(1);
});

it('bricht eine rechnung mit vielen positionen weiterhin korrekt über mehrere seiten um', function () {
    $invoice = Invoice::factory()->create([
        'customer_id' => $this->customer->id,
        'status' => 'sent',
        'notes' => null,
    ]);

    InvoiceItem::factory()->count(40)->create([
        'invoice_id' => $invoice->id,
        'description' => 'Hundetraining Gruppenstunde',
        'quantity' => 1,
        'unit_price' => 25.00,
        'tax_rate' => 19.00,
        'amount' => 25.00,
    ]);

    $invoice->load(['customer.user', 'items', 'payments']);

    $pdfDocument = app(InvoicePdfRenderer::class)->render($invoice);
    $pdfDocument->output();

    expect($pdfDocument->getDomPDF()->getCanvas()->get_page_count())->toBeGreaterThan(1);
});
