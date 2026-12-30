<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * InvoiceDeletionLog Model
 *
 * Audit trail entry for an invoice hard-deleted via the admin-only
 * cleanup page (see `openspec/changes/add-invoice-cleanup-audit-log`).
 * Holds reference + aggregated core metadata of the deleted invoice at
 * the time of deletion — deliberately no line-level snapshot of items,
 * payments or dunnings (see `design.md` Decision 2).
 *
 * @property int $id
 * @property int $invoice_id
 * @property string $invoice_number
 * @property string $document_type
 * @property string $status
 * @property float $total_amount
 * @property string $customer_name
 * @property string|null $customer_email
 * @property Carbon|null $issue_date
 * @property int $payments_count
 * @property float $payments_total
 * @property int $dunnings_count
 * @property int|null $linked_cancellation_invoice_id
 * @property array<int, int>|null $linked_dunning_fee_invoice_ids
 * @property int|null $deleted_by_user_id
 * @property string $reason
 * @property Carbon $deleted_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $deletedBy
 */
class InvoiceDeletionLog extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'invoice_id',
        'invoice_number',
        'document_type',
        'status',
        'total_amount',
        'customer_name',
        'customer_email',
        'issue_date',
        'payments_count',
        'payments_total',
        'dunnings_count',
        'linked_cancellation_invoice_id',
        'linked_dunning_fee_invoice_ids',
        'deleted_by_user_id',
        'reason',
        'deleted_at',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'total_amount' => 'decimal:2',
            'payments_total' => 'decimal:2',
            'issue_date' => 'date',
            'linked_dunning_fee_invoice_ids' => 'array',
            'deleted_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    /**
     * Get the admin who deleted the invoice, if the account still exists.
     */
    public function deletedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by_user_id');
    }
}
