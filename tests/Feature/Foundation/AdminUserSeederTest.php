<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Support\Facades\Hash;

it('refuses to seed the administrator without a password', function (): void {
    config(['auth.seed.password' => '']);

    expect(fn (): mixed => app(AdminUserSeeder::class)->run())->toThrow(RuntimeException::class);
});

it('refuses a weak password outside local and testing', function (): void {
    config(['auth.seed.password' => 'password']);
    app()->detectEnvironment(fn (): string => 'production');

    expect(fn (): mixed => app(AdminUserSeeder::class)->run())->toThrow(RuntimeException::class);
});

it('seeds the administrator with a strong password', function (): void {
    config(['auth.seed.password' => 'a-strong-password-123']);

    app(AdminUserSeeder::class)->run();

    $admin = User::query()->where('email', config('auth.seed.email'))->first();

    expect($admin)->not->toBeNull()
        ->and(Hash::check('a-strong-password-123', $admin->password))->toBeTrue();
});
