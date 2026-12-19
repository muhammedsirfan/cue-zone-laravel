<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Plan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Plan>
 */
final class PlanFactory extends Factory
{
    /** @return array<model-property<Plan>, mixed> */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->randomElement(['Starter', 'Standard', 'Pro', 'Business', 'Enterprise']),
            'monthly_price' => '249.00',
            'currency' => 'AED',
            'max_users' => 10,
            'max_roles' => 5,
            'trial_days' => 0,
            'features' => ['sms', 'reports'],
            'status' => 1,
        ];
    }

    public function withTrial(int $days = 14): static
    {
        return $this->state(fn (): array => ['trial_days' => $days]);
    }
}
