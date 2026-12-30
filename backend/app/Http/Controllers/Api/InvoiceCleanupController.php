<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\DestroyInvoiceCleanupRequest;
use App\Http\Resources\InvoiceCleanupCandidateResource;
use App\Models\Invoice;
use App\Models\InvoiceDeletionLog;
use App\Policies\InvoicePolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

/**
 * Invoice Cleanup Controller
 *
 * Admin-only endpoints for permanently deleting non-draft invoices that
 * were created for testing purposes, with a mandatory, audited
 * justification (see
 * `openspec/changes/add-invoice-cleanup-audit-log/design.md`).
 *
 * Deliberately separate from {@see InvoiceController}/
 * {@see InvoicePolicy}: this is not a regular invoice
 * operation, and access is gated exclusively by the `can:admin` route
 * middleware (`routes/api.php`), not by a policy method (design.md
 * Entscheidung 3).
 */
class InvoiceCleanupController extends Controller
{
    /**
     * Message returned when a draft invoice is targeted: drafts are
     * deleted via the regular invoice overview
     * ({@see InvoiceController::destroy()}), not this page.
     */
    private const DRAFT_REJECTION_MESSAGE = 'Entwürfe werden über die reguläre Rechnungsübersicht gelöscht.';

    /**
     * List all non-draft invoices eligible for hard-delete, including the
     * aggregated warning-hint fields the frontend needs to show before an
     * irreversible delete (design.md Entscheidung 5, Punkt 1).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $invoices = Invoice::query()
            ->where('status', '!=', 'draft')
            ->with(['customer.user', 'items', 'payments', 'dunnings', 'cancellationInvoice', 'dunningFeeInvoices'])
            ->orderBy('issue_date', 'desc')
            ->get();

        return InvoiceCleanupCandidateResource::collection($invoices);
    }

    /**
     * Permanently delete a non-draft invoice and record a
     * {@see InvoiceDeletionLog} entry with the invoice's aggregated core
     * metadata, inside a single transaction (design.md Entscheidung 5,
     * Punkt 2): the log entry and the deletion either both happen or
     * neither does.
     *
     * Deliberately does **not** block on existing payments/dunnings/
     * cancellation links (unlike {@see InvoiceController::destroy()}) —
     * that is the entire point of this cleanup page (design.md
     * Entscheidung 5, Punkt 3). The DB-cascade on `invoice_items`,
     * `payments` and `invoice_dunnings` removes their rows automatically;
     * a linked cancellation invoice or dunning-fee document is *not*
     * cascaded and merely loses its back-reference
     * (`original_invoice_id` → `null`, design.md Entscheidung 5, Punkt 4).
     */
    public function destroy(DestroyInvoiceCleanupRequest $request, Invoice $invoice): JsonResponse
    {
        if ($invoice->status === 'draft') {
            return response()->json([
                'message' => self::DRAFT_REJECTION_MESSAGE,
            ], 422);
        }

        $invoice->load(['customer.user', 'payments', 'dunnings', 'cancellationInvoice', 'dunningFeeInvoices']);

        DB::transaction(function () use ($invoice, $request): void {
            InvoiceDeletionLog::create([
                'invoice_id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'document_type' => $invoice->document_type ?? 'invoice',
                'status' => $invoice->status,
                'total_amount' => $invoice->total_amount,
                'customer_name' => $invoice->customer->user->full_name ?? $invoice->customer->user->email,
                'customer_email' => $invoice->customer->user->email,
                'issue_date' => $invoice->issue_date,
                'payments_count' => $invoice->payments->count(),
                'payments_total' => $invoice->payments->sum('amount'),
                'dunnings_count' => $invoice->dunnings->count(),
                'linked_cancellation_invoice_id' => $invoice->cancellationInvoice?->id,
                'linked_dunning_fee_invoice_ids' => $invoice->dunningFeeInvoices->pluck('id')->all(),
                'deleted_by_user_id' => $request->user()->id,
                'reason' => $request->validated('reason'),
                'deleted_at' => now(),
            ]);

            $invoice->delete();
        });

        return response()->json(null, 204);
    }
}
