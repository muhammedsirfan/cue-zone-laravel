<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\VendorStatus;
use App\Models\Vendor;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Vendor>
 */
final class VendorFactory extends Factory
{
    /** @return array<model-property<Vendor>, mixed> */
    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'status' => VendorStatus::Active,
            'country_code' => 'AE',
            'currency' => 'AED',
            'timezone' => 'Asia/Dubai',
            'locale' => 'en',
        ];
    }

    public function india(): static
    {
        return $this->state(fn (): array => [
            'country_code' => 'IN',
            'currency' => 'INR',
            'timezone' => 'Asia/Kolkata',
        ]);
    }

    public function suspended(): static
    {
        return $this->state(fn (): array => ['status' => VendorStatus::Suspended]);
    }
}
