<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Customer;
use App\Models\Dog;
use App\Models\DogDeletionRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DogDeletionRequest>
 */
class DogDeletionRequestFactory extends Factory
{
    /** @var class-string<DogDeletionRequest> */
    protected $model = DogDeletionRequest::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'dog_id' => Dog::factory(),
            'customer_id' => Customer::factory(),
            'dog_name' => fake()->firstName(),
            'status' => 'pending',
            'reviewed_by' => null,
            'reviewed_at' => null,
        ];
    }

    /**
     * State: still awaiting admin review (explicit alias for the default state).
     */
    public function pending(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'pending',
            'reviewed_by' => null,
            'reviewed_at' => null,
        ]);
    }

    /**
     * State: approved — the dog deletion was confirmed by an admin.
     */
    public function approved(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'approved',
            'reviewed_by' => User::factory(['role' => 'admin']),
            'reviewed_at' => now(),
        ]);
    }

    /**
     * State: rejected — an admin declined the deletion request.
     */
    public function rejected(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'rejected',
            'reviewed_by' => User::factory(['role' => 'admin']),
            'reviewed_at' => now(),
        ]);
    }
}
