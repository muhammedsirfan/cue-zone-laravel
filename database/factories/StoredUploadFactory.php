<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\StoredUpload;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<StoredUpload>
 */
final class StoredUploadFactory extends Factory
{
    protected $model = StoredUpload::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reference' => 'public:uploads/editor/'.Str::uuid()->toString().'/'.fake()->slug(2).'.png',
            'type' => 'editor',
            'user_id' => null,
        ];
    }
}
