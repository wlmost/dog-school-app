<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\InvoiceDeletionLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InvoiceDeletionLog>
 */
class InvoiceDeletionLogFactory extends Factory
{
    protected $model = InvoiceDeletionLog::class;

    public function definition(): array
    {
        return [
            'invoice_id' => fake()->unique()->numberBetween(1, 100000),
            'invoice_number' => 'INV-'.fake()->unique()->numerify('######'),
            'document_type' => 'invoice',
            'status' => fake()->randomElement(['sent', 'paid', 'reminded', 'cancelled']),
            'total_amount' => fake()->randomFloat(2, 50, 500),
            'customer_name' => fake()->name(),
            'customer_email' => fake()->safeEmail(),
            'issue_date' => fake()->dateTimeBetween('-1 year', 'now'),
            'payments_count' => 0,
            'payments_total' => 0,
            'dunnings_count' => 0,
            'linked_cancellation_invoice_id' => null,
            'linked_dunning_fee_invoice_ids' => null,
            'deleted_by_user_id' => User::factory()->admin(),
            'reason' => fake()->sentence(10),
            'deleted_at' => now(),
        ];
    }
}
