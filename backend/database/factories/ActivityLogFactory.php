<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ActivityAction;
use App\Enums\ActivityOutcome;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ActivityLog>
 */
class ActivityLogFactory extends Factory
{
    protected $model = ActivityLog::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'actor_label' => fake()->safeEmail(),
            'action' => fake()->randomElement(ActivityAction::cases()),
            'outcome' => ActivityOutcome::Success,
            'subject_type' => null,
            'subject_id' => null,
            'changes' => null,
            'ip_address' => fake()->ipv4(),
            'user_agent' => fake()->userAgent(),
            'route' => '/api/v1/'.fake()->word(),
        ];
    }

    /**
     * Indicate that the entry records the given action.
     */
    public function forAction(ActivityAction $action): static
    {
        return $this->state(fn (array $attributes) => [
            'action' => $action,
        ]);
    }

    /**
     * Indicate that the recorded action failed.
     */
    public function failed(): static
    {
        return $this->state(fn (array $attributes) => [
            'outcome' => ActivityOutcome::Failure,
        ]);
    }
}
