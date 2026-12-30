<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Audit log for hard-deleted invoices (admin-only cleanup of test
     * data, see `openspec/changes/add-invoice-cleanup-audit-log/design.md`
     * Decision 2). Holds reference + aggregated core metadata only — no
     * line-level snapshot of items/payments/dunnings.
     *
     * `invoice_id` is intentionally a plain `unsignedBigInteger()` without
     * `constrained()`: the referenced `invoices` row is deleted within the
     * same transaction that writes this log entry, so a foreign key would
     * either violate the constraint or (with `nullOnDelete()`) immediately
     * null out the very id this log exists to preserve.
     */
    public function up(): void
    {
        Schema::create('invoice_deletion_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('invoice_id');
            $table->string('invoice_number');
            $table->string('document_type');
            $table->string('status');
            $table->decimal('total_amount', 10, 2);
            $table->string('customer_name');
            $table->string('customer_email')->nullable();
            $table->date('issue_date')->nullable();
            $table->unsignedInteger('payments_count')->default(0);
            $table->decimal('payments_total', 10, 2)->default(0);
            $table->unsignedInteger('dunnings_count')->default(0);
            $table->unsignedBigInteger('linked_cancellation_invoice_id')->nullable();
            $table->json('linked_dunning_fee_invoice_ids')->nullable();
            $table->foreignId('deleted_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reason');
            $table->dateTime('deleted_at');
            $table->timestamps();

            $table->index('invoice_id');
            $table->index('invoice_number');
            $table->index('deleted_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('invoice_deletion_logs');
    }
};
