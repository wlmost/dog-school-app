<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/**
 * Invoice Cleanup Candidate Resource
 *
 * Transforms a non-draft invoice into the JSON shape consumed by the
 * admin-only cleanup page (see
 * `openspec/changes/add-invoice-cleanup-audit-log/design.md`). Adds the
 * aggregated warning-hint fields (`paymentsCount`, `paymentsTotal`,
 * `dunningsCount`, `hasCancellationInvoice`, `dunningFeeInvoiceIds`) on
 * top of the standard invoice fields, so the frontend can warn the admin
 * before an irreversible hard-delete without fetching item-level detail.
 *
 * @mixin Invoice
 */
class InvoiceCleanupCandidateResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'customerId' => $this->customer_id,
            'invoiceNumber' => $this->invoice_number,
            'status' => $this->status,
            'documentType' => $this->document_type,
            'totalAmount' => (float) $this->total_amount,
            // `Invoice::$issue_date` lacks a `@property` PHPDoc entry (pre-
            // existing gap on the Invoice model, out of scope for this
            // change), so Larastan infers it as a plain string instead of
            // the actual `Carbon` cast — wrapping in `Carbon::parse()`
            // avoids relying on that incomplete inference.
            'issueDate' => Carbon::parse($this->issue_date)->toDateString(),
            'dueDate' => $this->due_date->toDateString(),
            'notes' => $this->notes,
            'createdAt' => $this->created_at?->toISOString(),

            'customer' => new CustomerResource($this->whenLoaded('customer')),

            // Aggregated warning-hint fields (design.md Entscheidung 5).
            'paymentsCount' => $this->whenLoaded('payments', fn (): int => $this->payments->count()),
            'paymentsTotal' => $this->whenLoaded(
                'payments',
                fn (): float => (float) $this->payments->sum('amount'),
            ),
            'dunningsCount' => $this->whenLoaded('dunnings', fn (): int => $this->dunnings->count()),
            'hasCancellationInvoice' => $this->whenLoaded(
                'cancellationInvoice',
                fn (): bool => $this->cancellationInvoice !== null,
            ),
            'dunningFeeInvoiceIds' => $this->whenLoaded(
                'dunningFeeInvoices',
                fn (): array => $this->dunningFeeInvoices->pluck('id')->all(),
            ),
        ];
    }
}
