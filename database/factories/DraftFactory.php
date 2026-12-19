<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Draft;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Draft>
 */
final class DraftFactory extends Factory
{
    protected $model = Draft::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'form_key' => 'products.create',
            'payload' => ['name' => fake()->words(2, true)],
        ];
    }
}
