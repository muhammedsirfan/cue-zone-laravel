<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\DevicePlatformEnum;
use App\Enums\StatusEnum;
use App\Models\User;
use App\Models\UserDevice;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<UserDevice>
 */
final class UserDeviceFactory extends Factory
{
    protected $model = UserDevice::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'device_id' => Str::uuid()->toString(),
            'token' => $this->fakeToken(),
            'platform' => DevicePlatformEnum::Web,
            'app_version' => fake()->randomElement(['1.0.0', '1.1.0', '1.2.0']),
            'device_name' => fake()->words(2, true),
            'device_model' => fake()->word(),
            'os_version' => fake()->numerify('##.#'),
            'browser' => fake()->randomElement(['Chrome', 'Firefox', 'Safari', 'Edge']),
            'locale' => 'en-US',
            'timezone' => 'UTC',
            'push_enabled' => true,
            'last_used_at' => now(),
            'token_refreshed_at' => now(),
            'status' => StatusEnum::Enabled->value,
        ];
    }

    /** Registered with a Firebase Installation ID instead of a registration token. */
    public function fid(): self
    {
        return $this->state(fn (): array => ['token' => Str::random(22)]);
    }

    public function web(): self
    {
        return $this->state(fn (): array => ['platform' => DevicePlatformEnum::Web]);
    }

    public function android(): self
    {
        return $this->state(fn (): array => [
            'platform' => DevicePlatformEnum::Android,
            'browser' => null,
        ]);
    }

    public function ios(): self
    {
        return $this->state(fn (): array => [
            'platform' => DevicePlatformEnum::Ios,
            'browser' => null,
        ]);
    }

    /**
     * Stale token, but still live as far as `last_used_at` is concerned.
     */
    public function staleToken(int $days = 90): self
    {
        return $this->state(fn (): array => [
            'token_refreshed_at' => now()->subDays($days),
            'last_used_at' => now(),
        ]);
    }

    /**
     * Muted by its owner, so excluded from `pushable()`.
     */
    public function muted(): self
    {
        return $this->state(fn (): array => ['push_enabled' => false]);
    }

    /**
     * FCM reported the token invalid or unregistered.
     */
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

    /**
     * Mirrors the shape of a real FCM registration token.
     */
    private function fakeToken(): string
    {
        return Str::random(22).':APA91b'.Str::random(134);
    }
}
