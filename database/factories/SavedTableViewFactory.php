<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\FoundationPanel;
use App\Models\SavedTableView;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SavedTableView>
 */
final class SavedTableViewFactory extends Factory
{
    protected $model = SavedTableView::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'panel' => FoundationPanel::Admin->value,
            'table_key' => 'products',
            'name' => fake()->unique()->words(2, true),
            'state' => ['filter' => ['status' => '1']],
            'is_shared' => false,
        ];
    }

    public function shared(): self
    {
        return $this->state(['is_shared' => true]);
    }
}
