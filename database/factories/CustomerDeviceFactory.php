<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\DevicePlatformEnum;
use App\Enums\StatusEnum;
use App\Models\Customer;
use App\Models\CustomerDevice;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<CustomerDevice>
 */
final class CustomerDeviceFactory extends Factory
{
    protected $model = CustomerDevice::class;

    /** @return array<model-property<CustomerDevice>, mixed> */
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'device_id' => Str::uuid()->toString(),
            'token' => Str::random(22).':APA91b'.Str::random(134),
            'platform' => DevicePlatformEnum::Android,
            'app_version' => fake()->randomElement(['1.0.0', '1.1.0', '1.2.0']),
            'device_name' => fake()->words(2, true),
            'device_model' => fake()->word(),
            'os_version' => fake()->numerify('##.#'),
            'locale' => 'en-US',
            'timezone' => 'UTC',
            'push_enabled' => true,
            'last_used_at' => now(),
            'token_refreshed_at' => now(),
            'status' => StatusEnum::Enabled->value,
        ];
    }

    public function android(): self
    {
        return $this->state(fn (): array => ['platform' => DevicePlatformEnum::Android]);
    }

    public function ios(): self
    {
        return $this->state(fn (): array => ['platform' => DevicePlatformEnum::Ios]);
    }

    /** Registered with a Firebase Installation ID instead of a registration token. */
    public function fid(): self
    {
        return $this->state(fn (): array => ['token' => Str::random(22)]);
    }

    /** Muted by its owner, so excluded from `pushable()`. */
    public function muted(): self
    {
        return $this->state(fn (): array => ['push_enabled' => false]);
    }

    /** FCM reported the token invalid or unregistered. */
    public function failed(): self
    {
        return $this->state(fn (): array => [
            'failed_at' => now(),
            'failure_reason' => 'Token no longer registered',
        ]);
    }

    public function inactive(): self
    {
        return $this->state(fn (): array => ['status' => StatusEnum::Disabled->value]);
    }
}
