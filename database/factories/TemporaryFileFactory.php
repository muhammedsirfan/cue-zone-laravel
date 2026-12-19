<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\TemporaryFile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<TemporaryFile>
 */
final class TemporaryFileFactory extends Factory
{
    protected $model = TemporaryFile::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // An owner by default: promotion is owner-scoped, so a factory row
            // without one can never be promoted and silently tests nothing.
            'user_id' => User::factory(),
            'folder' => Str::uuid()->toString(),
            'filename' => $this->faker->slug(2).'.png',
        ];
    }
}
