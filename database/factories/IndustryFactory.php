<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Industry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Industry>
 */
final class IndustryFactory extends Factory
{
    /** @return array<model-property<Industry>, mixed> */
    public function definition(): array
    {
        return ['name' => fake()->unique()->words(2, true).' repair', 'status' => 1];
    }
}
