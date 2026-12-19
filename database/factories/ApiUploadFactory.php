<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ApiUpload;
use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ApiUpload>
 */
final class ApiUploadFactory extends Factory
{
    protected $model = ApiUpload::class;

    /** @return array<model-property<ApiUpload>, mixed> */
    public function definition(): array
    {
        $uuid = (string) Str::uuid();

        return [
            'uuid' => $uuid,
            'owner_type' => (new Customer)->getMorphClass(),
            'owner_id' => Customer::factory(),
            'type' => 'avatar',
            'disk' => (string) config('uploads.temp_disk', 'local'),
            'path' => "api-uploads/{$uuid}/photo.jpg",
            'original_name' => 'photo.jpg',
            'mime' => 'image/jpeg',
            'size' => 1024,
            'expires_at' => now()->addDay(),
        ];
    }

    public function expired(): self
    {
        return $this->state(fn (): array => ['expires_at' => now()->subMinute()]);
    }
}
